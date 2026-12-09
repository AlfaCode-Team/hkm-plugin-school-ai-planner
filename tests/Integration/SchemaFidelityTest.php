<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Tests\Support\PhpSource;

/**
 * The migrated schema against the columns the legacy statements read and write.
 *
 * Every legacy column named here is quoted from a statement in ai/ (the sweep is
 * in docs/PORT.md §2). A column the legacy never used is a new column, and it is
 * listed as one.
 */
final class SchemaFidelityTest extends TestCase
{
    private MigratedSqlite $db;

    protected function setUp(): void
    {
        $this->db = MigratedSqlite::migrated(PhpSource::root() . '/database/tenant-template', 'schema-test');
    }

    protected function tearDown(): void
    {
        $this->db->discard();
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['name'],
            $this->db->query("PRAGMA table_info({$table})"),
        );
    }

    /** @return list<string> */
    private function indexes(string $table): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['name'],
            $this->db->query("PRAGMA index_list({$table})"),
        );
    }

    /** @return array<string, mixed> */
    private function notNullAndDefault(string $table, string $column): array
    {
        foreach ($this->db->query("PRAGMA table_info({$table})") as $r) {
            if ($r['name'] === $column) {
                return ['notnull' => (int) $r['notnull'], 'dflt' => $r['dflt_value']];
            }
        }
        self::fail("column {$table}.{$column} is missing");
    }

    public function test_fiches_saved_keeps_every_legacy_column(): void
    {
        $legacy = ['id', 'teacher_id', 'book_id', 'page_from', 'page_to', 'niveau', 'fiche_type', 'classe',
            'matiere', 'matiere_id', 'matiere_groupe', 'domaine', 'sous_domaine', 'titre', 'fiche_json',
            'created_at', 'updated_at'];
        self::assertSame([], array_diff($legacy, $this->columns('fiches_saved')));
    }

    public function test_fiches_saved_adds_the_provenance_columns_and_nothing_else(): void
    {
        $new = array_diff($this->columns('fiches_saved'), ['id', 'teacher_id', 'book_id', 'page_from', 'page_to', 'niveau', 'fiche_type', 'classe',
            'matiere', 'matiere_id', 'matiere_groupe', 'domaine', 'sous_domaine', 'titre', 'fiche_json', 'created_at', 'updated_at']);
        self::assertSame(['origin', 'ai_model', 'prompt_version'], array_values($new));
    }

    public function test_the_three_evaluation_tables_keep_every_legacy_column(): void
    {
        $eval = ['id', 'fiche_id', 'teacher_id', 'type', 'titre', 'classe', 'matiere', 'matiere_groupe', 'consigne',
            'bareme_total', 'duree_minutes', 'date_prevue', 'status', 'created_at', 'updated_at'];
        $question = ['id', 'evaluation_id', 'position', 'question_text', 'answer_type', 'points', 'correction'];
        $option = ['id', 'question_id', 'position', 'option_text', 'is_correct'];

        self::assertSame([], array_diff($eval, $this->columns('fiche_evaluations')));
        self::assertSame([], array_diff($question, $this->columns('fiche_evaluation_questions')));
        self::assertSame([], array_diff($option, $this->columns('fiche_evaluation_options')));
    }

    public function test_no_table_carries_a_school_or_tenant_column(): void
    {
        foreach (['fiches_saved', 'fiche_evaluations', 'fiche_evaluation_questions', 'fiche_evaluation_options'] as $t) {
            foreach ($this->columns($t) as $c) {
                self::assertDoesNotMatchRegularExpression('/school|tenant/i', $c, "{$t}.{$c}");
            }
        }
    }

    public function test_every_artefact_records_its_provenance_on_the_row(): void
    {
        foreach (['fiches_saved', 'fiche_evaluations'] as $t) {
            self::assertContains('origin', $this->columns($t));
            self::assertContains('ai_model', $this->columns($t));
            self::assertContains('prompt_version', $this->columns($t));
        }
    }

    /**
     * SQLite has no DECIMAL affinity: LetMigrate compiles decimal(6,2) to REAL
     * here. The declared intent is therefore asserted from the migration source,
     * which is what MySQL and PostgreSQL compile to DECIMAL.
     */
    public function test_the_money_like_and_points_columns_are_declared_as_decimals_in_the_migrations(): void
    {
        $eval = (string) file_get_contents(PhpSource::root() . '/database/tenant-template/2026_11_12_000102_create_fiche_evaluations_table.php');
        $questions = (string) file_get_contents(PhpSource::root() . '/database/tenant-template/2026_11_12_000103_create_fiche_evaluation_questions_table.php');
        self::assertStringContainsString("decimal('bareme_total', 6, 2)", $eval);
        self::assertStringContainsString("decimal('points', 5, 2)", $questions);
    }

    public function test_the_engine_stores_the_decimal_columns_as_real_so_the_repository_rounds_on_read(): void
    {
        foreach ($this->db->query("PRAGMA table_info(fiche_evaluations)") as $r) {
            if ($r['name'] === 'bareme_total') {
                self::assertSame('real', strtolower((string) $r['type']));
            }
        }
    }

    public function test_a_question_cannot_reference_a_missing_evaluation(): void
    {
        $this->expectException(\PDOException::class);
        $this->db->execute("INSERT INTO fiche_evaluation_questions (evaluation_id, position, question_text) VALUES (999, 1, 'orphan')");
    }
    public function test_the_parent_foreign_keys_cascade_on_delete(): void
    {
        $fk = $this->db->query("PRAGMA foreign_key_list(fiche_evaluation_questions)");
        self::assertSame('CASCADE', strtoupper((string) $fk[0]['on_delete']));
        $fk = $this->db->query("PRAGMA foreign_key_list(fiche_evaluations)");
        self::assertSame('CASCADE', strtoupper((string) $fk[0]['on_delete']));
    }

    public function test_the_owner_indexes_exist(): void
    {
        self::assertContains('idx_fiche_owner', $this->indexes('fiches_saved'));
        self::assertContains('idx_eval_owner', $this->indexes('fiche_evaluations'));
        self::assertContains('idx_eval_q_eval', $this->indexes('fiche_evaluation_questions'));
        self::assertContains('idx_eval_opt_q', $this->indexes('fiche_evaluation_options'));
    }

    public function test_the_provenance_columns_are_nullable_and_origin_defaults_to_manual(): void
    {
        self::assertSame(['notnull' => 1, 'dflt' => "'manual'"], $this->notNullAndDefault('fiches_saved', 'origin'));
        self::assertSame(0, $this->notNullAndDefault('fiches_saved', 'ai_model')['notnull']);
        self::assertSame(0, $this->notNullAndDefault('fiches_saved', 'prompt_version')['notnull']);
    }

}

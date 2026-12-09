<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\FicheInput;
use Plugins\SchoolAiPlanner\Domain\Evaluation\QuestionListParser;
use Plugins\SchoolAiPlanner\Domain\Shared\PromptVersion;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;
use Plugins\SchoolAiPlanner\Tests\Support\PlannerHarness;

/**
 * Invariants over the STORED rows, after a realistic set of writes. These are the
 * properties a report or an inspector relies on: which artefacts came from a
 * model, and that no choice question is unusable on paper.
 */
final class DataQualityTest extends TestCase
{
    private PlannerHarness $h;

    protected function setUp(): void
    {
        $this->h = new PlannerHarness('T-100', 'Secondary');
        $this->h->catalogue->addSubject(10, 'Mathématiques', '7ème année EB', ['T-100'], 1, 'DOMAINE DES SCIENCES');

        $manual = $this->fiche(Provenance::manual(), ['introduction' => 'À la main.']);
        $ai     = $this->fiche(Provenance::fromModel('gpt-4o-mini', PromptVersion::Fiche), ['introduction' => 'Par le modèle.']);

        $this->h->evaluations->save($this->h->author(), new EvaluationInput(
            id: null, ficheId: (int) $manual->id, type: 'interro', titre: 'Manuelle', consigne: '',
            baremeTotal: 10.0, dureeMinutes: 15, datePrevue: null, status: null,
            questions: QuestionListParser::parse([
                ['question' => 'Choix', 'type' => 'options', 'points' => 5, 'options' => [['texte' => 'a', 'correcte' => true], ['texte' => 'b']]],
                ['question' => 'Ouverte', 'type' => 'text', 'points' => 5],
            ]),
            provenance: Provenance::manual(),
        ));
        $this->h->evaluations->save($this->h->author(), new EvaluationInput(
            id: null, ficheId: (int) $ai->id, type: 'devoir', titre: 'Par le modèle', consigne: '',
            baremeTotal: 20.0, dureeMinutes: 60, datePrevue: null, status: 'pret',
            questions: QuestionListParser::parse([['question' => 'Q', 'points' => 20]]),
            provenance: Provenance::fromModel('gpt-4o-mini', PromptVersion::Evaluation),
        ));
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    private function fiche(Provenance $p, array $content): \Plugins\SchoolAiPlanner\Application\Records\FicheRecord
    {
        return $this->h->fiches->save($this->h->author(), new FicheInput(
            id: null, bookId: null, pageFrom: null, pageTo: null, niveau: 'Secondaire', classe: '7ème année EB',
            titre: 'Fractions', domaine: '', sousDomaine: '', matiereId: 10, matiere: '', ficheType: 'secondaire',
            content: $content, provenance: $p,
        ));
    }

    private function countRows(string $sql): int
    {
        return (int) $this->h->db->queryOne("SELECT COUNT(*) AS n FROM ({$sql}) AS q")['n'];
    }

    public function test_every_ai_artefact_names_its_model_and_a_known_prompt_version(): void
    {
        $known = array_map(static fn (PromptVersion $v): string => $v->value, PromptVersion::cases());
        foreach (['fiches_saved', 'fiche_evaluations'] as $table) {
            $rows = $this->h->db->query("SELECT ai_model, prompt_version FROM {$table} WHERE origin = 'ai'");
            self::assertNotEmpty($rows, $table);
            foreach ($rows as $r) {
                self::assertNotEmpty($r['ai_model']);
                self::assertContains($r['prompt_version'], $known);
            }
        }
    }

    public function test_a_manual_artefact_carries_no_model_and_no_prompt_version(): void
    {
        self::assertSame(0, $this->countRows("SELECT id FROM fiches_saved WHERE origin = 'manual' AND (ai_model IS NOT NULL OR prompt_version IS NOT NULL)"));
        self::assertSame(0, $this->countRows("SELECT id FROM fiche_evaluations WHERE origin = 'manual' AND (ai_model IS NOT NULL OR prompt_version IS NOT NULL)"));
    }

    public function test_every_choice_question_has_at_least_two_options(): void
    {
        self::assertSame(0, $this->countRows(
            "SELECT q.id FROM fiche_evaluation_questions q WHERE q.answer_type IN ('options','checkboxes','vrai_faux')
               AND (SELECT COUNT(*) FROM fiche_evaluation_options o WHERE o.question_id = q.id) < 2"
        ));
    }

    public function test_no_option_is_orphaned_and_no_question_is_orphaned(): void
    {
        self::assertSame(0, $this->countRows('SELECT o.id FROM fiche_evaluation_options o WHERE o.question_id NOT IN (SELECT id FROM fiche_evaluation_questions)'));
        self::assertSame(0, $this->countRows('SELECT q.id FROM fiche_evaluation_questions q WHERE q.evaluation_id NOT IN (SELECT id FROM fiche_evaluations)'));
        self::assertSame(0, $this->countRows('SELECT e.id FROM fiche_evaluations e WHERE e.fiche_id NOT IN (SELECT id FROM fiches_saved)'));
    }

    public function test_every_question_has_text_and_non_negative_points(): void
    {
        self::assertSame(0, $this->countRows("SELECT id FROM fiche_evaluation_questions WHERE TRIM(question_text) = '' OR points < 0"));
    }

    public function test_every_stored_fiche_body_is_an_object_of_strings(): void
    {
        foreach ($this->h->db->query('SELECT fiche_json FROM fiches_saved') as $r) {
            $body = json_decode((string) $r['fiche_json'], true);
            self::assertIsArray($body);
            foreach ($body as $value) {
                self::assertIsString($value);
            }
        }
    }

    public function test_a_question_with_a_zero_point_value_is_stored_as_zero_not_null(): void
    {
        $e = $this->h->evaluations->save($this->h->author(), new EvaluationInput(
            id: null, ficheId: (int) $this->h->db->queryOne('SELECT MIN(id) AS id FROM fiches_saved')['id'], type: 'exercice',
            titre: 'Zéro', consigne: '', baremeTotal: 10.0, dureeMinutes: 10, datePrevue: null, status: null,
            questions: QuestionListParser::parse([['question' => 'Gratuite', 'points' => 0]]),
            provenance: Provenance::manual(),
        ));
        $row = $this->h->db->queryOne('SELECT points FROM fiche_evaluation_questions WHERE evaluation_id = :e', ['e' => $e->id]);
        self::assertSame(0.0, (float) $row['points']);
    }
}

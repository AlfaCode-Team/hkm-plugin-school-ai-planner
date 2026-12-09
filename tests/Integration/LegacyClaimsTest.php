<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Tests\Support\PhpSource;

/**
 * Every `file.php:N` or `file.php:N-M` citation in the plugin is READ and
 * ASSERTED, in both directions:
 *   1. every citation found in the source or the documents has an entry below;
 *   2. every entry below is still cited somewhere (a dead entry is a stale claim);
 *   3. the needle appears inside the cited range of the LEGACY file.
 *
 * school-grading had nineteen stale citations, each typed from memory of a file
 * read minutes earlier. A citation that is not asserted is not a citation.
 *
 * Skipped, with the reason stated, when the legacy tree is not checked out.
 */
final class LegacyClaimsTest extends TestCase
{
    private const LEGACY_ROOTS = [
        '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/ai/',
        '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/teacher/',
        '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/',
        '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/tools/',
    ];

    /**
     * citation => the text that must appear inside the cited range of the legacy file.
     * Keys are exactly the strings that appear in the plugin's source and documents.
     */
    private const CLAIMS = [
        '_ai_config.php:120' => 'function elimu_ai_chat',
        '_ai_config.php:167-169' => 'isset($result[\'error\'][\'message\'])',
        '_ai_config.php:21-27' => 'putting it in git',
        '_ai_config.php:5' => 'The key used to be a string literal',
        '_ai_config.php:52-57' => '\'model\'   => \'gpt-4o-mini\'',
        '_ai_config.php:96-105' => 'if ($cfg[\'api_key\'] === \'\')',
        // The teacher perimeter of the fiche endpoints (Provider::authorFrom).
        '_fiche_common.php:50-53' => '$_SESSION[\'teacher_id\']',
        'login_setups.php:389' => '$_SESSION[\'teacher_id\'] =',
        '_fiche_common.php:117-124' => 'FROM subject_subsubjects ss',
        '_fiche_common.php:119' => 'FROM subject_subsubjects ss',
        '_fiche_common.php:138' => 'Real data needs it',
        '_fiche_common.php:226' => 'function elimu_fiche_watermark',
        '_fiche_common.php:291' => 'function elimu_eval_types',
        '_fiche_common.php:57' => 'SELECT teacher_id, school_id, teacher_level FROM teachers',
        '_fiche_common.php:90-97' => 'JSON_CONTAINS(',
        '_fiche_common.php:93' => 'JSON_CONTAINS(',
        '_fiche_schema.php:106' => 'CREATE TABLE IF NOT EXISTS `fiche_evaluation_questions`',
        '_fiche_schema.php:122' => 'CREATE TABLE IF NOT EXISTS `fiche_evaluation_options`',
        '_fiche_schema.php:48' => 'ADD COLUMN `fiche_type`',
        '_fiche_schema.php:49' => 'ADD COLUMN `matiere_id`',
        '_fiche_schema.php:50-52' => 'ADD COLUMN `matiere_groupe`',
        '_fiche_schema.php:53' => 'ADD COLUMN `updated_at`',
        '_fiche_schema.php:66-69' => 'just a loose',
        '_fiche_schema.php:77' => 'CREATE TABLE IF NOT EXISTS `fiche_evaluations`',
        '_fiche_schema.php:81' => '`school_id`',
        '_fiche_templates.php:30-33' => 'FIELD IDS ARE A CONTRACT',
        '_fiche_templates.php:339' => 'function elimu_eb_domaines',
        'chatgpt_request.php:16' => '\'content\' => $message',
        'chatgpt_request.php:2-9' => 'session_start();',
        'chatgpt_request.php:21' => 'curl_init(',
        'chatgpt_request.php:7' => '$api_key',
        'eval_generate.php:132-138' => 'Type d\'évaluation',
        'eval_generate.php:150-200' => 'if ($draft === null',
        '_fiche_schema.php:48-53' => 'ADD COLUMN `fiche_type`',
        'eval_generate.php:144' => 'elimu_ai_chat($systemPrompt, 0.5, 120)',
        'eval_generate.php:163-166' => 'foreach ($draft[\'questions\'] as $q)',
        'eval_generate.php:192' => 'max(0.0, (float)',
        'eval_generate.php:202-217' => '$sum = array_sum(array_column($questions',
        'eval_generate.php:57-67' => '$lesson = [];',
        'eval_generate.php:75' => 'strlen($lessonText) > 9000',
        'eval_generate.php:86' => 'CONSIGNE SUPPL',
        'eval_generate.php:89-93' => '$typeLabel = $meta',
        'eval_generate.php:95-142' => '$systemPrompt = <<<PROMPT',
        'eval_list.php:25' => 'LIMIT 1',
        'eval_list.php:53-56' => 'FROM fiche_evaluation_questions',
        'eval_list.php:68-71' => 'FROM fiche_evaluation_options',
        'eval_pdf.php:1-12' => 'TWO COPIES FROM ONE ROW',
        'eval_pdf.php:50-60' => '$corrige = (($_GET[\'copie\']',
        'eval_pdf.php:56-60' => 'SELECT e.*',
        'eval_pdf.php:8' => 'TWO COPIES FROM ONE ROW',
        'eval_save.php:109' => 'DELETE o FROM fiche_evaluation_options o',
        'eval_save.php:146-148' => 'INSERT INTO fiche_evaluation_questions',
        'eval_save.php:151-152' => 'INSERT INTO fiche_evaluation_options',
        'eval_save.php:156-189' => 'foreach ($questions as $q)',
        'eval_save.php:43-54' => '$titre = trim((string)($data[\'titre\']',
        'eval_save.php:49-50' => 'round((float)($data[\'bareme_total\']',
        'eval_save.php:52' => 'preg_match(',
        'eval_save.php:74' => 'UPDATE fiche_evaluations SET',
        'gen_routes.php:83-91' => 'assistant/lire-fiche',
        'generate_fiche.php:103' => 'SELECT contenu FROM book_pages',
        'generate_fiche.php:123-132' => '// Nettoyage du texte',
        'generate_fiche.php:124' => '[^\\P{C}',
        'generate_fiche.php:129' => 'MAX_CHARS = 6000',
        'generate_fiche.php:130-131' => 'if (strlen($pagesText) > $MAX_CHARS)',
        'generate_fiche.php:140-147' => 'domaineBlock',
        'generate_fiche.php:151-180' => '$systemPrompt = <<<PROMPT',
        'generate_fiche.php:185' => 'elimu_ai_chat($systemPrompt, 0.4)',
        'generate_fiche.php:191-196' => 'elimu_ai_json($ai[\'content\'])',
        'generate_fiche.php:37-46' => '$data[\'book_id\']',
        'generate_fiche.php:86-100' => 'elimu_book_db_ready',
        'generate_fiche.php:92-100' => 'elimu_book_can_read',
        'generate_fiche.php:98' => 'elimu_book_can_read',
        'get_fiche.php:26' => 'SELECT id, titre, classe, matiere, matiere_groupe, fiche_type,',
        'get_fiche.php:64-85' => 'elimu_fiche_json_out([',
        'save_fiche.php:110-113' => 'array_merge($existing[\'fiche_json\'], $content)',
        'save_fiche.php:116' => 'UPDATE fiches_saved SET',
        'save_fiche.php:147' => 'json_encode($content, JSON_UNESCAPED_UNICODE)',
        'save_fiche.php:157' => 'INSERT INTO fiches_saved',
        'save_fiche.php:183' => 'lastInsertId',
        'save_fiche.php:61-70' => 'The subject group is NEVER taken from the request',
        'save_fiche.php:72' => 'if ($matiere_id !== null && $classe !== \'\')',
        'save_fiche.php:88-102' => 'Accepts the union of EVERY template\'s fields',
        'save_questionnaire.php:106' => 'INSERT INTO questionnaire_questions',
        'save_questionnaire.php:112' => 'INSERT INTO questionnaire_options',
        'save_questionnaire.php:88' => 'INSERT INTO questionnaires',
        'teacher_preparation.php:590' => 'ai/fiche_history.php',
    ];

    /** @return array<string, string> file name => absolute path, first match wins */
    private function legacyIndex(): array
    {
        $index = [];
        foreach (self::LEGACY_ROOTS as $root) {
            foreach (glob($root . '*.php') ?: [] as $path) {
                $index[basename($path)] ??= $path;
            }
        }
        return $index;
    }

    /** @return list<string> every citation in the plugin's source and documents */
    private function citationsInThePlugin(): array
    {
        $root = PhpSource::root();
        $files = array_merge(
            PhpSource::filesUnder('Domain'),
            PhpSource::filesUnder('Application'),
            PhpSource::filesUnder('Infrastructure'),
            PhpSource::filesUnder('API'),
            ['Provider.php', 'README.md', 'CLAUDE.md', 'CHANGELOG.md'],
            array_map(static fn (string $f): string => substr($f, strlen($root) + 1), glob($root . '/docs/*.md') ?: []),
        );

        $found = [];
        foreach ($files as $file) {
            $path = str_starts_with($file, '/') ? $file : $root . '/' . $file;
            if (!is_file($path)) {
                continue;
            }
            // Source is read comment-stripped everywhere EXCEPT here: a citation
            // lives in a comment by design, so the citation sweep reads raw text.
            preg_match_all('/\b([a-z_]+\.php):(\d+)(?:-(\d+))?\b/', (string) file_get_contents($path), $m, PREG_SET_ORDER);
            foreach ($m as $x) {
                $found[] = $x[1] . ':' . $x[2] . (isset($x[3]) && $x[3] !== '' ? '-' . $x[3] : '');
            }
        }
        return array_values(array_unique($found));
    }

    protected function setUp(): void
    {
        if (!is_dir('/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/ai')) {
            self::markTestSkipped('The legacy ElimuSystem tree is not checked out on this machine.');
        }
    }

    public function test_every_citation_in_the_plugin_has_an_assertion(): void
    {
        $unasserted = array_values(array_diff($this->citationsInThePlugin(), array_keys(self::CLAIMS)));
        self::assertSame([], $unasserted, 'citations with no assertion below');
    }

    public function test_every_assertion_is_still_cited_somewhere(): void
    {
        $dead = array_values(array_diff(array_keys(self::CLAIMS), $this->citationsInThePlugin()));
        self::assertSame([], $dead, 'assertions whose citation no longer appears in the plugin');
    }

    public function test_every_needle_appears_inside_its_cited_legacy_range(): void
    {
        $index = $this->legacyIndex();
        foreach (self::CLAIMS as $citation => $needle) {
            [$file, $range] = explode(':', $citation);
            self::assertArrayHasKey($file, $index, "legacy file {$file} is missing");
            [$from, $to] = array_pad(explode('-', $range), 2, $range);
            $lines = file($index[$file], FILE_IGNORE_NEW_LINES);
            self::assertNotFalse($lines);
            self::assertLessThanOrEqual(count($lines), (int) $to, "{$citation} points past the end of {$file}");
            $slice = implode("\n", array_slice($lines, (int) $from - 1, (int) $to - (int) $from + 1));
            self::assertStringContainsString($needle, $slice, "{$citation} does not contain the claimed text");
        }
    }
}

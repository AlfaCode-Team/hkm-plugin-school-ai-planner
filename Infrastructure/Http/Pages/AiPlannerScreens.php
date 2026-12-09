<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Http\Pages;

use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;

/**
 * The props of the four teacher pages.
 *
 * Every page prop is built HERE, from the contract's own arrays, by an ALLOWLIST:
 * a key the screen does not name is never serialised into the page object, and
 * that object is sent to the browser. The contract already narrows its output
 * (a list carries no content; the student copy carries no correction). This
 * class does not rely on that alone: it reconstructs each row from the fields it
 * names, so a field added to the contract later stays off the page until a
 * screen asks for it.
 *
 * It is a VIEW MAPPER, not a read model. It runs no query and holds no rule of
 * its own. Ownership is enforced upstream, in SQL, by the contract.
 *
 * Model text is returned as DATA. The page renders it as text. Nothing here
 * marks it as HTML.
 */
final class AiPlannerScreens
{
    private const STATUS = [
        'brouillon' => 'Brouillon',
        'pret'      => 'Prêt',
        'archive'   => 'Archivée',
    ];

    private const ANSWER = [
        'text'       => 'Réponse rédigée',
        'options'    => 'Choix unique',
        'checkboxes' => 'Choix multiples',
        'vrai_faux'  => 'Vrai ou faux',
        'numerique'  => 'Réponse numérique',
    ];

    /**
     * @param list<array<string, mixed>> $fiches the contract's list summaries
     * @return array{fiches: list<array<string, mixed>>, refusal: ?string}
     */
    public static function fiches(array $fiches, ?string $refusal = null): array
    {
        return [
            'fiches'  => array_values(array_map(self::ficheRow(...), $fiches)),
            'refusal' => $refusal,
        ];
    }

    /**
     * @param ?array<string, mixed> $fiche the contract's full read of one sheet
     * @return array{fiche: ?array<string, mixed>, refusal: ?string}
     */
    public static function fiche(?array $fiche, ?string $refusal = null): array
    {
        return [
            'fiche'   => $fiche === null ? null : self::sheet($fiche),
            'refusal' => $refusal,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows the contract's teacher-copy reads
     * @return array<string, mixed>
     */
    public static function evaluations(string $type, array $rows, ?string $refusal = null): array
    {
        return [
            'type'        => $type,
            'types'       => array_map(
                static fn (EvaluationType $t): array => ['value' => $t->value, 'label' => $t->label()],
                EvaluationType::cases(),
            ),
            'evaluations' => array_values(array_map(self::evaluationRow(...), $rows)),
            'refusal'     => $refusal,
        ];
    }

    /**
     * @param ?array<string, mixed> $evaluation the contract's read, already in the copy asked for
     * @return array<string, mixed>
     */
    public static function evaluation(?array $evaluation, string $copie, ?string $refusal = null): array
    {
        $copie = $copie === 'eleve' ? 'eleve' : 'corrige';

        return [
            'evaluation' => $evaluation === null ? null : self::paper($evaluation, $copie),
            'copie'      => $copie,
            'refusal'    => $refusal,
        ];
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private static function ficheRow(array $f): array
    {
        return [
            'id'            => (int) $f['id'],
            'titre'         => (string) $f['titre'],
            'classe'        => (string) $f['classe'],
            'niveau'        => (string) $f['niveau'],
            'matiere_label' => (string) $f['matiere_label'],
            'type_label'    => (string) $f['type_label'],
            'created_at'    => (string) $f['created_at'],
        ];
    }

    /**
     * The sheet, laid out by its model's own sections. Only fields with text are
     * shown. A stored field the model does not declare is shown last, under its
     * id, so no saved text is ever hidden from the teacher who wrote it.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function sheet(array $f): array
    {
        $model   = ModelCatalogue::find((string) $f['fiche_type']);
        $content = is_array($f['content'] ?? null) ? $f['content'] : [];

        $declared = [];
        $sections = [];
        foreach ($model->sections as $section) {
            $fields = [];
            foreach ($section['fields'] as $field) {
                $id = (string) $field['id'];
                $declared[$id] = true;
                $text = (string) ($content[$id] ?? '');
                if (trim($text) !== '') {
                    $fields[] = ['id' => $id, 'label' => (string) ($field['label'] ?? $id), 'text' => $text];
                }
            }
            if ($fields !== []) {
                $sections[] = ['title' => (string) $section['title'], 'fields' => $fields];
            }
        }

        $undeclared = [];
        foreach ($content as $id => $text) {
            if (!isset($declared[(string) $id]) && trim((string) $text) !== '') {
                $undeclared[] = ['id' => (string) $id, 'label' => (string) $id, 'text' => (string) $text];
            }
        }
        if ($undeclared !== []) {
            $sections[] = ['title' => 'Autres champs enregistrés', 'fields' => $undeclared];
        }

        return [
            'id'             => (int) $f['id'],
            'titre'          => (string) $f['titre'],
            'classe'         => (string) $f['classe'],
            'niveau'         => (string) $f['niveau'],
            'matiere_label'  => (string) $f['matiere_label'],
            'type_label'     => (string) $f['type_label'],
            'domaine'        => (string) $f['domaine'],
            'sous_domaine'   => (string) $f['sous_domaine'],
            'page_from'      => $f['page_from'] ?? null,
            'page_to'        => $f['page_to'] ?? null,
            'created_at'     => (string) $f['created_at'],
            'origin'         => (string) $f['origin'],
            'ai_model'       => $f['ai_model'] ?? null,
            'sections'       => $sections,
        ];
    }

    /** @param array<string, mixed> $e @return array<string, mixed> */
    private static function evaluationRow(array $e): array
    {
        return [
            'id'            => (int) $e['id'],
            'titre'         => (string) $e['titre'],
            'classe'        => (string) $e['classe'],
            'matiere_label' => (string) $e['matiere_label'],
            'bareme_total'  => $e['bareme_total'],
            'duree_minutes' => $e['duree_minutes'],
            'date_prevue'   => $e['date_prevue'] ?? null,
            'status_label'  => self::STATUS[(string) $e['status']] ?? (string) $e['status'],
            'question_count' => count($e['questions'] ?? []),
        ];
    }

    /**
     * One évaluation, in the copy asked for. The student copy is rebuilt from the
     * texte of each choice ALONE, and no correction is copied into it. The
     * presenter already omits both; this method would still omit them if it did not.
     *
     * @param array<string, mixed> $e
     * @return array<string, mixed>
     */
    private static function paper(array $e, string $copie): array
    {
        $student = $copie === 'eleve';
        $type    = EvaluationType::tryKnown((string) ($e['type'] ?? ''));

        return [
            'id'            => (int) $e['id'],
            'titre'         => (string) $e['titre'],
            'type_label'    => $type?->label() ?? (string) ($e['type'] ?? ''),
            'classe'        => (string) $e['classe'],
            'matiere_label' => (string) $e['matiere_label'],
            'consigne'      => (string) $e['consigne'],
            'bareme_total'  => $e['bareme_total'],
            'duree_minutes' => $e['duree_minutes'],
            'date_prevue'   => $e['date_prevue'] ?? null,
            'status_label'  => self::STATUS[(string) $e['status']] ?? (string) $e['status'],
            'origin'        => (string) $e['origin'],
            'ai_model'      => $e['ai_model'] ?? null,
            'questions'     => array_map(
                static fn (array $q): array => self::question($q, $student),
                is_array($e['questions'] ?? null) ? $e['questions'] : [],
            ),
        ];
    }

    /** @param array<string, mixed> $q @return array<string, mixed> */
    private static function question(array $q, bool $student): array
    {
        $options = array_map(
            static fn (array $o): array => $student
                ? ['texte' => (string) $o['texte']]
                : ['texte' => (string) $o['texte'], 'correcte' => (bool) ($o['correcte'] ?? false)],
            is_array($q['options'] ?? null) ? $q['options'] : [],
        );

        $row = [
            'position'   => (int) $q['position'],
            'question'   => (string) $q['question'],
            'type_label' => self::ANSWER[(string) ($q['type'] ?? '')] ?? (string) ($q['type'] ?? ''),
            'points'     => $q['points'],
            'options'    => $options,
        ];
        if (!$student) {
            $row['correction'] = (string) ($q['correction'] ?? '');
        }
        return $row;
    }
}

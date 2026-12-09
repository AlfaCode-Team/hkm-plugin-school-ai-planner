<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Models;

/**
 * Which préparation model a teacher may use, and which one to pre-select.
 *
 * Legacy source: ai/_fiche_templates.php (elimu_teacher_levels,
 * elimu_fiche_templates_for, elimu_fiche_type_allowed, elimu_fiche_level_of_class,
 * elimu_fiche_default_type) and ai/_fiche_common.php (elimu_fiche_matiere_label).
 *
 * No state. Nothing is cached in a static: the definitions are small and pure,
 * and a static would outlive a request under OpenSwoole.
 */
final class ModelCatalogue
{
    public const FALLBACK = 'secondaire';

    /** @return array<string, FicheModel> every model, keyed by its code */
    public static function all(): array
    {
        $out = [];
        foreach (ModelDefinitions::models() as $code => $definition) {
            $out[$code] = FicheModel::fromDefinition((string) $code, $definition);
        }
        return $out;
    }

    /**
     * The model for a stored code, or the secondaire model for an unknown or
     * empty code. Legacy: elimu_fiche_template().
     */
    public static function find(?string $code): FicheModel
    {
        $all = self::all();
        return $all[trim((string) $code)] ?? $all[self::FALLBACK];
    }

        /**
     * Every field id of every model, de-duplicated. The save endpoint accepts
     * this whole set, not one model's, so switching model mid-edit never drops
     * text already typed.
     *
     * @return list<string>
     */
    public static function allFieldIds(): array
    {
        $ids = [];
        foreach (self::all() as $model) {
            foreach ($model->fieldIds() as $id) {
                $ids[$id] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * Academic levels named by a teacher_level value, matched by TOKEN.
     *
     * Live data reads "Secondary", "Primary", "Primary & Secondary",
     * "Maternelle & Primary", and so on. Comparing the whole string would
     * silently exclude the teachers who hold two levels.
     *
     * @return list<string> subset of maternelle|primaire|secondaire
     */
    public static function teacherLevels(?string $teacherLevel): array
    {
        $raw = (string) $teacherLevel;
        $out = [];
        if (preg_match('/maternelle/ui', $raw)) {
            $out[] = 'maternelle';
        }
        // "Primary" is the stored spelling; "primaire" is accepted too.
        if (preg_match('/primar(y|ie)|primaire/ui', $raw)) {
            $out[] = 'primaire';
        }
        if (preg_match('/secondar(y|ie)|secondaire/ui', $raw)) {
            $out[] = 'secondaire';
        }
        return $out;
    }

    /**
     * The models this teacher may use. A model is offered when the teacher
     * holds ANY level it declares.
     *
     * DELIBERATE, INHERITED: this FALLS BACK TO EVERY MODEL when the level is
     * blank or unrecognised. An empty picker is a dead screen, and teacher_level
     * is free text a school writes in ways nobody has enumerated. Locking a
     * teacher out of their own work over an unparsed string was judged the worse
     * failure. The fallback is logged by the service, so it is visible.
     *
     * @return array<string, FicheModel>
     */
    public static function allowedFor(?string $teacherLevel): array
    {
        $all    = self::all();
        $levels = self::teacherLevels($teacherLevel);
        if ($levels === []) {
            return $all;
        }

        $allowed = [];
        foreach ($all as $code => $model) {
            if (array_intersect($levels, $model->levels) !== []) {
                $allowed[$code] = $model;
            }
        }
        return $allowed !== [] ? $allowed : $all;
    }

    public static function isAllowed(?string $code, ?string $teacherLevel): bool
    {
        return isset(self::allowedFor($teacherLevel)[trim((string) $code)]);
    }

    /**
     * The academic level a class label belongs to. A class is secondary unless
     * its name says maternelle or primaire. Kept identical to the class
     * endpoints' own test on purpose: two definitions of "primaire" in one app
     * is a bug waiting to happen.
     */
    public static function levelOfClass(?string $className): string
    {
        $n = (string) $className;
        if ($n === '') {
            return '';
        }
        if (stripos($n, 'maternelle') !== false) {
            return 'maternelle';
        }
        if (stripos($n, 'primaire') !== false || stripos($n, 'primary') !== false) {
            return 'primaire';
        }
        return 'secondaire';
    }

    /**
     * The model to PRE-SELECT. A suggestion only: the picker stays enabled,
     * because a 7ème EB class is spelled a dozen ways across schools.
     *
     * The guess comes from the CLASS name, which says nothing about what the
     * teacher is cleared for, so the result is clamped to {@see allowedFor()}.
     */
    public static function defaultFor(?string $className, ?string $matiere, ?string $teacherLevel): string
    {
        $level = self::levelOfClass($className);
        if ($level === '') {
            $tl = (string) $teacherLevel;
            if (stripos($tl, 'maternelle') !== false) {
                $level = 'maternelle';
            } elseif (stripos($tl, 'primary') !== false || stripos($tl, 'primaire') !== false) {
                $level = 'primaire';
            } else {
                $level = 'secondaire';
            }
        }

        // "7ème EB" / "8ème EB": the Éducation de Base classes the APC guide is
        // written for. The science test refines nothing today — the APC model is
        // the right sheet for any EB class — and is kept so the two can diverge.
        $isEb = (bool) preg_match('/\b(7|8|7è|8è|7ème|8ème|VII|VIII)\b/ui', (string) $className)
             && (bool) preg_match('/\b(EB|E\.B|base)\b/ui', (string) $className);

        if ($level === 'maternelle') {
            $guess = 'maternelle';
        } elseif ($isEb) {
            $guess = 'sciences_eb';
        } else {
            $guess = $level === 'primaire' ? 'primaire' : 'secondaire';
        }

        $allowed = self::allowedFor($teacherLevel);
        if (isset($allowed[$guess])) {
            return $guess;
        }
        return (string) array_key_first($allowed);
    }
    /**
     * The prompt material for a model: the JSON skeleton the reply must follow,
     * and one hint line per field. Built from the same definition the form
     * renders, so the prompt cannot ask for a field the form has no box for.
     *
     * @return array{skeleton: array<string, string|list<never>>, hints: list<string>}
     */
    public static function promptShape(FicheModel $model): array
    {
        $skeleton = [];
        $hints    = [];
        foreach ($model->aiFields() as $field) {
            $id = (string) $field['id'];
            $skeleton[$id] = ($field['type'] ?? '') === 'list' ? [] : '';
            $hints[] = !empty($field['hint'])
                ? '- "' . $id . '" (' . $field['label'] . ') : ' . $field['hint']
                : '- "' . $id . '" : ' . $field['label'] . '.';
        }
        return ['skeleton' => $skeleton, 'hints' => $hints];
    }
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Support;

use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Option;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Question;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;

/**
 * Renders an évaluation for the teacher, or for the STUDENT copy.
 *
 * THE CORRECTION IS THE TEACHER'S COPY OF THE ANSWER. Legacy source:
 * eval_pdf.php:1-12 and eval_pdf.php:50-60, which builds the student sheet and the
 * corrigé from ONE row and enforces the difference here. The student copy
 * carries no `correction`, and no choice carries its `correct` flag. Both are
 * the failure this class exists to prevent, and EvaluationPresenterTest removes
 * each one and watches the test go red.
 */
final class EvaluationPresenter
{
    public const COPY_STUDENT = 'eleve';
    public const COPY_TEACHER = 'corrige';

    /** @return array<string, mixed> */
    public static function render(EvaluationRecord $e, string $copy): array
    {
        $student = $copy === self::COPY_STUDENT;

        return [
            'id'             => (int) $e->id,
            'fiche_id'       => $e->ficheId,
            'type'           => $e->type->value,
            'titre'          => $e->titre,
            'classe'         => $e->classe,
            'matiere'        => $e->matiere,
            'matiere_groupe' => $e->matiereGroupe,
            'matiere_label'  => SubjectLabel::label($e->matiere, $e->matiereGroupe),
            'consigne'       => $e->consigne,
            'bareme_total'   => self::points($e->baremeCenti),
            'duree_minutes'  => $e->dureeMinutes,
            'date_prevue'    => $e->datePrevue,
            'status'         => $e->status->value,
            'copie'          => $student ? self::COPY_STUDENT : self::COPY_TEACHER,
            'origin'         => $e->provenance->origin,
            'ai_model'       => $e->provenance->model,
            'prompt_version' => $e->provenance->promptVersion?->value,
            'questions'      => array_map(
                static fn (Question $q, int $i): array => self::question($q, $i, $student),
                $e->questions,
                array_keys($e->questions),
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function question(Question $q, int $index, bool $student): array
    {
        $row = [
            'position'    => $index + 1,
            'question'    => $q->text,
            'type'        => $q->type->value,
            'points'      => self::points($q->pointsCenti),
            'options'     => array_map(
                static fn (Option $o): array => $student
                    ? ['texte' => $o->text]
                    : ['texte' => $o->text, 'correcte' => $o->correct],
                $q->options,
            ),
        ];
        if (!$student) {
            $row['correction'] = $q->correction;
        }
        return $row;
    }

    /** Hundredths to a number that prints as 20 or 2.5, never 20.00. */
    public static function points(int $centi): int|float
    {
        return $centi % 100 === 0 ? intdiv($centi, 100) : round($centi / 100, 2);
    }
}

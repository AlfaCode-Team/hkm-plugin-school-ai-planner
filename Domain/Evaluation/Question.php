<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/**
 * One question of an évaluation. Legacy table: fiche_evaluation_questions, with
 * its choices in fiche_evaluation_options.
 *
 * POINTS ARE INTEGER HUNDREDTHS. A float barème drifts by a centime when a
 * draft is rescaled; integer arithmetic does not. `pointsCenti` 250 is 2,50.
 *
 * The correction is the TEACHER'S copy of the answer. It is shown on the
 * corrigé and never on the student copy (see EvaluationPresenter).
 */
final readonly class Question
{
    /** @param list<Option> $options */
    public function __construct(
        public string $text,
        public AnswerType $type,
        public int $pointsCenti,
        public string $correction,
        public array $options,
    ) {
        if (trim($text) === '') {
            throw new \DomainException('Une question ne peut pas être vide.');
        }
        if ($pointsCenti < 0) {
            throw new \DomainException('Les points d\'une question ne peuvent pas être négatifs.');
        }
        if (!$type->isChoice() && $options !== []) {
            throw new \DomainException('Seule une question à choix porte des options.');
        }
        if ($type->isChoice() && count($options) < 2) {
            throw new \DomainException('Une question à choix doit porter au moins deux options.');
        }
    }
}

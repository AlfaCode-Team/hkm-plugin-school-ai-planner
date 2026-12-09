<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

/** A request for a model draft of an évaluation, built from a saved fiche. */
final readonly class DraftEvaluationInput
{
    public function __construct(
        public int $ficheId,
        public string $type,
        public ?int $questionCount,
        public ?float $baremeTotal,
        public ?int $dureeMinutes,
        public string $instructions,
    ) {}
}

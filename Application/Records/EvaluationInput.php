<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/** A request to save an évaluation. The questions are already parsed and checked. */
final readonly class EvaluationInput
{
    /** @param list<\Plugins\SchoolAiPlanner\Domain\Evaluation\Question> $questions */
    public function __construct(
        public ?int $id,
        public int $ficheId,
        public string $type,
        public string $titre,
        public string $consigne,
        public float $baremeTotal,
        public int $dureeMinutes,
        public ?string $datePrevue,
        public ?string $status,
        public array $questions,
        public Provenance $provenance,
    ) {}
}

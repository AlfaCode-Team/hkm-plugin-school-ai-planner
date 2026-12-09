<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/** A reviewed, shape-checked model draft of an évaluation. Not yet saved. */
final readonly class EvaluationDraft
{
    /** @param list<Question> $questions */
    public function __construct(
        public string $titre,
        public string $consigne,
        public array $questions,
    ) {}
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/** One choice of a choice question. Legacy column: fiche_evaluation_options. */
final readonly class Option
{
    public const MAX_LENGTH = 500;

    public function __construct(
        public string $text,
        public bool $correct,
    ) {
        if (trim($text) === '') {
            throw new \DomainException('Un choix de réponse ne peut pas être vide.');
        }
    }
}

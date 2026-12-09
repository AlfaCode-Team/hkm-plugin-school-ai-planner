<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\DTO;

/** A request for a model draft of an évaluation built from a saved fiche. */
final readonly class DraftEvaluationCommand
{
    public function __construct(
        public int $ficheId,
        public string $type,
        public ?int $questionCount,
        public ?float $baremeTotal,
        public ?int $dureeMinutes,
        public string $instructions,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            ficheId:       (int) (Input::int($d['fiche_id'] ?? null) ?? 0),
            type:          Input::text($d['type'] ?? ''),
            questionCount: Input::int($d['nb_questions'] ?? null),
            baremeTotal:   Input::float($d['bareme_total'] ?? null),
            dureeMinutes:  Input::int($d['duree_minutes'] ?? null),
            instructions:  Input::text($d['instructions'] ?? ''),
        );
    }
}

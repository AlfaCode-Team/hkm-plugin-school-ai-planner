<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\DTO;

/** A request to create or update an évaluation. Questions are parsed by the facade. */
final readonly class EvaluationCommand
{
    /** @param list<mixed> $questions */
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
        public ?string $origin,
        public ?string $aiModel,
        public ?string $promptVersion,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            id:            Input::int($d['id'] ?? null),
            ficheId:       (int) (Input::int($d['fiche_id'] ?? null) ?? 0),
            type:          Input::text($d['type'] ?? ''),
            titre:         Input::text($d['titre'] ?? ''),
            consigne:      Input::text($d['consigne'] ?? ''),
            baremeTotal:   Input::float($d['bareme_total'] ?? 20) ?? 20.0,
            dureeMinutes:  Input::int($d['duree_minutes'] ?? 30) ?? 30,
            datePrevue:    isset($d['date_prevue']) && Input::text($d['date_prevue']) !== '' ? Input::text($d['date_prevue']) : null,
            status:        isset($d['status']) ? Input::text($d['status']) : null,
            questions:     Input::list($d['questions'] ?? []),
            origin:        isset($d['origin']) ? Input::text($d['origin']) : null,
            aiModel:       isset($d['ai_model']) ? Input::text($d['ai_model']) : null,
            promptVersion: isset($d['prompt_version']) ? Input::text($d['prompt_version']) : null,
        );
    }
}

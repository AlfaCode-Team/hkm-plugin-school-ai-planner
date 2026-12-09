<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\DTO;

/** A request to create or update a préparation. Provenance is the client's claim. */
final readonly class FicheCommand
{
    /** @param array<string, mixed> $content */
    public function __construct(
        public ?int $id,
        public ?int $bookId,
        public ?int $pageFrom,
        public ?int $pageTo,
        public string $niveau,
        public string $classe,
        public string $titre,
        public string $domaine,
        public string $sousDomaine,
        public ?int $matiereId,
        public string $matiere,
        public string $ficheType,
        public array $content,
        public ?string $origin,
        public ?string $aiModel,
        public ?string $promptVersion,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            id:            Input::int($d['id'] ?? null),
            bookId:        Input::int($d['book_id'] ?? null),
            pageFrom:      Input::int($d['page_from'] ?? null),
            pageTo:        Input::int($d['page_to'] ?? null),
            niveau:        Input::text($d['niveau'] ?? ''),
            classe:        Input::text($d['classe'] ?? ''),
            titre:         Input::text($d['titre'] ?? ''),
            domaine:       Input::text($d['domaine'] ?? ''),
            sousDomaine:   Input::text($d['sous_domaine'] ?? ''),
            matiereId:     Input::int($d['matiere_id'] ?? null),
            matiere:       Input::text($d['matiere'] ?? ''),
            ficheType:     Input::text($d['fiche_type'] ?? ''),
            content:       Input::list($d['fiche_json'] ?? []),
            origin:        isset($d['origin']) ? Input::text($d['origin']) : null,
            aiModel:       isset($d['ai_model']) ? Input::text($d['ai_model']) : null,
            promptVersion: isset($d['prompt_version']) ? Input::text($d['prompt_version']) : null,
        );
    }
}

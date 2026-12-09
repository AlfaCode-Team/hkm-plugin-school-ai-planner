<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\DTO;

/** A request for a model draft of a préparation from a book's pages. */
final readonly class DraftFicheCommand
{
    public function __construct(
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
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            bookId:      Input::int($d['book_id'] ?? null),
            pageFrom:    Input::int($d['page_from'] ?? null),
            pageTo:      Input::int($d['page_to'] ?? null),
            niveau:      Input::text($d['niveau'] ?? ''),
            classe:      Input::text($d['classe'] ?? ''),
            titre:       Input::text($d['titre'] ?? ''),
            domaine:     Input::text($d['domaine'] ?? ''),
            sousDomaine: Input::text($d['sous_domaine'] ?? ''),
            matiereId:   Input::int($d['matiere_id'] ?? null),
            matiere:     Input::text($d['matiere'] ?? ''),
            ficheType:   Input::text($d['fiche_type'] ?? ''),
        );
    }
}

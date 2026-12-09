<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

/** A request for a model draft of a préparation, from a book's pages. */
final readonly class DraftFicheInput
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
}

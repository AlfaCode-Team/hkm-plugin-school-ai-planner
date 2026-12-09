<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/** A saved préparation. Legacy table: fiches_saved. */
final readonly class FicheRecord
{
    /** @param array<string, string> $content field id => text */
    public function __construct(
        public ?int $id,
        public string $teacherId,
        public ?int $bookId,
        public ?int $pageFrom,
        public ?int $pageTo,
        public string $niveau,
        public string $ficheType,
        public string $classe,
        public string $matiere,
        public ?int $matiereId,
        public ?string $matiereGroupe,
        public ?string $domaine,
        public ?string $sousDomaine,
        public string $titre,
        public array $content,
        public Provenance $provenance,
        public ?string $createdAt = null,
    ) {}
}

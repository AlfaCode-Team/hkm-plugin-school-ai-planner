<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * A request to save a préparation, after the controller has read it. Nothing
 * here is trusted yet: the service checks the class, the subject and the model.
 */
final readonly class FicheInput
{
    /** @param array<string, mixed> $content raw `fiche_json` from the request */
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
        public Provenance $provenance,
    ) {}
}

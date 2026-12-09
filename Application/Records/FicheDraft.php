<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * A reviewed, shape-checked model draft of a préparation. NOT saved: the teacher
 * reviews it and then posts it back through the save endpoint.
 */
final readonly class FicheDraft
{
    /** @param array<string, string|list<string>> $body the model's own shape: text or list per field */
    public function __construct(
        public string $ficheType,
        public string $matiere,
        public ?int $matiereId,
        public ?string $matiereGroupe,
        public array $body,
        public Provenance $provenance,
    ) {}
}

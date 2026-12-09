<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

/** One subject row of the school catalogue, as the adapter reports it. */
final readonly class CatalogueSubject
{
    public function __construct(
        public int $id,
        public string $name,
        public int $groupId,
        public string $groupName,
        public ?string $groupSubtitle,
    ) {}
}

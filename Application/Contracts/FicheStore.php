<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Contracts;

use Plugins\SchoolAiPlanner\Application\Records\FicheRecord;

/** Persistence of préparations. Every read and write is scoped to one teacher. */
interface FicheStore
{
    public function find(string $teacherId, int $id): ?FicheRecord;

    /** @return list<FicheRecord> newest first */
    public function list(string $teacherId, int $limit): array;

    /** @return int the new id */
    public function insert(FicheRecord $fiche): int;

    /** Only the owner's row changes. @return bool false when no owned row matched */
    public function update(string $teacherId, int $id, FicheRecord $fiche): bool;
}

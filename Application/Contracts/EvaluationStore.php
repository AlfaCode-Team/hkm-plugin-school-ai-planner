<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Contracts;

use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;

/** Persistence of évaluations and their questions and choices. */
interface EvaluationStore
{
    public function find(string $teacherId, int $id): ?EvaluationRecord;

    /** @return list<EvaluationRecord> newest first, questions loaded */
    public function list(string $teacherId, EvaluationType $type, int $limit): array;

    /** @return int the new id */
    public function insert(EvaluationRecord $evaluation): int;

    /**
     * Rewrites the owner's row AND replaces its questions and choices. The
     * caller owns the transaction; this method does not begin one.
     */
    public function replace(string $teacherId, int $id, EvaluationRecord $evaluation): bool;

    /** Removes the owner's evaluation and its children. */
    public function delete(string $teacherId, int $id): bool;
}

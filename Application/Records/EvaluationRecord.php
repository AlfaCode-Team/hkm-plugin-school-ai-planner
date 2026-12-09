<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Question;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/** A saved évaluation with its questions. Legacy table: fiche_evaluations. */
final readonly class EvaluationRecord
{
    /** @param list<Question> $questions */
    public function __construct(
        public ?int $id,
        public int $ficheId,
        public string $teacherId,
        public EvaluationType $type,
        public string $titre,
        public string $classe,
        public string $matiere,
        public string $matiereGroupe,
        public string $consigne,
        public int $baremeCenti,
        public int $dureeMinutes,
        public ?string $datePrevue,
        public EvaluationStatus $status,
        public Provenance $provenance,
        public array $questions,
        public ?string $createdAt = null,
    ) {}
}

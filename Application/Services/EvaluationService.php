<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Services;

use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Contracts\EvaluationStore;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Application\Support\EvaluationPresenter;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationDetails;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * Évaluations: save, read, list and delete.
 *
 * Legacy source: ai/eval_save.php, ai/eval_list.php. The legacy's own note is
 * kept in substance: questions are replaced wholesale on an update, inside a
 * transaction, because these rows belong to one evaluation being edited right
 * now and nothing reads them between the delete and the insert.
 *
 * OWNERSHIP OF THE FICHE AUTHORISES THE EVALUATION. Checking only the evaluation
 * row would let a teacher attach a sheet to somebody else's préparation by id.
 */
final readonly class EvaluationService
{
    public const LIST_LIMIT = 300;

    public function __construct(
        private EvaluationStore $evaluations,
        private FicheStore $fiches,
        private TransactionManager $tx,
    ) {}

    public function save(Author $author, EvaluationInput $in): EvaluationRecord
    {
        $type = EvaluationType::tryKnown($in->type)
            ?? throw PlannerRefused::invalid("Type d'évaluation inconnu.");
        if ($in->ficheId <= 0) {
            throw PlannerRefused::invalid('Une évaluation doit être rattachée à une préparation.');
        }

        $fiche = $this->fiches->find($author->teacherId, $in->ficheId)
            ?? throw PlannerRefused::notFound('Fiche introuvable.');

        $details = $this->details($in);
        if ($in->questions === []) {
            throw PlannerRefused::invalid('Ajoutez au moins une question.');
        }

        $existing = null;
        if ($in->id !== null) {
            $existing = $this->evaluations->find($author->teacherId, $in->id)
                ?? throw PlannerRefused::notFound('Évaluation introuvable.');
        }

        // Classe, subject and group are copied from the FICHE, as the legacy did:
        // an evaluation cannot name a subject its parent sheet does not teach.
        $record = new EvaluationRecord(
            id:            $in->id,
            ficheId:       $in->ficheId,
            teacherId:     $author->teacherId,
            type:          $type,
            titre:         $details->titre,
            classe:        $fiche->classe,
            matiere:       $fiche->matiere,
            matiereGroupe: (string) $fiche->matiereGroupe,
            consigne:      $details->consigne,
            baremeCenti:   $details->baremeCenti,
            dureeMinutes:  $details->dureeMinutes,
            datePrevue:    $details->datePrevue,
            status:        $details->status,
            provenance:    $existing !== null && $existing->provenance->origin === 'ai'
                               ? $existing->provenance
                               : $in->provenance,
            questions:     $in->questions,
        );

        $this->tx->begin();
        try {
            if ($in->id !== null) {
                if (!$this->evaluations->replace($author->teacherId, $in->id, $record)) {
                    throw PlannerRefused::notFound('Évaluation introuvable.');
                }
                $id = $in->id;
            } else {
                $id = $this->evaluations->insert($record);
            }
            $this->tx->commit();
        } catch (\Throwable $e) {
            if ($this->tx->inTransaction()) {
                $this->tx->rollback();
            }
            throw $e;
        }

        return new EvaluationRecord(
            id:            $id,
            ficheId:       $record->ficheId,
            teacherId:     $record->teacherId,
            type:          $record->type,
            titre:         $record->titre,
            classe:        $record->classe,
            matiere:       $record->matiere,
            matiereGroupe: $record->matiereGroupe,
            consigne:      $record->consigne,
            baremeCenti:   $record->baremeCenti,
            dureeMinutes:  $record->dureeMinutes,
            datePrevue:    $record->datePrevue,
            status:        $record->status,
            provenance:    $record->provenance,
            questions:     $record->questions,
        );
    }

    public function evaluation(Author $author, int $id): EvaluationRecord
    {
        return $this->evaluations->find($author->teacherId, $id)
            ?? throw PlannerRefused::notFound('Évaluation introuvable.');
    }

    /** @return list<EvaluationRecord> */
    public function evaluationsOf(Author $author, string $type): array
    {
        $kind = EvaluationType::tryKnown($type)
            ?? throw PlannerRefused::invalid("Type d'évaluation inconnu.");
        return $this->evaluations->list($author->teacherId, $kind, self::LIST_LIMIT);
    }

    public function delete(Author $author, int $id): void
    {
        $this->evaluation($author, $id);

        $this->tx->begin();
        try {
            $this->evaluations->delete($author->teacherId, $id);
            $this->tx->commit();
        } catch (\Throwable $e) {
            if ($this->tx->inTransaction()) {
                $this->tx->rollback();
            }
            throw $e;
        }
    }
    private function details(EvaluationInput $in): EvaluationDetails
    {
        try {
            return EvaluationDetails::of(
                titre:        $in->titre,
                consigne:     $in->consigne,
                baremeCenti:  (int) round($in->baremeTotal * 100),
                dureeMinutes: $in->dureeMinutes,
                datePrevue:   $in->datePrevue,
                status:       $in->status,
            );
        } catch (\DomainException $e) {
            throw PlannerRefused::invalid($e->getMessage());
        }
    }
}

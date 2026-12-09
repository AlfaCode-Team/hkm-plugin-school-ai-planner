<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolAiPlanner\Application\Contracts\EvaluationStore;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Domain\Evaluation\AnswerType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Option;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Question;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * `fiche_evaluations`, `fiche_evaluation_questions`, `fiche_evaluation_options`.
 *
 * Legacy: ai/eval_save.php (the write), ai/eval_list.php and ai/eval_pdf.php
 * (the reads). The legacy used MySQL-only statements (`DELETE o FROM … JOIN`,
 * `DELETE … LIMIT 1`); they are rewritten here as portable forms:
 *   - options are deleted by a subquery on their questions, then the questions
 *     by their evaluation, then the evaluation by its owner;
 *   - children are read in ONE batch per table, not one query per row.
 *
 * The repository does not begin a transaction. {@see \Plugins\SchoolAiPlanner\Application\Services\EvaluationService}
 * owns that boundary, because a save is several statements that must succeed or
 * fail together.
 */
final readonly class EvaluationRepository implements EvaluationStore
{
    private const COLUMNS = 'id, fiche_id, teacher_id, type, titre, classe, matiere, matiere_groupe, '
        . 'consigne, bareme_total, duree_minutes, date_prevue, status, origin, ai_model, '
        . 'prompt_version, created_at';

    public function __construct(private DatabasePort $db) {}

    public function find(string $teacherId, int $id): ?EvaluationRecord
    {
        try {
            $row = $this->db->queryOne(
                'SELECT ' . self::COLUMNS . ' FROM fiche_evaluations WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
            if ($row === null) {
                return null;
            }
            $questions = $this->questionsOf([$id]);
            return $this->hydrate($row, $questions[$id] ?? []);
        } catch (\PDOException $e) {
            throw new RepositoryException('Lecture de l\'évaluation impossible.', layer: 'repository.school_ai.evaluation', previous: $e);
        }
    }

    public function list(string $teacherId, EvaluationType $type, int $limit): array
    {
        try {
            $rows = $this->db->query(
                'SELECT ' . self::COLUMNS . ' FROM fiche_evaluations WHERE teacher_id = :tid AND type = :type '
                . 'ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                ['tid' => $teacherId, 'type' => $type->value],
            );
            $ids       = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $questions = $this->questionsOf($ids);
            return array_map(
                fn (array $r): EvaluationRecord => $this->hydrate($r, $questions[(int) $r['id']] ?? []),
                $rows,
            );
        } catch (\PDOException $e) {
            throw new RepositoryException('Lecture des évaluations impossible.', layer: 'repository.school_ai.evaluation', previous: $e);
        }
    }

    public function insert(EvaluationRecord $e): int
    {
        try {
            $this->db->execute(
                'INSERT INTO fiche_evaluations (fiche_id, teacher_id, type, titre, classe, matiere, '
                . 'matiere_groupe, consigne, bareme_total, duree_minutes, date_prevue, status, '
                . 'origin, ai_model, prompt_version) VALUES (:fiche_id, :teacher_id, :type, :titre, '
                . ':classe, :matiere, :matiere_groupe, :consigne, :bareme, :duree, :date_prevue, '
                . ':status, :origin, :ai_model, :prompt_version)',
                $this->headerValues($e) + ['teacher_id' => $e->teacherId],
            );
            $id = (int) $this->db->lastInsertId();
            $this->writeQuestions($id, $e->questions);
            return $id;
        } catch (\PDOException $ex) {
            throw new RepositoryException('Enregistrement de l\'évaluation impossible.', layer: 'repository.school_ai.evaluation', previous: $ex);
        }
    }

    public function replace(string $teacherId, int $id, EvaluationRecord $e): bool
    {
        try {
            $owned = $this->db->queryOne(
                'SELECT id FROM fiche_evaluations WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
            if ($owned === null) {
                return false;
            }

            $this->db->execute(
                'UPDATE fiche_evaluations SET fiche_id = :fiche_id, type = :type, titre = :titre, '
                . 'classe = :classe, matiere = :matiere, matiere_groupe = :matiere_groupe, '
                . 'consigne = :consigne, bareme_total = :bareme, duree_minutes = :duree, '
                . 'date_prevue = :date_prevue, status = :status, origin = :origin, '
                . 'ai_model = :ai_model, prompt_version = :prompt_version, '
                . 'updated_at = CURRENT_TIMESTAMP WHERE id = :id AND teacher_id = :tid',
                $this->headerValues($e) + ['id' => $id, 'tid' => $teacherId],
            );

            $this->deleteChildren($id);
            $this->writeQuestions($id, $e->questions);
            return true;
        } catch (\PDOException $ex) {
            throw new RepositoryException('Mise à jour de l\'évaluation impossible.', layer: 'repository.school_ai.evaluation', previous: $ex);
        }
    }

    public function delete(string $teacherId, int $id): bool
    {
        try {
            $owned = $this->db->queryOne(
                'SELECT id FROM fiche_evaluations WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
            if ($owned === null) {
                return false;
            }
            // Children first, explicitly: the FK cascade is a backstop, not the
            // mechanism, because a connection that does not enforce FKs would
            // otherwise leave orphan questions behind.
            $this->deleteChildren($id);
            $this->db->execute(
                'DELETE FROM fiche_evaluations WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
            return true;
        } catch (\PDOException $ex) {
            throw new RepositoryException('Suppression de l\'évaluation impossible.', layer: 'repository.school_ai.evaluation', previous: $ex);
        }
    }

    private function deleteChildren(int $evaluationId): void
    {
        $this->db->execute(
            'DELETE FROM fiche_evaluation_options WHERE question_id IN '
            . '(SELECT id FROM fiche_evaluation_questions WHERE evaluation_id = :eid)',
            ['eid' => $evaluationId],
        );
        $this->db->execute(
            'DELETE FROM fiche_evaluation_questions WHERE evaluation_id = :eid',
            ['eid' => $evaluationId],
        );
    }

    /** @param list<Question> $questions */
    private function writeQuestions(int $evaluationId, array $questions): void
    {
        foreach ($questions as $position => $q) {
            $this->db->execute(
                'INSERT INTO fiche_evaluation_questions (evaluation_id, position, question_text, '
                . 'answer_type, points, correction) VALUES (:eid, :pos, :text, :atype, :points, :correction)',
                [
                    'eid'        => $evaluationId,
                    'pos'        => $position + 1,
                    'text'       => $q->text,
                    'atype'      => $q->type->value,
                    'points'     => sprintf('%.2f', $q->pointsCenti / 100),
                    'correction' => $q->correction,
                ],
            );
            $questionId = (int) $this->db->lastInsertId();

            foreach ($q->options as $o => $opt) {
                $this->db->execute(
                    'INSERT INTO fiche_evaluation_options (question_id, position, option_text, is_correct) '
                    . 'VALUES (:qid, :pos, :text, :correct)',
                    [
                        'qid'     => $questionId,
                        'pos'     => $o + 1,
                        'text'    => $opt->text,
                        'correct' => $opt->correct ? 1 : 0,
                    ],
                );
            }
        }
    }

    /**
     * Questions and choices for a batch of evaluations, in two statements.
     *
     * @param list<int> $evaluationIds
     * @return array<int, list<Question>>
     */
    private function questionsOf(array $evaluationIds): array
    {
        if ($evaluationIds === []) {
            return [];
        }
        $placeholders = [];
        $params       = [];
        foreach (array_values($evaluationIds) as $i => $id) {
            $placeholders[] = ':e' . $i;
            $params['e' . $i] = (int) $id;
        }
        $in = implode(', ', $placeholders);

        $questionRows = $this->db->query(
            'SELECT id, evaluation_id, position, question_text, answer_type, points, correction '
            . "FROM fiche_evaluation_questions WHERE evaluation_id IN ({$in}) ORDER BY position ASC, id ASC",
            $params,
        );
        if ($questionRows === []) {
            return [];
        }

        $qIds = array_map(static fn (array $r): int => (int) $r['id'], $questionRows);
        $qPlaceholders = [];
        $qParams = [];
        foreach ($qIds as $i => $id) {
            $qPlaceholders[] = ':q' . $i;
            $qParams['q' . $i] = $id;
        }
        $optionRows = $this->db->query(
            'SELECT question_id, option_text, is_correct FROM fiche_evaluation_options '
            . 'WHERE question_id IN (' . implode(', ', $qPlaceholders) . ') ORDER BY position ASC, id ASC',
            $qParams,
        );

        $optionsByQuestion = [];
        foreach ($optionRows as $o) {
            $optionsByQuestion[(int) $o['question_id']][] = new Option(
                (string) $o['option_text'],
                (bool) (int) $o['is_correct'],
            );
        }

        $out = [];
        foreach ($questionRows as $r) {
            $qid  = (int) $r['id'];
            $type = AnswerType::fromCode((string) $r['answer_type']);
            $out[(int) $r['evaluation_id']][] = new Question(
                text:        (string) $r['question_text'],
                type:        $type,
                pointsCenti: (int) round((float) $r['points'] * 100),
                correction:  (string) ($r['correction'] ?? ''),
                options:     $type->isChoice() ? ($optionsByQuestion[$qid] ?? []) : [],
            );
        }
        return $out;
    }

    /** @return array<string, mixed> */
    private function headerValues(EvaluationRecord $e): array
    {
        return [
            'fiche_id'       => $e->ficheId,
            'type'           => $e->type->value,
            'titre'          => $e->titre,
            'classe'         => $e->classe,
            'matiere'        => $e->matiere,
            'matiere_groupe' => $e->matiereGroupe,
            'consigne'       => $e->consigne,
            'bareme'         => sprintf('%.2f', $e->baremeCenti / 100),
            'duree'          => $e->dureeMinutes,
            'date_prevue'    => $e->datePrevue,
            'status'         => $e->status->value,
            'origin'         => $e->provenance->origin,
            'ai_model'       => $e->provenance->model,
            'prompt_version' => $e->provenance->promptVersion?->value,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<Question> $questions
     */
    private function hydrate(array $row, array $questions): EvaluationRecord
    {
        return new EvaluationRecord(
            id:            (int) $row['id'],
            ficheId:       (int) $row['fiche_id'],
            teacherId:     (string) $row['teacher_id'],
            type:          EvaluationType::from((string) $row['type']),
            titre:         (string) $row['titre'],
            classe:        (string) $row['classe'],
            matiere:       (string) $row['matiere'],
            matiereGroupe: (string) $row['matiere_groupe'],
            consigne:      (string) ($row['consigne'] ?? ''),
            baremeCenti:   (int) round((float) $row['bareme_total'] * 100),
            dureeMinutes:  (int) $row['duree_minutes'],
            datePrevue:    $row['date_prevue'] === null ? null : (string) $row['date_prevue'],
            status:        EvaluationStatus::fromCode((string) $row['status']),
            provenance:    Provenance::claimed(
                (string) $row['origin'],
                $row['ai_model'] === null ? null : (string) $row['ai_model'],
                $row['prompt_version'] === null ? null : (string) $row['prompt_version'],
            ),
            questions:     $questions,
            createdAt:     $row['created_at'] === null ? null : (string) $row['created_at'],
        );
    }
}

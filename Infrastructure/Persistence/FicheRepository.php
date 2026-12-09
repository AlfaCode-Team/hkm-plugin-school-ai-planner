<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Records\FicheRecord;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * `fiches_saved` — the préparations.
 *
 * Every statement is scoped to the owner. The repository does not begin or end
 * a transaction: a single write needs none. SQL is portable across MySQL and
 * SQLite: no LIMIT on a DELETE, no multi-table DELETE or UPDATE.
 */
final readonly class FicheRepository implements FicheStore
{
    private const COLUMNS = 'id, teacher_id, book_id, page_from, page_to, niveau, fiche_type, '
        . 'classe, matiere, matiere_id, matiere_groupe, domaine, sous_domaine, titre, '
        . 'fiche_json, origin, ai_model, prompt_version, created_at';

    public function __construct(private DatabasePort $db) {}

    public function find(string $teacherId, int $id): ?FicheRecord
    {
        try {
            $row = $this->db->queryOne(
                'SELECT ' . self::COLUMNS . ' FROM fiches_saved WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
        } catch (\PDOException $e) {
            throw new RepositoryException('Lecture de la fiche impossible.', layer: 'repository.school_ai.fiche', previous: $e);
        }
        return $row === null ? null : $this->hydrate($row);
    }

    public function list(string $teacherId, int $limit): array
    {
        try {
            $rows = $this->db->query(
                'SELECT ' . self::COLUMNS . ' FROM fiches_saved WHERE teacher_id = :tid '
                . 'ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                ['tid' => $teacherId],
            );
        } catch (\PDOException $e) {
            throw new RepositoryException('Lecture des fiches impossible.', layer: 'repository.school_ai.fiche', previous: $e);
        }
        return array_map(fn (array $r): FicheRecord => $this->hydrate($r), $rows);
    }

    public function insert(FicheRecord $fiche): int
    {
        try {
            $this->db->execute(
                'INSERT INTO fiches_saved '
                . '(teacher_id, book_id, page_from, page_to, niveau, fiche_type, classe, matiere, '
                . 'matiere_id, matiere_groupe, domaine, sous_domaine, titre, fiche_json, '
                . 'origin, ai_model, prompt_version) VALUES '
                . '(:teacher_id, :book_id, :page_from, :page_to, :niveau, :fiche_type, :classe, :matiere, '
                . ':matiere_id, :matiere_groupe, :domaine, :sous_domaine, :titre, :fiche_json, '
                . ':origin, :ai_model, :prompt_version)',
                ['teacher_id' => $fiche->teacherId] + $this->values($fiche),
            );
            return (int) $this->db->lastInsertId();
        } catch (\PDOException $e) {
            throw new RepositoryException('Enregistrement de la fiche impossible.', layer: 'repository.school_ai.fiche', previous: $e);
        }
    }

    public function update(string $teacherId, int $id, FicheRecord $fiche): bool
    {
        try {
            $owned = $this->db->queryOne(
                'SELECT id FROM fiches_saved WHERE id = :id AND teacher_id = :tid',
                ['id' => $id, 'tid' => $teacherId],
            );
            if ($owned === null) {
                return false;
            }
            // The affected-row count is not read: MySQL reports zero for an
            // unchanged row, and an identical re-save must not look missing.
            $this->db->execute(
                'UPDATE fiches_saved SET book_id = :book_id, page_from = :page_from, page_to = :page_to, '
                . 'niveau = :niveau, fiche_type = :fiche_type, classe = :classe, matiere = :matiere, '
                . 'matiere_id = :matiere_id, matiere_groupe = :matiere_groupe, domaine = :domaine, '
                . 'sous_domaine = :sous_domaine, titre = :titre, fiche_json = :fiche_json, '
                . 'origin = :origin, ai_model = :ai_model, prompt_version = :prompt_version, '
                . 'updated_at = CURRENT_TIMESTAMP WHERE id = :id AND teacher_id = :tid',
                $this->values($fiche) + ['id' => $id, 'tid' => $teacherId],
            );
            return true;
        } catch (\PDOException $e) {
            throw new RepositoryException('Mise à jour de la fiche impossible.', layer: 'repository.school_ai.fiche', previous: $e);
        }
    }

    /**
     * The columns both INSERT and UPDATE write, keyed by the placeholders they
     * use. The owner is bound by the caller, so each statement binds exactly the
     * placeholders it contains: PDO rejects an unused named parameter.
     *
     * @return array<string, mixed>
     */
    private function values(FicheRecord $f): array
    {
        return [
            'book_id'        => $f->bookId,
            'page_from'      => $f->pageFrom,
            'page_to'        => $f->pageTo,
            'niveau'         => $f->niveau,
            'fiche_type'     => $f->ficheType,
            'classe'         => $f->classe,
            'matiere'        => $f->matiere,
            'matiere_id'     => $f->matiereId,
            'matiere_groupe' => $f->matiereGroupe,
            'domaine'        => $f->domaine,
            'sous_domaine'   => $f->sousDomaine,
            'titre'          => $f->titre,
            'fiche_json'     => (string) json_encode($f->content, JSON_UNESCAPED_UNICODE),
            'origin'         => $f->provenance->origin,
            'ai_model'       => $f->provenance->model,
            'prompt_version' => $f->provenance->promptVersion?->value,
        ];
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): FicheRecord
    {
        $content = json_decode((string) $row['fiche_json'], true);
        $content = is_array($content) ? array_map(static fn (mixed $v): string => (string) $v, $content) : [];

        return new FicheRecord(
            id:            (int) $row['id'],
            teacherId:     (string) $row['teacher_id'],
            bookId:        $row['book_id'] === null ? null : (int) $row['book_id'],
            pageFrom:      $row['page_from'] === null ? null : (int) $row['page_from'],
            pageTo:        $row['page_to'] === null ? null : (int) $row['page_to'],
            niveau:        (string) $row['niveau'],
            ficheType:     (string) $row['fiche_type'],
            classe:        (string) $row['classe'],
            matiere:       (string) $row['matiere'],
            matiereId:     $row['matiere_id'] === null ? null : (int) $row['matiere_id'],
            matiereGroupe: $row['matiere_groupe'] === null ? null : (string) $row['matiere_groupe'],
            domaine:       $row['domaine'] === null ? null : (string) $row['domaine'],
            sousDomaine:   $row['sous_domaine'] === null ? null : (string) $row['sous_domaine'],
            titre:         (string) $row['titre'],
            content:       $content,
            provenance:    Provenance::claimed(
                (string) $row['origin'],
                $row['ai_model'] === null ? null : (string) $row['ai_model'],
                $row['prompt_version'] === null ? null : (string) $row['prompt_version'],
            ),
            createdAt:     $row['created_at'] === null ? null : (string) $row['created_at'],
        );
    }
}

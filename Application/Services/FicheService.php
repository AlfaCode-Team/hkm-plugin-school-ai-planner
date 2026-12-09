<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Services;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\LoggerPort;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Application\Records\FicheInput;
use Plugins\SchoolAiPlanner\Application\Records\FicheRecord;
use Plugins\SchoolAiPlanner\Application\Support\SubjectResolver;
use Plugins\SchoolAiPlanner\Domain\Fiche\FicheContent;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * Préparations: save, update, read, and the subject list a teacher picks from.
 *
 * Legacy source: ai/save_fiche.php, ai/get_fiche.php, ai/get_historique.php,
 * ai/get_matieres.php. The ORDER OF CHECKS is the legacy's and it matters: the
 * teacher is identified, then the title is checked, then the class is
 * authorised, then the subject is resolved THROUGH that class, then the model is
 * clamped. A request cannot attach a sheet to someone else's class or subject
 * by naming an id.
 */
final readonly class FicheService
{
    public const LIST_LIMIT = 300;

    public function __construct(
        private FicheStore $fiches,
        private TeachingCatalogue $catalogue,
        private SubjectResolver $subjects,
        private LoggerPort $logger,
    ) {}

    public function save(Author $author, FicheInput $in): FicheRecord
    {
        $level = $this->levelOf($author);

        $titre = trim($in->titre);
        if ($titre === '') {
            throw PlannerRefused::invalid('Le titre de la leçon est obligatoire.');
        }

        $this->assertClass($author, $in->classe);

        // The model is clamped BEFORE the subject is resolved, against the typed
        // subject, exactly as the legacy ordered it.
        $ficheType = $this->typeFor($in->ficheType, $in->classe, $in->matiere, $level);
        $subject   = $this->subjects->resolve($author, $in->matiereId, $in->classe, $in->matiere);
        $incoming  = FicheContent::fromIncoming($in->content);

        $claim = $in->provenance;

        if ($in->id !== null) {
            $existing = $this->fiches->find($author->teacherId, $in->id)
                ?? throw PlannerRefused::notFound('Fiche introuvable.');

            // Preserve whatever this model has no box for, so saving from one
            // model never erases another model's text. Provenance is kept once it
            // is AI-origin: a reviewed draft is still the draft that produced it.
            $record = $this->build(
                id:         $in->id,
                author:     $author,
                in:         $in,
                ficheType:  $ficheType,
                subject:    $subject,
                titre:      $titre,
                content:    FicheContent::merge($existing->content, $incoming),
                provenance: $existing->provenance->origin === 'ai' ? $existing->provenance : $claim,
            );

            if (!$this->fiches->update($author->teacherId, $in->id, $record)) {
                throw PlannerRefused::notFound('Fiche introuvable.');
            }
            return $record;
        }

        $record = $this->build(
            id:         null,
            author:     $author,
            in:         $in,
            ficheType:  $ficheType,
            subject:    $subject,
            titre:      $titre,
            content:    $incoming,
            provenance: $claim,
        );

        $id = $this->fiches->insert($record);

        return $this->build(
            id:         $id,
            author:     $author,
            in:         $in,
            ficheType:  $ficheType,
            subject:    $subject,
            titre:      $titre,
            content:    $record->content,
            provenance: $record->provenance,
        );
    }

    public function fiche(Author $author, int $id): FicheRecord
    {
        return $this->fiches->find($author->teacherId, $id)
            ?? throw PlannerRefused::notFound('Fiche introuvable.');
    }

    /** @return list<FicheRecord> */
    public function fichesOf(Author $author): array
    {
        return $this->fiches->list($author->teacherId, self::LIST_LIMIT);
    }

    /**
     * The subjects a teacher may pick for a class: their own first, then the
     * whole class, clearly marked so the screen can say where the list came from.
     *
     * @return array{scope: string, subjects: list<array<string, mixed>>, message: string}
     */
    public function subjectsFor(Author $author, string $classLabel): array
    {
        $classe = trim($classLabel);
        if ($classe === '') {
            throw PlannerRefused::invalid('Classe manquante.');
        }
        $this->assertClass($author, $classe);

        $scope = 'teacher';
        $rows  = $this->catalogue->subjectsOfClass($classe, $author->teacherId);
        if ($rows === []) {
            $scope = 'class';
            $rows  = $this->catalogue->subjectsOfClass($classe, null);
        }

        $groups = [];
        foreach ($rows as $row) {
            if ($row->groupId <= 0) {
                continue;
            }
            $name = trim($row->name);
            if ($name === '') {
                continue;
            }
            if (!isset($groups[$row->groupId])) {
                $groups[$row->groupId] = [
                    'group_id' => $row->groupId,
                    'title'    => SubjectLabel::groupFor($row->groupName, $row->groupSubtitle),
                    'subjects' => [],
                ];
            }
            $groups[$row->groupId]['subjects'][] = ['id' => $row->id, 'name' => $name];
        }

        $message = '';
        if ($groups === []) {
            $message = "Aucune matière n'est enregistrée pour cette classe.";
        } elseif ($scope === 'class') {
            $message = "Aucune matière ne vous est attribuée dans cette classe — la liste complète de la classe est proposée.";
        }

        return ['scope' => $scope, 'subjects' => array_values($groups), 'message' => $message];
    }

    /** The teacher's recorded level, '' when none. Refuses a non-teacher. */
    public function levelOf(Author $author): string
    {
        $level = $this->catalogue->teacherLevel($author->teacherId);
        if ($level === null) {
            throw PlannerRefused::forbidden('Enseignant introuvable dans la base de données.');
        }
        if ($level !== '' && ModelCatalogue::teacherLevels($level) === []) {
            // The fallback to every model is deliberate (see ModelCatalogue); it
            // is logged so an unparsed level is visible, not silent.
            $this->logger->warning('school_ai.teacher_level_unrecognised', ['teacher_level' => $level]);
        }
        return $level;
    }

    /** Legacy: a class the teacher is not recorded as teaching is refused. Blank is allowed. */
    public function assertClass(Author $author, string $classe): void
    {
        if ($classe !== '' && !$this->catalogue->mayTeachClass($author->teacherId, $classe)) {
            throw PlannerRefused::forbidden("Vous n'avez pas accès à cette classe.");
        }
    }

    public function typeFor(string $requested, string $classe, string $typedSubject, string $level): string
    {
        if (ModelCatalogue::isAllowed($requested, $level)) {
            return trim($requested);
        }
        return ModelCatalogue::defaultFor($classe, $typedSubject, $level);
    }

    /**
     * @param array{id: ?int, matiere: string, groupe: ?string} $subject
     * @param array<string, string> $content
     */
    private function build(
        ?int $id,
        Author $author,
        FicheInput $in,
        string $ficheType,
        array $subject,
        string $titre,
        array $content,
        Provenance $provenance,
    ): FicheRecord {
        return new FicheRecord(
            id:             $id,
            teacherId:      $author->teacherId,
            bookId:         $in->bookId,
            pageFrom:       $in->pageFrom,
            pageTo:         $in->pageTo,
            niveau:         trim($in->niveau),
            ficheType:      $ficheType,
            classe:         trim($in->classe),
            matiere:        $subject['matiere'],
            matiereId:      $subject['id'],
            matiereGroupe:  $subject['groupe'],
            domaine:        $in->domaine !== '' ? $in->domaine : null,
            sousDomaine:    $in->sousDomaine !== '' ? $in->sousDomaine : null,
            titre:          $titre,
            content:        $content,
            provenance:     $provenance,
        );
    }
}

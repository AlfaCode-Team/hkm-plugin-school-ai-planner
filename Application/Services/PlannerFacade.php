<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Services;

use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\DTO\DraftEvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\DraftFicheCommand;
use Plugins\SchoolAiPlanner\API\DTO\EvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\FicheCommand;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Records\DraftEvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\DraftFicheInput;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\FicheInput;
use Plugins\SchoolAiPlanner\Application\Support\EvaluationPresenter;
use Plugins\SchoolAiPlanner\Application\Support\FichePresenter;
use Plugins\SchoolAiPlanner\Application\Support\SubjectResolver;
use Plugins\SchoolAiPlanner\Domain\Evaluation\QuestionListParser;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * The published contract, implemented over the services.
 *
 * It translates the API commands into application inputs, claims provenance,
 * converts every domain refusal (\DomainException) into a PlannerRefused (422),
 * and presents the results. It holds no rule of its own: a rule that lives here
 * would be a second copy of one that belongs in a service.
 */
final readonly class PlannerFacade implements SchoolAiPlannerContract
{
    public function __construct(
        private Author $author,
        private FicheService $fiches,
        private DraftService $drafts,
        private EvaluationService $evaluations,
        private SubjectResolver $subjects,
    ) {}

    public function saveFiche(FicheCommand $c): array
    {
        return $this->guard(function () use ($c): array {
            $fiche = $this->fiches->save($this->author, new FicheInput(
                id:          $c->id,
                bookId:      $c->bookId,
                pageFrom:    $c->pageFrom,
                pageTo:      $c->pageTo,
                niveau:      $c->niveau,
                classe:      $c->classe,
                titre:       $c->titre,
                domaine:     $c->domaine,
                sousDomaine: $c->sousDomaine,
                matiereId:   $c->matiereId,
                matiere:     $c->matiere,
                ficheType:   $c->ficheType,
                content:     $c->content,
                provenance:  Provenance::claimed($c->origin, $c->aiModel, $c->promptVersion),
            ));
            return FichePresenter::full($fiche);
        });
    }

    public function draftFiche(DraftFicheCommand $c): array
    {
        return $this->guard(function () use ($c): array {
            $draft = $this->drafts->draftFiche($this->author, new DraftFicheInput(
                bookId:      $c->bookId,
                pageFrom:    $c->pageFrom,
                pageTo:      $c->pageTo,
                niveau:      $c->niveau,
                classe:      $c->classe,
                titre:       $c->titre,
                domaine:     $c->domaine,
                sousDomaine: $c->sousDomaine,
                matiereId:   $c->matiereId,
                matiere:     $c->matiere,
                ficheType:   $c->ficheType,
            ));
            return [
                'fiche_type'     => $draft->ficheType,
                'matiere'        => $draft->matiere,
                'matiere_id'     => $draft->matiereId,
                'matiere_groupe' => (string) $draft->matiereGroupe,
                'matiere_label'  => SubjectLabel::label($draft->matiere, $draft->matiereGroupe),
                'content'        => $draft->body,
                'origin'         => $draft->provenance->origin,
                'ai_model'       => $draft->provenance->model,
                'prompt_version' => $draft->provenance->promptVersion?->value,
            ];
        });
    }

    public function fichesOf(): array
    {
        return $this->guard(fn (): array => array_map(
            FichePresenter::summary(...),
            $this->fiches->fichesOf($this->author),
        ));
    }

    public function fiche(int $id): array
    {
        return $this->guard(fn (): array => FichePresenter::full($this->fiches->fiche($this->author, $id)));
    }

    public function subjectsFor(string $classLabel): array
    {
        return $this->guard(fn (): array => $this->fiches->subjectsFor($this->author, $classLabel));
    }

    public function draftEvaluation(DraftEvaluationCommand $c): array
    {
        return $this->guard(fn (): array => EvaluationPresenter::render(
            $this->drafts->draftEvaluation($this->author, new DraftEvaluationInput(
                ficheId:       $c->ficheId,
                type:          $c->type,
                questionCount: $c->questionCount,
                baremeTotal:   $c->baremeTotal,
                dureeMinutes:  $c->dureeMinutes,
                instructions:  $c->instructions,
            )),
            EvaluationPresenter::COPY_TEACHER,
        ));
    }

    public function saveEvaluation(EvaluationCommand $c): array
    {
        return $this->guard(function () use ($c): array {
            $saved = $this->evaluations->save($this->author, new EvaluationInput(
                id:           $c->id,
                ficheId:      $c->ficheId,
                type:         $c->type,
                titre:        $c->titre,
                consigne:     $c->consigne,
                baremeTotal:  $c->baremeTotal,
                dureeMinutes: $c->dureeMinutes,
                datePrevue:   $c->datePrevue,
                status:       $c->status,
                questions:    QuestionListParser::parse($c->questions),
                provenance:   Provenance::claimed($c->origin, $c->aiModel, $c->promptVersion),
            ));
            return EvaluationPresenter::render($saved, EvaluationPresenter::COPY_TEACHER);
        });
    }

    public function evaluationsOf(string $type): array
    {
        return $this->guard(fn (): array => array_map(
            static fn ($e): array => EvaluationPresenter::render($e, EvaluationPresenter::COPY_TEACHER),
            $this->evaluations->evaluationsOf($this->author, $type),
        ));
    }

    public function evaluation(int $id, string $copie = 'corrige'): array
    {
        return $this->guard(fn (): array => EvaluationPresenter::render(
            $this->evaluations->evaluation($this->author, $id),
            $copie === EvaluationPresenter::COPY_STUDENT
                ? EvaluationPresenter::COPY_STUDENT
                : EvaluationPresenter::COPY_TEACHER,
        ));
    }

    public function deleteEvaluation(int $id): void
    {
        $this->guard(function () use ($id): null {
            $this->evaluations->delete($this->author, $id);
            return null;
        });
    }

    /**
     * Every refusal reaches the caller as a PlannerRefused. A bare \DomainException
     * from a value object would otherwise become an opaque 500.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (\DomainException $e) {
            throw PlannerRefused::invalid($e->getMessage());
        }
    }
}

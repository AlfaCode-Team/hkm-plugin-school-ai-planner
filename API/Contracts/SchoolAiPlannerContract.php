<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\Contracts;

use Plugins\SchoolAiPlanner\API\DTO\DraftEvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\DraftFicheCommand;
use Plugins\SchoolAiPlanner\API\DTO\EvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\FicheCommand;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;

/**
 * Published contract for `school.ai_planner`: the préparations and évaluations
 * of the SIGNED-IN teacher.
 *
 * The teacher is the kernel Identity, bound when the contract is resolved. Every
 * method acts on that teacher's own rows and refuses everything else, so no
 * caller can name another teacher's id.
 *
 * Every method returns plain arrays in the shape the HTTP API serves; none
 * returns a repository row or a vendor object. Every refusal is a
 * PlannerRefused, which carries its HTTP status.
 *
 * A draft is NEVER saved by a draft method. The model's output is returned for
 * review; saving is a separate call that the teacher makes.
 *
 * @see docs/PORT.md for what is ported, what is not, and why.
 */
interface SchoolAiPlannerContract
{
    /**
     * Create (no id) or update (id) a préparation.
     *
     * @return array<string, mixed>
     * @throws PlannerRefused 403 class not taught, 404 unknown fiche, 422 invalid
     */
    public function saveFiche(FicheCommand $command): array;

    /**
     * A model draft of a préparation from a book's pages. Not saved.
     *
     * @return array<string, mixed>
     * @throws PlannerRefused 404 book not readable, 422 invalid, 502 model unusable
     * @throws \AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException model unreachable
     */
    public function draftFiche(DraftFicheCommand $command): array;

    /** @return list<array<string, mixed>> the teacher's préparations, newest first */
    public function fichesOf(): array;

    /** @return array<string, mixed> */
    public function fiche(int $id): array;

    /**
     * The subjects a teacher may pick for a class: their own, else the class's.
     *
     * @return array{scope: string, subjects: list<array<string, mixed>>, message: string}
     */
    public function subjectsFor(string $classLabel): array;

    /**
     * A model draft of an évaluation, built from the saved fiche. Not saved.
     *
     * @return array<string, mixed>
     */
    public function draftEvaluation(DraftEvaluationCommand $command): array;

    /**
     * Create (no id) or update (id) an évaluation with its questions.
     *
     * @return array<string, mixed> the teacher's copy, with its correction
     */
    public function saveEvaluation(EvaluationCommand $command): array;

    /** @return list<array<string, mixed>> */
    public function evaluationsOf(string $type): array;

    /**
     * One évaluation. `copie=eleve` returns the STUDENT copy: no correction and
     * no answer key. Anything else returns the teacher's copy.
     *
     * @return array<string, mixed>
     */
    public function evaluation(int $id, string $copie = 'corrige'): array;

    /** @throws PlannerRefused 404 unknown evaluation */
    public function deleteEvaluation(int $id): void;
}

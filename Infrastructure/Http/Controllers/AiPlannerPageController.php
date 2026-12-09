<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\Pageflow\Http\PageflowResponder;
use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Infrastructure\Http\Pages\AiPlannerScreens;

/**
 * Pageflow pages for the teacher. FIRST PAINT ONLY: every page here is a read.
 *
 * The teacher is the signed-in user, held by the contract. No action takes a
 * teacher id from the URL or the query string, and every read is answered from
 * the contract, which scopes each one to the owner in SQL. A sheet or an
 * évaluation that belongs to someone else answers "introuvable", and the page
 * says so: it does not render blank, and it does not confirm that the id exists.
 *
 * Nothing here calls the model. Drafting is not on these pages.
 */
final class AiPlannerPageController
{
    public function __construct(
        private readonly PageflowResponder $pageflow,
        private readonly SchoolAiPlannerContract $planner,
    ) {}

    /** GET /school-ai/fiches — "Planner/Fiches" on the teacher surface. */
    public function fiches(Request $request): Response
    {
        return $this->pageflow->render($request, 'Planner/Fiches', 'teacher', AiPlannerScreens::fiches($this->planner->fichesOf()));
    }

    /** GET /school-ai/fiches/{id} — "Planner/Fiche" on the teacher surface. */
    public function fiche(Request $request, string $id): Response
    {
        [$fiche, $refusal] = $this->attempt(fn (): array => $this->planner->fiche((int) $id));

        return $this->pageflow->render($request, 'Planner/Fiche', 'teacher', AiPlannerScreens::fiche($fiche, $refusal));
    }

    /** GET /school-ai/evaluations?type= — "Planner/Evaluations" on the teacher surface. */
    public function evaluations(Request $request): Response
    {
        $type = trim((string) $request->query('type', 'interro'));
        [$rows, $refusal] = $this->attempt(fn (): array => $this->planner->evaluationsOf($type));

        return $this->pageflow->render($request, 'Planner/Evaluations', 'teacher', AiPlannerScreens::evaluations($type, $rows ?? [], $refusal));
    }

    /** GET /school-ai/evaluations/{id}?copie=eleve|corrige — "Planner/Evaluation". */
    public function evaluation(Request $request, string $id): Response
    {
        $copie = (string) $request->query('copie', 'corrige');
        [$evaluation, $refusal] = $this->attempt(fn (): array => $this->planner->evaluation((int) $id, $copie));

        return $this->pageflow->render($request, 'Planner/Evaluation', 'teacher', AiPlannerScreens::evaluation($evaluation, $copie, $refusal));
    }

    /**
     * A refusal the teacher can read becomes the page's refusal state. Anything
     * else is a fault, and it is left to the kernel's ErrorStage.
     *
     * @param callable(): array<string, mixed> $read
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    private function attempt(callable $read): array
    {
        try {
            return [$read(), null];
        } catch (PlannerRefused $e) {
            return [null, $e->getMessage()];
        }
    }
}

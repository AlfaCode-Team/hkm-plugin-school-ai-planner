<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\DTO\DraftEvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\EvaluationCommand;

/** Évaluations. Three lines per action: read → service → response. */
final class EvaluationController
{
    public function __construct(private SchoolAiPlannerContract $planner) {}

    public function index(Request $request): Response
    {
        return Response::json(['success' => true, 'evaluations' => $this->planner->evaluationsOf((string) $request->query('type', ''))]);
    }

    public function store(Request $request): Response
    {
        return Response::json(['success' => true, 'evaluation' => $this->planner->saveEvaluation(EvaluationCommand::fromArray($request->all()))], 201);
    }

    public function update(Request $request, string $id): Response
    {
        return Response::json(['success' => true, 'evaluation' => $this->planner->saveEvaluation(EvaluationCommand::fromArray(['id' => $id] + $request->all()))]);
    }

    public function show(Request $request, string $id): Response
    {
        return Response::json(['success' => true, 'evaluation' => $this->planner->evaluation((int) $id, (string) $request->query('copie', 'corrige'))]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->planner->deleteEvaluation((int) $id);
        return Response::empty(204);
    }

    public function draft(Request $request): Response
    {
        return Response::json(['success' => true, 'evaluation' => $this->planner->draftEvaluation(DraftEvaluationCommand::fromArray($request->all()))]);
    }
}

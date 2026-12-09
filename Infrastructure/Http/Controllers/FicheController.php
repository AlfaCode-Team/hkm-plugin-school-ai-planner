<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\DTO\DraftFicheCommand;
use Plugins\SchoolAiPlanner\API\DTO\FicheCommand;

/** Préparations. Three lines per action: read → service → response. */
final class FicheController
{
    public function __construct(private SchoolAiPlannerContract $planner) {}

    public function index(Request $request): Response
    {
        return Response::json(['success' => true, 'fiches' => $this->planner->fichesOf()]);
    }

    public function store(Request $request): Response
    {
        return Response::json(['success' => true, 'fiche' => $this->planner->saveFiche(FicheCommand::fromArray($request->all()))], 201);
    }

    public function update(Request $request, string $id): Response
    {
        return Response::json(['success' => true, 'fiche' => $this->planner->saveFiche(FicheCommand::fromArray(['id' => $id] + $request->all()))]);
    }

    public function show(Request $request, string $id): Response
    {
        return Response::json(['success' => true, 'fiche' => $this->planner->fiche((int) $id)]);
    }

    public function draft(Request $request): Response
    {
        return Response::json(['success' => true] + $this->planner->draftFiche(DraftFicheCommand::fromArray($request->all())));
    }

    public function subjects(Request $request): Response
    {
        return Response::json(['success' => true] + $this->planner->subjectsFor((string) $request->query('class_level', '')));
    }
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

use AlfacodeTeam\Ground\Fakes\FakeLogger;
use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use Plugins\SchoolAiPlanner\Application\Services\DraftService;
use Plugins\SchoolAiPlanner\Application\Services\EvaluationService;
use Plugins\SchoolAiPlanner\Application\Services\FicheService;
use Plugins\SchoolAiPlanner\Application\Services\PlannerFacade;
use Plugins\SchoolAiPlanner\Application\Support\SubjectResolver;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\EvaluationRepository;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\FicheRepository;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\RequestConnection;

/**
 * Builds the real services over a REAL migrated SQLite database, with the three
 * external seams replaced by fakes. Nothing here reaches the network.
 */
final class PlannerHarness
{
    public MigratedSqlite $db;
    public FakeTeachingCatalogue $catalogue;
    public FakeBookPages $books;
    public FakeModelGateway $model;
    public FakeLogger $logger;
    public TransactionManager $tx;
    public FicheRepository $fichesRepo;
    public EvaluationRepository $evaluationsRepo;
    public FicheService $fiches;
    public DraftService $drafts;
    public EvaluationService $evaluations;
    public SubjectResolver $subjects;

    public function __construct(public readonly string $teacherId = 'T-100', string $teacherLevel = 'Secondary')
    {
        $this->db = MigratedSqlite::migrated(
            PlannerHarness::root() . '/database/tenant-template',
            'school-ai-test',
        );
        $this->catalogue = (new FakeTeachingCatalogue())->teacher($teacherId, $teacherLevel, ['7ème année EB', '5ème Scientifique']);
        $this->books = new FakeBookPages();
        $this->model = new FakeModelGateway();
        $this->logger = new FakeLogger();
        $this->tx = new TransactionManager($this->db);
        $this->fichesRepo = new FicheRepository($this->db);
        $this->evaluationsRepo = new EvaluationRepository($this->db);
        $this->subjects = new SubjectResolver($this->catalogue);
        $this->fiches = new FicheService($this->fichesRepo, $this->catalogue, $this->subjects, $this->logger);
        $this->drafts = new DraftService($this->fiches, $this->fichesRepo, $this->books, $this->subjects, $this->model);
        $this->evaluations = new EvaluationService($this->evaluationsRepo, $this->fichesRepo, $this->tx);
    }

    public function author(): Author
    {
        return Author::of($this->teacherId);
    }

    public function facade(): PlannerFacade
    {
        return new PlannerFacade($this->author(), $this->fiches, $this->drafts, $this->evaluations, $this->subjects);
    }

    public function discard(): void
    {
        $this->db->discard();
    }

    public static function root(): string
    {
        return PhpSource::root();
    }
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Contracts\ModuleContract;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Events\EventBus;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Cli\CliPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Http\HttpPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Worker\WorkerPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\LoggerPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Contracts\BookPages;
use Plugins\SchoolAiPlanner\Application\Contracts\EvaluationStore;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Contracts\ModelGateway;
use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Application\Services\DraftService;
use Plugins\SchoolAiPlanner\Application\Services\EvaluationService;
use Plugins\SchoolAiPlanner\Application\Services\FicheService;
use Plugins\SchoolAiPlanner\Application\Services\PlannerFacade;
use Plugins\SchoolAiPlanner\Application\Support\SubjectResolver;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Infrastructure\Defaults\SilentLogger;
use Plugins\SchoolAiPlanner\Infrastructure\Defaults\UnwiredBookPages;
use Plugins\SchoolAiPlanner\Infrastructure\Defaults\UnwiredTeachingCatalogue;
use Plugins\SchoolAiPlanner\Infrastructure\Gateway\OpenAiChatGateway;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\EvaluationRepository;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\FicheRepository;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\RequestConnection;

/**
 * SchoolAiPlanner — wires the `school.ai_planner` domain.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * REQUIRES NARROWED TO TWO
 * ════════════════════════════════════════════════════════════════════════════
 * The scaffold declared `database.management`, `http.client`, `storage.local`
 * and `school.curriculum`. Two are dropped, and the reason is measured:
 *   - `school.curriculum` publishes national books and teacher plans. It
 *     publishes no subject catalogue, no teacher-to-class access and no book
 *     page text, so the dependency bought nothing this port asks for.
 *   - `storage.local` is not asked anything: the PDF is rendered, not stored.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE CONNECTION AND THE TRANSACTION MANAGER ARE SHARED, NOT ASSUMED
 * ════════════════════════════════════════════════════════════════════════════
 * The Database plugin binds DatabasePort transiently. A repository and the
 * TransactionManager must share ONE handle or a rollback undoes nothing. The
 * kernel's own TransactionManager binding reaches past this container, so it is
 * rebound here onto the shared connection. ContractWiringTest measures this.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE PORTS THE PROJECT MUST SUPPLY — and what happens until it does
 * ════════════════════════════════════════════════════════════════════════════
 *   TeachingCatalogue  — fails closed (every call refuses). Required.
 *   BookPages          — fails closed (every call refuses). Required to draft a fiche.
 *   ModelGateway       — built from SCHOOL_AI_API_KEY / SCHOOL_AI_MODEL unless the
 *                        project binds its own (tests bind a fake).
 *   LoggerPort         — a silent logger unless the project binds one.
 * Each is bound only when the project has not bound it: `has()` guards keep a
 * project's adapter, where an unconditional bind() would silently replace it.
 *
 * AUTHOR. The teacher is the kernel Identity, turned into an Author LAZILY when
 * the contract is resolved. A guest is refused there, not at registration, so a
 * public page that never touches this module is unaffected.
 */
final class Provider implements ModuleContract
{
    public const DEFAULT_MODEL = 'gpt-4o-mini';

    public function solves(): string
    {
        return 'school.ai_planner';
    }

    /** @return list<string> module DOMAINS — mirrors module.json "requires" */
    public function requires(): array
    {
        return [
            'database.management',
            'http.client',
        ];
    }

    /** @return list<string> */
    public function exposes(): array
    {
        return [SchoolAiPlannerContract::class];
    }

    public function register(ModuleContainer $container): void
    {
        $container->singleton(
            RequestConnection::class,
            static fn ($c): RequestConnection => new RequestConnection($c->make(DatabasePort::class)),
        );

        $container->singleton(
            TransactionManager::class,
            static fn ($c): TransactionManager => new TransactionManager($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            FicheStore::class,
            static fn ($c): FicheStore => new FicheRepository($c->make(RequestConnection::class)->db),
        );
        $container->bindInternal(
            EvaluationStore::class,
            static fn ($c): EvaluationStore => new EvaluationRepository($c->make(RequestConnection::class)->db),
        );

        if (!$container->has(TeachingCatalogue::class)) {
            $container->bindInternal(
                TeachingCatalogue::class,
                static fn (): TeachingCatalogue => new UnwiredTeachingCatalogue(),
            );
        }
        if (!$container->has(BookPages::class)) {
            $container->bindInternal(
                BookPages::class,
                static fn (): BookPages => new UnwiredBookPages(),
            );
        }
        if (!$container->has(ModelGateway::class)) {
            $container->bindInternal(
                ModelGateway::class,
                static fn ($c): ModelGateway => new OpenAiChatGateway(
                    http:    $c->make(HttpClientPort::class),
                    apiKey:  (string) env('SCHOOL_AI_API_KEY', ''),
                    model:   (string) env('SCHOOL_AI_MODEL', self::DEFAULT_MODEL),
                    baseUrl: (string) env('SCHOOL_AI_BASE_URL', OpenAiChatGateway::DEFAULT_BASE_URL),
                    logger:  $c->has(LoggerPort::class) ? $c->make(LoggerPort::class) : null,
                ),
            );
        }

        $container->bindInternal(
            SubjectResolver::class,
            static fn ($c): SubjectResolver => new SubjectResolver($c->make(TeachingCatalogue::class)),
        );
        $container->bindInternal(
            FicheService::class,
            fn ($c): FicheService => new FicheService(
                fiches:   $c->make(FicheStore::class),
                catalogue: $c->make(TeachingCatalogue::class),
                subjects: $c->make(SubjectResolver::class),
                logger:   $this->loggerFrom($c),
            ),
        );
        $container->bindInternal(
            DraftService::class,
            static fn ($c): DraftService => new DraftService(
                fiches:   $c->make(FicheService::class),
                store:    $c->make(FicheStore::class),
                books:    $c->make(BookPages::class),
                subjects: $c->make(SubjectResolver::class),
                model:    $c->make(ModelGateway::class),
            ),
        );
        $container->bindInternal(
            EvaluationService::class,
            static fn ($c): EvaluationService => new EvaluationService(
                evaluations: $c->make(EvaluationStore::class),
                fiches:      $c->make(FicheStore::class),
                tx:          $c->make(TransactionManager::class),
            ),
        );

        $container->bind(
            SchoolAiPlannerContract::class,
            fn ($c): SchoolAiPlannerContract => new PlannerFacade(
                author:      $this->authorFrom($c->make(Identity::class)),
                fiches:      $c->make(FicheService::class),
                drafts:      $c->make(DraftService::class),
                evaluations: $c->make(EvaluationService::class),
                subjects:    $c->make(SubjectResolver::class),
            ),
        );
    }

    /**
     * The signed-in teacher, or a refusal. A guest has no owner, and nothing in
     * this module can answer "whose fiche is this" for one.
     */
    private function authorFrom(Identity $identity): Author
    {
        if ($identity->isGuest()) {
            throw PlannerRefused::unauthenticated('Connectez-vous en tant qu\'enseignant.');
        }

        // THE TEACHER PERIMETER. The legacy's fiche endpoints read $_SESSION['teacher_id']
        // and refuse without it (ai/_fiche_common.php:50-53); only the teacher login sets
        // it (login_setups.php:389). A parent or any other signed-in role is not a teacher,
        // and every draft costs a model call, so the refusal is a cost gate as well as a
        // privacy one. Role OR ability: a personal-access token carries its authority in
        // permissions and no roles (PersonalAccessTokenLayer), so a role-only test cannot
        // pass for one. The default is refusal.
        if (!$identity->hasRole('teacher') && !$identity->hasPermission('ai-planner:use')) {
            throw PlannerRefused::forbidden('Cet espace est réservé aux enseignants.');
        }

        return Author::of($identity->userId);
    }

    private function loggerFrom(mixed $c): LoggerPort
    {
        return $c->has(LoggerPort::class) ? $c->make(LoggerPort::class) : new SilentLogger();
    }

    public function boot(HttpPipeline $http, CliPipeline $cli, WorkerPipeline $worker, EventBus $events): void
    {
        // Nothing. This module publishes no integration event and subscribes to
        // none: a fiche is the teacher's, and nothing elsewhere reacts to it.
    }
}

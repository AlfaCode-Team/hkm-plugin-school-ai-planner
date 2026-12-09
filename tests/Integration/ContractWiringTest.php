<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use Plugins\SchoolAiPlanner\Tests\Support\DetachedPort;

use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\API\Contracts\SchoolAiPlannerContract;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Contracts\ModelGateway;
use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Application\Records\FicheRecord;
use Plugins\SchoolAiPlanner\Application\Services\FicheService;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;
use Plugins\SchoolAiPlanner\Infrastructure\Gateway\OpenAiChatGateway;
use Plugins\SchoolAiPlanner\Infrastructure\Persistence\RequestConnection;
use Plugins\SchoolAiPlanner\Provider;
use Plugins\SchoolAiPlanner\Tests\Support\FakeHttpClient;
use Plugins\SchoolAiPlanner\Tests\Support\FakeModelGateway;
use Plugins\SchoolAiPlanner\Tests\Support\FakeTeachingCatalogue;

/**
 * The Provider wired into a REAL ModuleContainer, with the Database plugin's
 * TRANSIENT DatabasePort binding: every make() opens a NEW PDO on the same file.
 *
 * This is the failure the port is built around. With a plain bind() for the
 * connection, a repository and the TransactionManager each get their own
 * handle, and a rollback undoes nothing. The behavioural test below would fail.
 */
final class ContractWiringTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $db = MigratedSqlite::migrated(\Plugins\SchoolAiPlanner\Tests\Support\PlannerHarness::root() . '/database/tenant-template', 'wiring-test');
        $this->file = (string) (new \ReflectionProperty($db, 'path'))->getValue($db);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        unset($_ENV['SCHOOL_AI_API_KEY']);
    }

    /** @return array{0: ModuleContainer, 1: CoreContainer} */
    private function container(): array
    {
        $core = new CoreContainer();
        $container = new ModuleContainer($core);
        $file = $this->file;
        $container->bind(DatabasePort::class, static fn (): DatabasePort => new MigratedSqlite(new \PDO('sqlite:' . $file)));
        return [$container, $core];
    }

    public function test_the_database_port_really_is_transient_in_this_wiring(): void
    {
        [$c] = $this->container();
        self::assertNotSame($c->make(DatabasePort::class), $c->make(DatabasePort::class), 'the premise of the test');
    }

    public function test_the_request_connection_is_one_instance_across_resolutions(): void
    {
        [$c] = $this->container();
        (new Provider())->register($c);

        $first  = $c->make(RequestConnection::class);
        $second = $c->make(RequestConnection::class);
        self::assertSame($first, $second);
        self::assertSame($first->db, $second->db);
    }

    public function test_the_transaction_manager_brackets_the_same_handle_the_repositories_write_to(): void
    {
        [$c] = $this->container();
        (new Provider())->register($c);
        $c->setScope('school.ai_planner');

        $tx     = $c->make(TransactionManager::class);
        $fiches = $c->make(FicheStore::class);

        $tx->begin();
        $fiches->insert(new FicheRecord(
            id: null, teacherId: 'T-100', bookId: null, pageFrom: null, pageTo: null, niveau: '',
            ficheType: 'secondaire', classe: '', matiere: '', matiereId: null, matiereGroupe: null,
            domaine: null, sousDomaine: null, titre: 'dans la transaction', content: [],
            provenance: Provenance::manual(),
        ));
        $tx->rollback();

        self::assertNull($fiches->find('T-100', 1), 'the rollback must undo the insert, which needs ONE shared PDO');
    }

    public function test_the_transaction_manager_is_one_instance_across_resolutions(): void
    {
        [$c] = $this->container();
        (new Provider())->register($c);
        self::assertSame($c->make(TransactionManager::class), $c->make(TransactionManager::class));
    }

    public function test_a_project_catalogue_is_kept_and_not_replaced_by_the_default(): void
    {
        [$c] = $this->container();
        $project = new FakeTeachingCatalogue();
        $project->teacher('T-100', 'Secondary', ['5ème']);
        $c->bind(TeachingCatalogue::class, static fn (): TeachingCatalogue => $project);

        (new Provider())->register($c);
        $c->setScope('school.ai_planner');
        $c->make(FicheService::class)->levelOf(\Plugins\SchoolAiPlanner\Domain\Shared\Author::of('T-100'));

        self::assertSame(['teacherLevel'], $project->calls, 'the project adapter answered, so the default did not replace it');
    }

    public function test_a_project_model_gateway_is_kept(): void
    {
        [$c] = $this->container();
        $fake = new FakeModelGateway();
        $c->bind(ModelGateway::class, static fn (): ModelGateway => $fake);
        (new Provider())->register($c);
        $c->setScope('school.ai_planner');

        self::assertSame($fake, $c->make(ModelGateway::class));
    }

    public function test_without_a_project_adapter_the_default_catalogue_fails_closed(): void
    {
        [$c] = $this->container();
        (new Provider())->register($c);
        $c->setScope('school.ai_planner');

        $this->expectException(\AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException::class);
        $c->make(FicheService::class)->levelOf(\Plugins\SchoolAiPlanner\Domain\Shared\Author::of('T-100'));
    }

    public function test_the_default_model_gateway_is_built_from_the_environment(): void
    {
        [$c, $core] = $this->container();
        $core->instance(HttpClientPort::class, new FakeHttpClient());
        $_ENV['SCHOOL_AI_API_KEY'] = 'test-only-placeholder-key-0000';
        (new Provider())->register($c);
        $c->setScope('school.ai_planner');

        self::assertInstanceOf(OpenAiChatGateway::class, $c->make(ModelGateway::class));
    }

    public function test_a_guest_is_refused_when_the_contract_is_resolved(): void
    {
        [$c] = $this->container();
        $c->bind(Identity::class, static fn (): Identity => Identity::guest());
        (new Provider())->register($c);

        $this->expectException(PlannerRefused::class);
        $c->make(SchoolAiPlannerContract::class);
    }

    public function test_a_signed_in_teacher_resolves_the_contract_as_their_own_author(): void
    {
        [$c, $core] = $this->container();
        $core->instance(HttpClientPort::class, new FakeHttpClient());
        $_ENV['SCHOOL_AI_API_KEY'] = 'test-only-placeholder-key-0000';
        $project = new FakeTeachingCatalogue();
        $project->teacher('T-100', 'Secondary', ['5ème']);
        $c->bind(TeachingCatalogue::class, static fn (): TeachingCatalogue => $project);
        $c->bind(Identity::class, static fn (): Identity => Identity::asUser('T-100', 'tenant-1', ['teacher']));
        (new Provider())->register($c);

        $facade = $c->make(SchoolAiPlannerContract::class);
        self::assertInstanceOf(SchoolAiPlannerContract::class, $facade);
        self::assertSame([], $facade->fichesOf(), 'a teacher with no fiches sees an empty list, not another teacher\'s');
    }

    public function test_a_parent_is_refused_the_planner_and_no_model_is_reached(): void
    {
        [$c, $core] = $this->container();
        $core->instance(HttpClientPort::class, new FakeHttpClient());
        $_ENV['SCHOOL_AI_API_KEY'] = 'test-only-placeholder-key-0000';
        $c->bind(Identity::class, static fn (): Identity => Identity::asUser('P-1', 'tenant-1', ['parent']));
        (new Provider())->register($c);

        try {
            $c->make(SchoolAiPlannerContract::class);
            $this->fail('a parent is not a teacher and must not reach the planner');
        } catch (PlannerRefused $refusal) {
            self::assertSame(403, $refusal->httpStatus());
        }
    }

    public function test_an_identity_with_the_planner_ability_and_no_role_is_admitted(): void
    {
        [$c, $core] = $this->container();
        $core->instance(HttpClientPort::class, new FakeHttpClient());
        $_ENV['SCHOOL_AI_API_KEY'] = 'test-only-placeholder-key-0000';
        $project = new FakeTeachingCatalogue();
        $project->teacher('T-200', 'Secondary', ['5ème']);
        $c->bind(TeachingCatalogue::class, static fn (): TeachingCatalogue => $project);
        $c->bind(Identity::class, static fn (): Identity => Identity::asUser('T-200', 'tenant-1', [], ['ai-planner:use']));
        (new Provider())->register($c);

        self::assertInstanceOf(SchoolAiPlannerContract::class, $c->make(SchoolAiPlannerContract::class));
    }

    public function test_an_identity_with_neither_the_role_nor_the_ability_is_refused(): void
    {
        [$c, $core] = $this->container();
        $core->instance(HttpClientPort::class, new FakeHttpClient());
        $_ENV['SCHOOL_AI_API_KEY'] = 'test-only-placeholder-key-0000';
        $c->bind(Identity::class, static fn (): Identity => Identity::asUser('U-1', 'tenant-1', ['user']));
        (new Provider())->register($c);

        $this->expectException(PlannerRefused::class);
        $c->make(SchoolAiPlannerContract::class);
    }

    public function test_a_project_book_reader_is_kept_and_not_replaced_by_the_default(): void
    {
        [$c] = $this->container();
        $project = new \Plugins\SchoolAiPlanner\Tests\Support\FakeBookPages();
        $c->bind(\Plugins\SchoolAiPlanner\Application\Contracts\BookPages::class, static fn () => $project);
        (new Provider())->register($c);

        self::assertSame($project, $c->make(\Plugins\SchoolAiPlanner\Application\Contracts\BookPages::class));
    }

    /**
     * Production binds DatabasePort TRANSIENTLY (the Database plugin): each make()
     * is a new PDO. A RequestConnection or TransactionManager bound with plain bind()
     * is rebuilt per resolution, so each repository gets its own handle. A harness
     * that binds the port with instance() cannot see this, so this one binds it
     * transiently.
     */
    #[Test]
    public function the_connection_is_SHARED_even_when_the_port_binding_is_transient(): void
    {
        $core = new CoreContainer();
        $core->bind(DatabasePort::class, static fn (): DatabasePort => new DetachedPort());

        $container = new ModuleContainer($core);
        $container->setScope('school.ai_planner');
        (new Provider())->register($container);

        $this->assertNotSame(
            $core->make(DatabasePort::class),
            $core->make(DatabasePort::class),
            'the port binding under test is not transient, so this test proves nothing',
        );

        $first = $container->make(RequestConnection::class);

        $this->assertSame($first, $container->make(RequestConnection::class), 'RequestConnection is not shared');
        $this->assertSame($first->db, $container->make(RequestConnection::class)->db, 'two repositories would hold different handles');

        $manager = $container->make(TransactionManager::class);

        $this->assertSame($manager, $container->make(TransactionManager::class), 'a second manager carries its own depth counter');
        $this->assertSame($first->db, $this->portBehind($manager), 'the manager brackets a handle the writes never touch');
    }

    /** The handle a TransactionManager was constructed over. */
    private function portBehind(TransactionManager $manager): DatabasePort
    {
        $db = (new \ReflectionProperty(TransactionManager::class, 'db'))->getValue($manager);

        $this->assertInstanceOf(DatabasePort::class, $db);

        return $db;
    }
}

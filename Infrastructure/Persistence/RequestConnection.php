<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * The ONE DatabasePort this request uses, held so that everything shares it.
 *
 * The Database plugin binds DatabasePort TRANSIENTLY: every make() is a new PDO.
 * A repository and the TransactionManager that brackets it must share one
 * handle, or begin() succeeds, the INSERTs run outside it and rollback() undoes
 * nothing. The Provider therefore binds this holder with singleton() and rebinds
 * TransactionManager onto it. ContractWiringTest measures that.
 *
 * Request-scoped: the binding lives in the ModuleContainer and is discarded on
 * reset(). A connection held in a static would leak across requests under
 * OpenSwoole.
 */
final readonly class RequestConnection
{
    public function __construct(public DatabasePort $db) {}
}

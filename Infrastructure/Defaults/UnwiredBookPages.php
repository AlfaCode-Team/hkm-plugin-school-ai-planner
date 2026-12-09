<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Defaults;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use Plugins\SchoolAiPlanner\Application\Contracts\BookPages;

/**
 * The default BookPages. It REFUSES every call, so no book text can reach the
 * model until a project wires the bookstore's visibility-checked reader.
 * See the adapter obligation on {@see BookPages}.
 */
final class UnwiredBookPages implements BookPages
{
    public function excerpt(string $teacherId, int $bookId, int $pageFrom, int $pageTo): ?string
    {
        throw new GatewayException(
            'La bibliothèque n\'est pas branchée sur ce serveur.',
            layer: 'school_ai.book_pages',
        );
    }
}

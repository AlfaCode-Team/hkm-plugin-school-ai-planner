<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

use Plugins\SchoolAiPlanner\Application\Contracts\BookPages;

/**
 * Book text by book id, with a per-teacher readable set. An unreadable or absent
 * book answers null, which is the adapter obligation on BookPages.
 */
final class FakeBookPages implements BookPages
{
    /** @var array<int, string> bookId => full text, split on "\f" per page by the test */
    public array $books = [];
    /** @var array<string, list<int>> teacherId => readable book ids */
    public array $readable = [];
    /** @var list<array{teacher:string, book:int, from:int, to:int}> */
    public array $requests = [];

    public function excerpt(string $teacherId, int $bookId, int $pageFrom, int $pageTo): ?string
    {
        $this->requests[] = ['teacher' => $teacherId, 'book' => $bookId, 'from' => $pageFrom, 'to' => $pageTo];
        if (!isset($this->books[$bookId]) || !in_array($bookId, $this->readable[$teacherId] ?? [], true)) {
            return null;
        }
        return $this->books[$bookId];
    }
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Contracts;

/**
 * The text of a range of pages of a book in the bookstore, read for a teacher.
 *
 * ADAPTER OBLIGATION: the adapter enforces the bookstore's visibility rule (the
 * teacher can read this book) BEFORE returning text, and answers null for a
 * book that is absent OR not readable, so a caller cannot tell the two apart.
 * Legacy: generate_fiche.php:86-100, which answered "Livre introuvable"
 * for both. Returning the raw text of someone else's private upload is the
 * failure this port's shape is built to make impossible to write by accident.
 *
 * Fails closed by default ({@see \Plugins\SchoolAiPlanner\Infrastructure\Defaults\UnwiredBookPages}).
 */
interface BookPages
{
    /** @return string|null the page text, or null when absent or not readable */
    public function excerpt(string $teacherId, int $bookId, int $pageFrom, int $pageTo): ?string;
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;

final class AuthorTest extends TestCase
{
    public function test_the_identifier_is_trimmed(): void
    {
        self::assertSame('T-100', Author::of('  T-100 ')->teacherId);
    }

    public function test_an_empty_identifier_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Author::of('   ');
    }

    public function test_an_overlong_identifier_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Author::of(str_repeat('x', 256));
    }
}

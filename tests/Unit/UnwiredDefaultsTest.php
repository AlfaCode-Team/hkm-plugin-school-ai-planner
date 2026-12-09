<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Infrastructure\Defaults\UnwiredBookPages;
use Plugins\SchoolAiPlanner\Infrastructure\Defaults\UnwiredTeachingCatalogue;

/** The defaults refuse, rather than answer, until a project wires the real adapter. */
final class UnwiredDefaultsTest extends TestCase
{
    public function test_the_unwired_book_reader_refuses_and_never_answers_null(): void
    {
        $this->expectException(GatewayException::class);
        (new UnwiredBookPages())->excerpt('T-100', 5, 1, 2);
    }

    public function test_every_unwired_catalogue_method_refuses(): void
    {
        $c = new UnwiredTeachingCatalogue();
        $calls = [
            static fn () => $c->teacherLevel('T-100'),
            static fn () => $c->mayTeachClass('T-100', '7ème'),
            static fn () => $c->subject(1, '7ème', 'T-100'),
            static fn () => $c->subjectsOfClass('7ème', null),
        ];
        $refused = 0;
        foreach ($calls as $call) {
            try {
                $call();
            } catch (GatewayException) {
                $refused++;
            }
        }
        self::assertSame(count($calls), $refused, 'every unwired catalogue call must refuse');
    }
}

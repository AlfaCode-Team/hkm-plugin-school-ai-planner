<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Application\Support\ModelJson;

final class ModelJsonTest extends TestCase
{
    public function test_a_bare_object_is_decoded(): void
    {
        self::assertSame(['a' => 1], ModelJson::decode('{"a": 1}'));
    }

    public function test_a_fenced_object_is_decoded(): void
    {
        self::assertSame(['a' => 1], ModelJson::decode("```json\n{\"a\": 1}\n```"));
    }

    public function test_an_object_surrounded_by_prose_is_recovered(): void
    {
        self::assertSame(['a' => 1], ModelJson::decode('Voici la fiche : {"a": 1} Bonne leçon.'));
    }

    public function test_text_with_no_object_yields_null(): void
    {
        self::assertNull(ModelJson::decode('Je ne peux pas aider.'));
    }

    public function test_a_scalar_json_value_yields_null_not_a_fatal(): void
    {
        self::assertNull(ModelJson::decode('42'));
    }
}

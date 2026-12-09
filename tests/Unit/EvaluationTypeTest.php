<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Evaluation\AnswerType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;

final class EvaluationTypeTest extends TestCase
{
    public function test_the_three_kinds_carry_the_legacy_defaults(): void
    {
        self::assertSame(15, EvaluationType::Interro->defaultDurationMinutes());
        self::assertSame(20, EvaluationType::Devoir->defaultBareme());
        self::assertSame(6, EvaluationType::Exercice->defaultQuestionCount());
    }

    public function test_an_unknown_kind_is_not_a_kind(): void
    {
        self::assertNull(EvaluationType::tryKnown('examen'));
    }

    public function test_only_the_three_choice_types_are_choices(): void
    {
        self::assertTrue(AnswerType::Checkboxes->isChoice());
        self::assertTrue(AnswerType::VraiFaux->isChoice());
        self::assertFalse(AnswerType::Numerique->isChoice());
        self::assertSame(AnswerType::Text, AnswerType::fromCode('inconnu'));
    }
}

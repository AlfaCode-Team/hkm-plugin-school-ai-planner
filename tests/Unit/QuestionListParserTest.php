<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Evaluation\AnswerType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\QuestionListParser;

final class QuestionListParserTest extends TestCase
{
    public function test_points_are_stored_in_hundredths(): void
    {
        $qs = QuestionListParser::parse([['question' => 'Q', 'points' => 2.5]]);
        self::assertSame(250, $qs[0]->pointsCenti);
    }

    public function test_a_blank_question_is_dropped(): void
    {
        $qs = QuestionListParser::parse([['question' => '  '], ['question' => 'Vraie']]);
        self::assertCount(1, $qs);
    }

    public function test_a_negative_point_value_refuses_the_save(): void
    {
        $this->expectExceptionMessage('positif');
        $this->expectException(\DomainException::class);
        QuestionListParser::parse([['question' => 'Q', 'points' => -2]]);
    }

    public function test_a_choice_question_with_fewer_than_two_options_is_downgraded(): void
    {
        $qs = QuestionListParser::parse([['question' => 'Q', 'type' => 'vrai_faux', 'points' => 1, 'options' => ['Vrai']]]);
        self::assertSame(AnswerType::Text, $qs[0]->type);
    }

    public function test_correction_and_correct_flags_are_read(): void
    {
        $qs = QuestionListParser::parse([[
            'question' => 'Q', 'type' => 'options', 'points' => 1, 'correction' => ' B ',
            'options' => [['texte' => 'A', 'correcte' => false], ['texte' => 'B', 'correcte' => true]],
        ]]);
        self::assertSame('B', $qs[0]->correction);
        self::assertFalse($qs[0]->options[0]->correct);
        self::assertTrue($qs[0]->options[1]->correct);
    }

    public function test_no_question_at_all_refuses_the_save(): void
    {
        $this->expectException(\DomainException::class);
        QuestionListParser::parse([['question' => '']]);
    }

    public function test_a_non_array_questions_value_refuses_the_save(): void
    {
        $this->expectException(\DomainException::class);
        QuestionListParser::parse('pas une liste');
    }
}

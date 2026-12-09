<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Evaluation\AnswerType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationDraftShape;

final class EvaluationDraftShapeTest extends TestCase
{
    public function test_points_are_rescaled_to_the_bareme_in_hundredths(): void
    {
        $draft = EvaluationDraftShape::validate([
            'questions' => [
                ['question' => 'Q1', 'type' => 'text', 'points' => 1, 'correction' => 'a'],
                ['question' => 'Q2', 'type' => 'text', 'points' => 1, 'correction' => 'b'],
                ['question' => 'Q3', 'type' => 'text', 'points' => 1, 'correction' => 'c'],
            ],
        ], 2000);
        $sum = array_sum(array_map(static fn ($q): int => $q->pointsCenti, $draft->questions));
        self::assertSame(2000, $sum, 'the printed total is exactly the barème');
    }

    public function test_an_unknown_type_is_downgraded_to_text(): void
    {
        $draft = EvaluationDraftShape::validate(['questions' => [['question' => 'Q', 'type' => 'dessin', 'points' => 2]]], 200);
        self::assertSame(AnswerType::Text, $draft->questions[0]->type);
    }

    public function test_a_choice_question_with_one_option_is_downgraded_to_text(): void
    {
        $draft = EvaluationDraftShape::validate(['questions' => [[
            'question' => 'Q', 'type' => 'options', 'points' => 2,
            'options' => [['texte' => 'seule', 'correcte' => true]],
        ]]], 200);
        self::assertSame(AnswerType::Text, $draft->questions[0]->type);
        self::assertSame([], $draft->questions[0]->options);
    }

    public function test_options_accept_the_legacy_key_names(): void
    {
        $draft = EvaluationDraftShape::validate(['questions' => [[
            'question' => 'Q', 'type' => 'checkboxes', 'points' => 2,
            'options' => [['text' => 'A', 'correct' => true], ['texte' => 'B', 'correcte' => false]],
        ]]], 200);
        self::assertTrue($draft->questions[0]->options[0]->correct);
        self::assertSame('B', $draft->questions[0]->options[1]->text);
    }

    public function test_a_question_that_is_not_an_object_refuses_the_whole_draft(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['questions' => [['question' => 'ok', 'points' => 1], 'pas un objet']], 100);
    }

    public function test_a_string_for_points_refuses_the_draft(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['questions' => [['question' => 'Q', 'points' => '2 pts']]], 100);
    }

    public function test_a_negative_point_value_refuses_the_draft(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['questions' => [['question' => 'Q', 'points' => -1]]], 100);
    }

    public function test_a_blank_question_is_dropped_as_the_legacy_did(): void
    {
        $draft = EvaluationDraftShape::validate(['questions' => [
            ['question' => '   ', 'points' => 1],
            ['question' => 'Vraie', 'points' => 1],
        ]], 100);
        self::assertCount(1, $draft->questions);
    }

    public function test_no_usable_question_refuses_the_draft(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['questions' => [['question' => '', 'points' => 1]]], 100);
    }

    public function test_more_questions_than_the_ceiling_refuses_the_draft(): void
    {
        $this->expectException(\DomainException::class);
        $many = array_fill(0, 41, ['question' => 'Q', 'points' => 1]);
        EvaluationDraftShape::validate(['questions' => $many], 4100);
    }

    public function test_a_reply_without_a_questions_list_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['titre' => 'x'], 100);
    }

    public function test_a_correct_flag_that_is_not_a_boolean_refuses_the_draft(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDraftShape::validate(['questions' => [[
            'question' => 'Q', 'type' => 'options', 'points' => 2,
            'options' => [['texte' => 'A', 'correcte' => 'oui'], ['texte' => 'B', 'correcte' => false]],
        ]]], 200);
    }

    public function test_a_question_list_with_no_points_key_defaults_to_one_point_each(): void
    {
        $draft = EvaluationDraftShape::validate(['questions' => [['question' => 'A'], ['question' => 'B']]], 200);
        self::assertSame([100, 100], array_map(static fn ($q): int => $q->pointsCenti, $draft->questions));
    }

    public function test_a_top_level_json_list_is_refused_as_not_an_object(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('objet JSON');
        EvaluationDraftShape::validate(['un', 'deux'], 100);
    }
}

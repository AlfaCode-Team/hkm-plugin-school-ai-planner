<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Application\Support\EvaluationPresenter;
use Plugins\SchoolAiPlanner\Domain\Evaluation\AnswerType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Option;
use Plugins\SchoolAiPlanner\Domain\Evaluation\Question;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * THE STUDENT COPY MUST NEVER CARRY THE ANSWER KEY. Each assertion here is the
 * one a regression would break, and the falsifiability pass removes each
 * protection to prove the assertion catches it.
 */
final class EvaluationPresenterTest extends TestCase
{
    private function evaluation(): EvaluationRecord
    {
        return new EvaluationRecord(
            id: 7, ficheId: 3, teacherId: 'T-100', type: EvaluationType::Interro,
            titre: 'Interro', classe: '7ème', matiere: 'Maths', matiereGroupe: 'Sciences',
            consigne: 'Répondez.', baremeCenti: 2000, dureeMinutes: 15, datePrevue: null,
            status: EvaluationStatus::Pret, provenance: Provenance::manual(),
            questions: [
                new Question('Combien font 2+2 ?', AnswerType::Options, 1000, 'Quatre', [
                    new Option('Trois', false),
                    new Option('Quatre', true),
                ]),
                new Question('Expliquez.', AnswerType::Text, 1000, 'Une réponse rédigée.', []),
            ],
        );
    }

    public function test_the_student_copy_has_no_correction_on_any_question(): void
    {
        $student = EvaluationPresenter::render($this->evaluation(), EvaluationPresenter::COPY_STUDENT);
        foreach ($student['questions'] as $q) {
            self::assertArrayNotHasKey('correction', $q);
        }
        self::assertStringNotContainsString('Une réponse rédigée', (string) json_encode($student, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_student_copy_has_no_correct_flag_on_any_choice(): void
    {
        $student = EvaluationPresenter::render($this->evaluation(), EvaluationPresenter::COPY_STUDENT);
        foreach ($student['questions'][0]['options'] as $opt) {
            self::assertArrayNotHasKey('correcte', $opt);
        }
        self::assertSame([['texte' => 'Trois'], ['texte' => 'Quatre']], $student['questions'][0]['options']);
    }

    public function test_the_teacher_copy_carries_the_correction_and_the_answer_key(): void
    {
        $teacher = EvaluationPresenter::render($this->evaluation(), EvaluationPresenter::COPY_TEACHER);
        self::assertSame('Quatre', $teacher['questions'][0]['correction']);
        self::assertTrue($teacher['questions'][0]['options'][1]['correcte']);
        self::assertSame('corrige', $teacher['copie']);
    }

    public function test_points_print_as_a_whole_number_when_whole(): void
    {
        self::assertSame(20, EvaluationPresenter::points(2000));
        self::assertSame(2.5, EvaluationPresenter::points(250));
    }
}

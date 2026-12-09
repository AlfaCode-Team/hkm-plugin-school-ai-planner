<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

use Plugins\SchoolAiPlanner\Domain\Models\ModelDefinitions;

/**
 * The three kinds of assessment a teacher builds from a préparation.
 *
 * Legacy source: ai/_fiche_common.php (elimu_eval_types). The "accord en genre"
 * note there is kept in the saved-message wording: the three types share one
 * screen and the message is read by teachers.
 */
enum EvaluationType: string
{
    case Interro   = 'interro';
    case Devoir    = 'devoir';
    case Exercice  = 'exercice';

    public static function tryKnown(?string $code): ?self
    {
        return $code === null ? null : self::tryFrom(trim($code));
    }

    public function label(): string
    {
        return $this->definition()['label'];
    }

    /** What the model is told to produce. */
    public function brief(): string
    {
        return $this->definition()['brief'];
    }

    public function defaultDurationMinutes(): int
    {
        return (int) $this->definition()['duree'];
    }

    public function defaultBareme(): int
    {
        return (int) $this->definition()['bareme'];
    }

    public function defaultQuestionCount(): int
    {
        return (int) $this->definition()['count'];
    }

    /** @return array<string, mixed> */
    private function definition(): array
    {
        return ModelDefinitions::evaluationTypes()[$this->value];
    }
}

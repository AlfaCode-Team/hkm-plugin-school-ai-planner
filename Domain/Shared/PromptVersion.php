<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Shared;

/**
 * Which prompt produced a draft. Recorded on every AI-origin artefact.
 *
 * A fiche generated last year by a different model under a different prompt is
 * a different artefact. Without these two values on the row nobody can tell
 * which. A version is bumped whenever the prompt TEXT or the reply contract
 * changes, never silently.
 */
enum PromptVersion: string
{
    case Fiche      = 'fiche.v1';
    case Evaluation = 'evaluation.v1';

    public static function tryKnown(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom(trim($value));
    }
}

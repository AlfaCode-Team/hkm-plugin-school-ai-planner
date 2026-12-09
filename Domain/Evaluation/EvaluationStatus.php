<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

enum EvaluationStatus: string
{
    case Brouillon = 'brouillon';
    case Pret      = 'pret';
    case Archive   = 'archive';

    public static function fromCode(?string $code): self
    {
        return self::tryFrom(trim((string) $code)) ?? self::Brouillon;
    }
}

<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/** How a question is answered on paper. */
enum AnswerType: string
{
    case Text       = 'text';
    case Options    = 'options';
    case Checkboxes = 'checkboxes';
    case VraiFaux   = 'vrai_faux';
    case Numerique  = 'numerique';

    /** Unknown types are downgraded to free text, as the legacy did. */
    public static function fromCode(?string $code): self
    {
        return self::tryFrom(trim((string) $code)) ?? self::Text;
    }

    /** Does this type carry a list of choices? */
    public function isChoice(): bool
    {
        return in_array($this, [self::Options, self::Checkboxes, self::VraiFaux], true);
    }
}

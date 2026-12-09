<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;

final class SubjectLabelTest extends TestCase
{
    public function test_a_maxima_bucket_is_never_a_discipline(): void
    {
        self::assertNull(SubjectLabel::groupFor('MAXIMA', null));
        self::assertNull(SubjectLabel::groupFor('maxima 3', ''));
        self::assertSame('Sciences', SubjectLabel::groupFor('MAXIMA 2', 'Sciences'));
    }

    public function test_a_real_group_name_is_kept(): void
    {
        self::assertSame('DOMAINE DES SCIENCES', SubjectLabel::groupFor('DOMAINE DES SCIENCES', 'autre'));
    }

    public function test_label_joins_group_and_subject_with_a_bullet(): void
    {
        self::assertSame('DOMAINE DES SCIENCES • Biologie', SubjectLabel::label('Biologie', 'DOMAINE DES SCIENCES'));
    }

    public function test_label_collapses_when_one_part_is_missing_or_equal(): void
    {
        self::assertSame('Biologie', SubjectLabel::label('Biologie', null));
        self::assertSame('biologie', SubjectLabel::label('biologie', 'Biologie'));
        self::assertSame('Groupe', SubjectLabel::label('', 'Groupe'));
    }
}

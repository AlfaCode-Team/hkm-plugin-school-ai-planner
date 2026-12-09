<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationDetails;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;

final class EvaluationDetailsTest extends TestCase
{
    public function test_valid_details_are_admitted_and_the_status_defaults_to_brouillon(): void
    {
        $d = EvaluationDetails::of(' Interro 1 ', 'Lisez.', 1000, 15, null, null);
        self::assertSame('Interro 1', $d->titre);
        self::assertSame(1000, $d->baremeCenti);
        self::assertSame(EvaluationStatus::Brouillon, $d->status);
        self::assertNull($d->datePrevue);
    }

    public function test_a_blank_title_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDetails::of('   ', '', 1000, 15, null, null);
    }

    public function test_a_barème_outside_the_decimal_column_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDetails::of('T', '', 1000000, 15, null, null);
    }

    public function test_a_zero_barème_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDetails::of('T', '', 0, 15, null, null);
    }

    public function test_a_duration_beyond_ten_hours_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDetails::of('T', '', 1000, 601, null, null);
    }

    public function test_an_invalid_calendar_date_refuses_rather_than_being_dropped_silently(): void
    {
        $this->expectException(\DomainException::class);
        EvaluationDetails::of('T', '', 1000, 15, '2026-02-30', null);
    }

    public function test_a_valid_iso_date_is_kept(): void
    {
        self::assertSame('2026-03-01', EvaluationDetails::of('T', '', 1000, 15, '2026-03-01', null)->datePrevue);
    }

    public function test_an_unknown_status_falls_back_to_brouillon(): void
    {
        self::assertSame(EvaluationStatus::Brouillon, EvaluationDetails::of('T', '', 1000, 15, null, 'publié')->status);
    }
}

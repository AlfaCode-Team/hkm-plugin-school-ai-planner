<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Evaluation\PointScaler;

final class PointScalerTest extends TestCase
{
    public function test_a_total_already_equal_to_the_bareme_is_unchanged(): void
    {
        self::assertSame([1000, 1000], PointScaler::scale([1000, 1000], 2000));
    }

    public function test_thirds_of_a_barème_put_the_centime_drift_on_the_last_question(): void
    {
        // 2000 / 3 is not whole: 667, 667, 666. The last absorbs the rounding.
        self::assertSame([667, 667, 666], PointScaler::scale([100, 100, 100], 2000));
    }

    public function test_the_scaled_points_always_total_the_bareme(): void
    {
        foreach ([[1, 2, 3], [7, 0, 5, 9], [33, 33, 34], [1], [5, 5]] as $points) {
            $scaled = PointScaler::scale(array_map(static fn (int $p): int => $p * 100, $points), 2000);
            self::assertSame(2000, array_sum($scaled), 'for ' . implode(',', $points));
        }
    }

    public function test_an_all_zero_draft_is_left_alone_rather_than_divided(): void
    {
        self::assertSame([0, 0], PointScaler::scale([0, 0], 2000));
    }

    public function test_an_empty_draft_yields_nothing(): void
    {
        self::assertSame([], PointScaler::scale([], 2000));
    }

    public function test_the_result_is_a_list(): void
    {
        self::assertTrue(array_is_list(PointScaler::scale([10, 20], 500)));
    }

    public function test_a_half_point_rounds_half_up_so_the_last_question_does_not_absorb_it(): void
    {
        // 100 * 301 / 200 = 150.5, which rounds up to 151; the sum is then already 301.
        self::assertSame([151, 150], PointScaler::scale([100, 100], 301));
    }
}

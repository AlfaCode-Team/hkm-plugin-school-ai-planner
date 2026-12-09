<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/**
 * Rescales question points so they total the barème, in integer hundredths.
 *
 * Legacy source: eval_generate.php:202-217. The model is reliable
 * about shape and unreliable about arithmetic: it returns 19,5 or 21 for a
 * barème of 20. Rescaling here means the teacher opens a sheet that already
 * totals what was asked for. Rounding leaves a few centièmes; they go on the
 * LAST question so the printed total is exactly the barème, never 19,99.
 *
 * Changed from the legacy, deliberately: the legacy rounded floats, this
 * rounds integers half-up. For a barème with two decimals the results agree;
 * any difference is a centime and is covered by PointScalerTest.
 */
final class PointScaler
{
    /**
     * @param list<int> $pointsCenti each question's points, in hundredths
     * @return list<int> the rescaled points, summing to $baremeCenti when the
     *                   input total is positive; unchanged when the total is zero
     */
    public static function scale(array $pointsCenti, int $baremeCenti): array
    {
        if ($pointsCenti === []) {
            return [];
        }
        $total = array_sum($pointsCenti);
        if ($total <= 0 || $total === $baremeCenti) {
            return array_values($pointsCenti);
        }

        $scaled = [];
        foreach ($pointsCenti as $p) {
            // round(p * bareme / total) with integer arithmetic, half up.
            $scaled[] = intdiv(2 * $p * $baremeCenti + $total, 2 * $total);
        }

        $drift = $baremeCenti - array_sum($scaled);
        $last  = count($scaled) - 1;
        $scaled[$last] = max(0, $scaled[$last] + $drift);

        return $scaled;
    }
}

<?php

namespace App\Support;

final class WholeLiraDistribution
{
    /** @param list<int|float> $weights @return list<int> */
    public static function split(int $total, array $weights): array
    {
        $totalWeight = array_sum($weights);
        $shares = [];
        $remainders = [];

        foreach ($weights as $index => $weight) {
            $exact = $total * $weight / $totalWeight;
            $shares[$index] = (int) floor($exact);
            $remainders[$index] = $exact - $shares[$index];
        }

        // Equal remainders retain the caller's unit order.
        arsort($remainders, SORT_NUMERIC);
        $undistributed = $total - array_sum($shares);
        foreach (array_slice(array_keys($remainders), 0, $undistributed) as $index) {
            $shares[$index]++;
        }

        return $shares;
    }
}

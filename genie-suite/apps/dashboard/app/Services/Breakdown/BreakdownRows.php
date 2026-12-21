<?php

namespace App\Services\Breakdown;

use App\Data\Shared\MeasureBreakdownRowData;

/**
 * Turns a measure's figures by row into breakdown rows: the change against
 * the comparison period, the row's share, and a margin when the figures carry
 * the sales behind them. The share is of the figures' `weight` when they have
 * one (the orders behind an average or a rate), else of the measure itself
 * when it adds up.
 */
final class BreakdownRows
{
    /**
     * @param  array<string, array{name: string, value: float, sales?: float, weight?: float, priceEffect?: float|null, mixEffect?: float|null}>  $current
     * @param  array<string, array{name: string, value: float, sales?: float, weight?: float}>|null  $previous  null without a comparison
     * @param  bool  $descending  largest first; false puts the smallest first, such as the lowest fulfillment rate
     * @param  'value'|'weight'  $by  what the rows are ranked by: the measure, or its weight (the units behind a price)
     * @return list<MeasureBreakdownRowData>
     */
    public static function rank(array $current, ?array $previous, bool $additive, bool $descending = true, string $by = 'value'): array
    {
        $weighted = $current !== [] && array_key_exists('weight', reset($current));
        $total = array_sum(array_column($current, $weighted ? 'weight' : 'value'));

        uasort($current, fn (array $a, array $b) => $descending
            ? [$b[$by], $a['name']] <=> [$a[$by], $b['name']]
            : [$a[$by], $a['name']] <=> [$b[$by], $b['name']]);

        $rows = [];

        foreach ($current as $key => $figure) {
            $before = $previous[$key]['value'] ?? null;
            $sales = $figure['sales'] ?? null;
            $part = $weighted ? $figure['weight'] : $figure['value'];

            $rows[] = new MeasureBreakdownRowData(
                key: (string) $key,
                name: $figure['name'],
                value: $figure['value'],
                previous: $before,
                changePct: $before !== null && $before != 0.0 ? (($figure['value'] - $before) / abs($before)) * 100 : null,
                sharePct: ($weighted || $additive) && $total > 0 ? ($part / $total) * 100 : null,
                marginPct: $sales !== null && $sales > 0 ? ($figure['value'] / $sales) * 100 : null,
                priceEffect: $figure['priceEffect'] ?? null,
                mixEffect: $figure['mixEffect'] ?? null,
            );
        }

        return $rows;
    }
}

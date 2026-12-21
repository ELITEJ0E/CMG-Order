<?php

namespace App\Services\Outlets;

use App\Data\Outlets\OutletRankEntryData;
use App\Data\Outlets\OutletRankingData;

/**
 * My Dashboard's Outlet Ranking (hi-fi v0.1, Rank By): the outlets ranked
 * three ways, each the best and the worst `limit`, each following the
 * filters (hi-fi v1.2).
 *
 * - Same-Store Growth: net sales change in % against the comparison, over
 *   the outlets counted in same-store growth (open through both, and
 *   selling in both).
 * - Net Sales Change: the change in net sales in money against the
 *   comparison, over every outlet with sales in both periods.
 * - Gross Margin %: the period's, over every outlet with a recipe cost.
 *
 * The client colours each bar from the figure it shows (HITL 31).
 */
final class OutletRanking
{
    public const LIMIT = 5;

    /**
     * @param  list<array{id: string, name: string, net: float, delta: float|null, marginPct: float|null, comparedNet: float|null}>  $outlets  rows of SalesMetricsQuery::outletPerformance()['outlets']
     * @return array{sameStoreGrowth: OutletRankingData, netSalesChange: OutletRankingData, grossMargin: OutletRankingData}
     */
    public static function of(array $outlets, int $limit = self::LIMIT): array
    {
        return [
            'sameStoreGrowth' => self::rank($outlets, self::sameStoreGrowthPct(...), $limit),
            'netSalesChange' => self::rank($outlets, fn (array $outlet) => $outlet['delta'], $limit),
            'grossMargin' => self::rank($outlets, fn (array $outlet) => $outlet['marginPct'], $limit),
        ];
    }

    /**
     * Net sales' change in percent against the comparison, for an outlet counted in same-store growth.
     *
     * @param  array{net: float, comparedNet: float|null}  $outlet
     */
    private static function sameStoreGrowthPct(array $outlet): ?float
    {
        return $outlet['comparedNet'] > 0
            ? ($outlet['net'] - $outlet['comparedNet']) / $outlet['comparedNet'] * 100
            : null;
    }

    /**
     * @param  list<array{id: string, name: string}>  $outlets
     * @param  callable(array): (float|null)  $valueOf  null leaves the outlet out
     */
    private static function rank(array $outlets, callable $valueOf, int $limit): OutletRankingData
    {
        $entries = [];

        foreach ($outlets as $outlet) {
            $value = $valueOf($outlet);

            if ($value !== null) {
                $entries[] = new OutletRankEntryData($outlet['id'], (string) $outlet['name'], (float) $value);
            }
        }

        usort($entries, fn (OutletRankEntryData $a, OutletRankEntryData $b) => [$b->value, $a->name] <=> [$a->value, $b->name]);

        $top = array_slice($entries, 0, $limit);
        $rest = array_slice($entries, count($top));

        return new OutletRankingData(
            count: count($entries),
            top: $top,
            bottom: array_slice($rest, max(0, count($rest) - $limit)),
        );
    }
}

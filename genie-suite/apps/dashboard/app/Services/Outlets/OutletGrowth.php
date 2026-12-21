<?php

namespace App\Services\Outlets;

use App\Data\Outlets\NewOutletRowData;
use App\Data\Outlets\NewOutletsSummaryData;
use App\Data\Outlets\OutletGroupRowData;
use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\TrendPoints;
use App\Services\Dashboard\TrendSeries;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Support\Carbon;

/**
 * The Outlets ▸ Growth measures (hi-fi v0.1 `growth`, `same-store-growth`,
 * `sales-per-outlet`, `new-outlet-performance`), from the daily sales mart
 * and the outlet directory.
 *
 * - Same-store growth by region, from the outlets counted in it.
 * - Sales per outlet: net sales over the outlets that sold, for the period,
 *   day by day and by region.
 * - New outlets: opened in the 12 months to the period's end, their net
 *   sales per week against the median mature outlet's, and week by week
 *   since they opened.
 */
class OutletGrowth
{
    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly OutletDirectory $outletDirectory,
        private readonly TrendSeries $trendSeries,
        private readonly SalesMetricsQuery $salesMetricsQuery,
    ) {}

    /**
     * Same-store growth for the period against its comparison, with each
     * slice's growth as its line, by `$interval` or the one the period suits.
     * The previous figure is the comparison period's own same-store growth,
     * compared the same way, so the KPI card's change is in points
     * ("▲ 1.4pp vs prev 28 days").
     */
    public function sameStoreMetric(DashboardFilters $filters, ?TrendInterval $interval = null): MetricData
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): MetricData => $this->loadSameStoreMetric($filters, $interval));
    }

    private function loadSameStoreMetric(DashboardFilters $filters, ?TrendInterval $interval): MetricData
    {
        $performance = $this->salesMetricsQuery->outletPerformance($filters, $interval);
        $comparison = $filters->comparison()?->comparedBy($filters->compare ?? DashboardFilters::COMPARE_PREVIOUS);

        return MetricData::of(
            $performance['sameStoreGrowth'],
            $comparison === null ? null : $this->salesMetricsQuery->sameStoreGrowth($comparison),
            $performance['sameStoreGrowthSparkline'],
            interval: $performance['sameStoreGrowthInterval'],
        );
    }

    /**
     * Same-store growth by region, from the outlets counted in it: the
     * period's net sales against the comparison's days.
     *
     * @param  list<array{id: string, net: float, comparedNet: float|null}>  $outlets  rows of SalesMetricsQuery::outletPerformance()['outlets']
     * @return list<OutletGroupRowData>
     */
    public function sameStoreByRegion(DashboardFilters $filters, array $outlets): array
    {
        $regions = $this->regions($filters);
        $groups = [];

        foreach ($outlets as $outlet) {
            if ($outlet['comparedNet'] === null) {
                continue;
            }

            $region = $regions[$outlet['id']] ?? OutletDirectory::UNASSIGNED_REGION;
            $groups[$region] ??= ['count' => 0, 'current' => 0.0, 'previous' => 0.0];
            $groups[$region]['count']++;
            $groups[$region]['current'] += $outlet['net'];
            $groups[$region]['previous'] += $outlet['comparedNet'];
        }

        return self::groupRows($groups);
    }

    /**
     * @return array{metric: MetricData, byRegion: list<OutletGroupRowData>}
     */
    public function salesPerOutlet(DashboardFilters $filters): array
    {
        // Once per request: its KPI card, trend and breakdown share it.
        return once(fn (): array => $this->loadSalesPerOutlet($filters));
    }

    /** @return array{metric: MetricData, byRegion: list<OutletGroupRowData>} */
    private function loadSalesPerOutlet(DashboardFilters $filters): array
    {
        $comparison = $filters->comparison();
        $current = $this->netByOutlet($filters);
        $previous = $comparison === null ? null : $this->netByOutlet($comparison);
        $regions = $this->regions($filters);

        $groups = [];

        foreach (['current' => $current, 'previous' => $previous ?? []] as $side => $byOutlet) {
            foreach ($byOutlet as $id => $net) {
                if ($net <= 0) {
                    continue;
                }

                $region = $regions[$id] ?? OutletDirectory::UNASSIGNED_REGION;
                $groups[$region] ??= ['count' => 0, 'current' => 0.0, 'previousCount' => 0, 'previous' => 0.0];
                $groups[$region][$side] += $net;
                $groups[$region][$side === 'current' ? 'count' : 'previousCount']++;
            }
        }

        $rows = [];

        foreach ($groups as $region => $group) {
            if ($group['count'] === 0) {
                continue;
            }

            $now = $group['current'] / $group['count'];
            $then = $previous !== null && $group['previousCount'] > 0 ? $group['previous'] / $group['previousCount'] : null;
            $rows[] = new OutletGroupRowData(
                key: (string) $region,
                name: (string) $region,
                outletCount: $group['count'],
                current: $now,
                previous: $then,
                changePct: $then !== null && $then > 0 ? (($now - $then) / $then) * 100 : null,
            );
        }

        usort($rows, fn (OutletGroupRowData $a, OutletGroupRowData $b) => [$b->current, $a->name] <=> [$a->current, $b->name]);

        // No hourly line for a single day: "outlets that sold" is a day's count (HITL 34 a).
        $points = $this->trendSeries->points($filters);

        return [
            'metric' => $points->metric(
                self::perOutlet($current),
                $previous === null ? null : self::perOutlet($previous),
                $this->perOutletByPoint($filters, $points, false),
                $comparison === null ? null : $this->perOutletByPoint($comparison, $points, true),
            ),
            'byRegion' => $rows,
        ];
    }

    /**
     * @return array{outlets: list<NewOutletRowData>, matureCount: int, maturePerWeek: float|null}
     */
    public function newOutlets(DashboardFilters $filters): array
    {
        // Once per request: New Outlet Performance and New Outlets share it.
        return once(fn (): array => $this->loadNewOutlets($filters));
    }

    /**
     * New Outlet Performance's card: the new outlets' count, and their
     * average against the median mature outlet over those with a figure.
     */
    public function newOutletsSummary(DashboardFilters $filters): NewOutletsSummaryData
    {
        $outlets = $this->newOutlets($filters)['outlets'];
        $againstMature = array_values(array_filter(array_map(fn (NewOutletRowData $row) => $row->vsMaturePct, $outlets), fn ($pct) => $pct !== null));

        return new NewOutletsSummaryData(
            count: count($outlets),
            vsMaturePct: $againstMature === [] ? null : array_sum($againstMature) / count($againstMature),
        );
    }

    /** @return array{outlets: list<NewOutletRowData>, matureCount: int, maturePerWeek: float|null} */
    private function loadNewOutlets(DashboardFilters $filters): array
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return ['outlets' => [], 'matureCount' => 0, 'maturePerWeek' => null];
        }

        $start = $range['start']->copy()->startOfDay();
        $end = $range['end']->copy()->startOfDay();
        $yearBefore = $end->copy()->subMonths(12);
        $directory = $this->outletDirectory->for($filters);
        $net = $this->netByOutlet($filters);

        $mature = [];
        $new = [];

        foreach ($directory as $id => $outlet) {
            if ($outlet['stopped'] !== null && $outlet['stopped']->lessThan($end)) {
                continue;
            }

            if ($outlet['opened']->lessThanOrEqualTo($yearBefore)) {
                if (($net[$id] ?? 0.0) > 0) {
                    $mature[] = $net[$id] / self::weeks($start, $end);
                }
            } elseif ($outlet['openedKnown'] && $outlet['opened']->lessThanOrEqualTo($end)) {
                $new[$id] = $outlet;
            }
        }

        $maturePerWeek = self::median($mature);
        $compare = $filters->previousDateRange();
        $comparison = $filters->comparison();
        $previousNet = $comparison === null || $new === [] ? [] : $this->netByOutlet($comparison);
        $daily = $this->dailyNet($filters, array_keys($new), $end);
        $rows = [];

        foreach ($new as $id => $outlet) {
            $opened = $outlet['opened'];
            $weeksOpen = intdiv((int) $opened->diffInDays($end) + 1, 7);
            $perWeek = ($net[$id] ?? 0.0) / self::weeks($opened->max($start), $end);
            $before = null;

            if ($compare !== null && $opened->lessThanOrEqualTo($compare['end'])) {
                $before = ($previousNet[$id] ?? 0.0) / self::weeks($opened->max($compare['start']->copy()->startOfDay()), $compare['end']->copy()->startOfDay());
            }

            $weekly = array_fill(0, $weeksOpen, 0.0);

            foreach ($daily[$id] ?? [] as $date => $sales) {
                $week = intdiv((int) $opened->diffInDays(Carbon::parse($date)), 7);

                if ($week >= 0 && $week < $weeksOpen) {
                    $weekly[$week] += $sales;
                }
            }

            $rows[] = new NewOutletRowData(
                key: (string) $id,
                name: $outlet['name'],
                opened: $opened->toDateString(),
                weeksOpen: $weeksOpen,
                netSalesPerWeek: $perWeek,
                vsMaturePct: $maturePerWeek !== null && $maturePerWeek > 0 ? ($perWeek / $maturePerWeek) * 100 : null,
                changePct: $before !== null && $before > 0 ? (($perWeek - $before) / $before) * 100 : null,
                weekly: $weekly,
            );
        }

        usort($rows, fn (NewOutletRowData $a, NewOutletRowData $b) => [$b->opened, $a->name] <=> [$a->opened, $b->name]);

        return ['outlets' => $rows, 'matureCount' => count($mature), 'maturePerWeek' => $maturePerWeek];
    }

    /** @return array<string, float> */
    private function netByOutlet(DashboardFilters $filters): array
    {
        return $this->martQuery->builder(Mart::DailySales, $filters)
            ->selectRaw('outlet_id, COALESCE(SUM(net_sales), 0) as net')
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->outlet_id => (float) $row->net])
            ->all();
    }

    /**
     * Net sales per outlet that sold, point by point: each point's net sales
     * over the outlets with sales in it, as the period's figure is.
     *
     * @return array<int, float>
     */
    private function perOutletByPoint(DashboardFilters $filters, TrendPoints $points, bool $comparison): array
    {
        $byPoint = [];

        $this->martQuery->builder(Mart::DailySales, $filters)
            ->selectRaw('outlet_id, business_date, COALESCE(SUM(net_sales), 0) as net')
            ->groupBy('outlet_id', 'business_date')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$byPoint, $points, $comparison) {
                $point = $points->pointOfDate(Carbon::parse($row->business_date)->toDateString(), $comparison);

                if ($point !== null) {
                    $byPoint[$point][(string) $row->outlet_id] = ($byPoint[$point][(string) $row->outlet_id] ?? 0.0) + (float) $row->net;
                }
            });

        ksort($byPoint);

        return array_map(fn (array $byOutlet) => self::perOutlet($byOutlet) ?? 0.0, $byPoint);
    }

    /**
     * Each outlet's net sales by day, from the first one's opening to the end.
     *
     * @param  list<string>  $outletIds
     * @return array<string, array<string, float>>
     */
    private function dailyNet(DashboardFilters $filters, array $outletIds, Carbon $end): array
    {
        if ($outletIds === []) {
            return [];
        }

        $directory = $this->outletDirectory->for($filters, $outletIds);
        $from = min(array_map(fn (array $outlet) => $outlet['opened'], $directory));
        $daily = [];

        $this->martQuery->builder(Mart::DailySales, $filters, DateWindow::range($from->copy(), $end->copy()->endOfDay()))
            ->whereIn('outlet_id', $outletIds)
            ->selectRaw('outlet_id, business_date, COALESCE(SUM(net_sales), 0) as net')
            ->groupBy('outlet_id', 'business_date')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$daily) {
                $daily[(string) $row->outlet_id][Carbon::parse($row->business_date)->toDateString()] = (float) $row->net;
            });

        return $daily;
    }

    /** @return array<string, string> */
    private function regions(DashboardFilters $filters): array
    {
        return array_map(fn (array $outlet) => $outlet['region'], $this->outletDirectory->for($filters));
    }

    /** @param  array<string, float>  $byOutlet */
    private static function perOutlet(array $byOutlet): ?float
    {
        $selling = array_filter($byOutlet, fn (float $net) => $net > 0);

        return $selling === [] ? null : array_sum($selling) / count($selling);
    }

    /** Weeks from one day to another, both counted. */
    private static function weeks(Carbon $from, Carbon $to): float
    {
        return max(1, (int) $from->diffInDays($to) + 1) / 7;
    }

    /** @param  list<float>  $values */
    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * @param  array<string, array{count: int, current: float, previous: float}>  $groups
     * @return list<OutletGroupRowData>
     */
    private static function groupRows(array $groups): array
    {
        $rows = [];

        foreach ($groups as $name => $group) {
            $rows[] = new OutletGroupRowData(
                key: (string) $name,
                name: (string) $name,
                outletCount: $group['count'],
                current: $group['current'],
                previous: $group['previous'],
                changePct: $group['previous'] > 0 ? (($group['current'] - $group['previous']) / $group['previous']) * 100 : null,
            );
        }

        usort($rows, fn (OutletGroupRowData $a, OutletGroupRowData $b) => [$b->changePct ?? -INF, $a->name] <=> [$a->changePct ?? -INF, $b->name]);

        return $rows;
    }
}

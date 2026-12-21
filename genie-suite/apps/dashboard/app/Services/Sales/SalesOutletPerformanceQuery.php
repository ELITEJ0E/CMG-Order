<?php

namespace App\Services\Sales;

use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use App\Models\Core\DimOutlet;
use App\Models\Core\DimOutletGeo;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\TrendSeries;
use Genie\Period\Compare;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SalesOutletPerformanceQuery
{
    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly TrendSeries $trendSeries,
    ) {}

    private const TOP_LOW_LIMIT = 5;

    /** @var array<string, string> */
    private const OUTLET_TOTAL_AGGREGATES = [
        'net' => 'COALESCE(SUM(net_sales), 0)',
        'gross' => 'COALESCE(SUM(gross_sales), 0)',
        'orders' => 'COALESCE(SUM(total_orders), 0)',
    ];

    /** @var array<int, string> */
    private const OUTLET_TOTAL_GROUP = ['outlet_id', 'outlet_name'];

    /**
     * @return array{
     *     sameStoreGrowth: float|null,
     *     sameStoreGrowthSparkline: list<float>,
     *     sameStoreGrowthInterval: TrendInterval,
     *     sameStoreNet: MetricData,
     *     sameStoreEligibleOutletCount: int,
     *     sameStoreComparableOutletCount: int,
     *     brandMarginPct: float|null,
     *     outlets: list<array{
     *         id: string,
     *         name: string,
     *         net: float,
     *         gross: float,
     *         orders: int,
     *         recipeFoodCost: float|null,
     *         recipeFoodCostPct: float|null,
     *         marginPct: float|null,
     *         growth: float|null,
     *         delta: float|null,
     *         comparedNet: float|null,
     *         region: string|null,
     *         latitude: float|null,
     *         longitude: float|null,
     *         geoPrecision: string|null,
     *         pane: string|null,
     *     }>,
     *     topPerformers: list<array{id: string, name: string, net: float, orders: int, growth: float, delta: float}>,
     *     lowPerformers: list<array{id: string, name: string, net: float, orders: int, growth: float, delta: float}>,
     * }
     */
    /**
     * The outlets' figures for the period, each change against the filters'
     * comparison. Same-store growth follows it too (hi-fi v1.2: "Change in
     * net sales from outlets that traded throughout both the selected period
     * and its comparison"), its line one point a slice by the interval rule
     * or `$sameStoreInterval`, picked on the chart.
     */
    public function outletPerformance(DashboardFilters $filters, ?TrendInterval $sameStoreInterval = null): array
    {
        $currentRange = $filters->dateRange();
        $previousRange = $filters->previousDateRange();

        if ($currentRange === null) {
            return [
                'sameStoreGrowth' => null,
                'sameStoreGrowthSparkline' => [],
                'sameStoreGrowthInterval' => TrendInterval::Day,
                'sameStoreNet' => MetricData::none(),
                'sameStoreEligibleOutletCount' => 0,
                'sameStoreComparableOutletCount' => 0,
                'brandMarginPct' => null,
                'outlets' => [],
                'topPerformers' => [],
                'lowPerformers' => [],
            ];
        }

        if ($previousRange !== null) {
            [$currentRange, $previousRange] = $this->monthlyMtdTruncatedRanges(
                $filters,
                $currentRange,
                $previousRange,
            );
        } elseif ($filters->period === 'monthly') {
            $currentRange = $this->monthlyMtdTruncatedCurrentRange($filters, $currentRange);
        }

        $current = $this->outletTotals($filters, $currentRange);
        $previous = $previousRange !== null
            ? $this->outletTotals($filters, $previousRange)
            : collect();
        $idealFoodCostByOutlet = $this->outletIdealFoodCosts($filters, $currentRange);
        $sssgEligibleOutletIds = $previousRange !== null
            ? $this->sssgEligibleOutletIds($filters, $currentRange, $previousRange)
            : collect();
        $geoByOutletId = $this->outletGeoBySourceId($filters, $current->keys());
        $regionByOutletId = $this->outletRegionBySourceId($filters, $current->keys());

        $growthByOutletId = [];
        $rankingRows = [];
        $sameStore = self::sameStore($current, $previous, $sssgEligibleOutletIds);
        $sssgComparableOutletIds = $sameStore['outletIds'];

        foreach ($current as $outletId => $cur) {
            $prev = $previous->get($outletId);

            if ($prev === null) {
                continue;
            }

            $curNet = (float) $cur->net;
            $prevNet = (float) $prev->net;

            if ($prevNet <= 0) {
                continue;
            }

            $growth = (($curNet - $prevNet) / $prevNet) * 100;
            $delta = $curNet - $prevNet;
            $growthByOutletId[(string) $outletId] = [
                'growth' => $growth,
                'delta' => $delta,
            ];

            $rankingRows[] = [
                'id' => (string) $outletId,
                'name' => $cur->outlet_name,
                'net' => $curNet,
                'orders' => (int) $cur->orders,
                'growth' => $growth,
                'delta' => $delta,
            ];
        }

        $networkGross = 0.0;
        $networkIdealFood = 0.0;
        $periodOutlets = [];

        foreach ($current as $outletId => $cur) {
            $outletKey = (string) $outletId;
            $gross = (float) $cur->gross;
            $idealFood = $idealFoodCostByOutlet->get($outletKey);
            $idealFoodValue = $idealFood !== null ? (float) $idealFood : null;
            $marginPct = null;
            $recipeFoodCostPct = null;

            if ($idealFoodValue !== null && $gross > 0) {
                $recipeFoodCostPct = ($idealFoodValue / $gross) * 100;
            }

            if ($idealFoodValue !== null && $gross > 0) {
                $marginPct = (($gross - $idealFoodValue) / $gross) * 100;
                $networkGross += $gross;
                $networkIdealFood += $idealFoodValue;
            }

            $geo = $geoByOutletId->get($outletKey);
            $growth = $growthByOutletId[$outletKey] ?? null;

            $periodOutlets[] = [
                'id' => $outletKey,
                'name' => $cur->outlet_name,
                'net' => (float) $cur->net,
                'gross' => $gross,
                'orders' => (int) $cur->orders,
                'recipeFoodCost' => $idealFoodValue,
                'recipeFoodCostPct' => $recipeFoodCostPct,
                'marginPct' => $marginPct,
                'growth' => $growth['growth'] ?? null,
                'delta' => $growth['delta'] ?? null,
                // Counted in same-store growth (open through the comparison and the
                // period, and sold in both): its net sales over the comparison's
                // days; null when not counted.
                'comparedNet' => $sssgComparableOutletIds->contains($outletKey)
                    ? (float) $previous->get($outletId)->net
                    : null,
                'region' => $regionByOutletId->get($outletKey),
                'latitude' => $geo !== null ? (float) $geo->latitude : null,
                'longitude' => $geo !== null ? (float) $geo->longitude : null,
                'geoPrecision' => $geo?->geo_precision,
                'pane' => $geo?->map_pane,
            ];
        }

        $sortedBySales = collect($periodOutlets)->sortByDesc('net')->values();
        $sortedByGrowth = collect($rankingRows)->sortByDesc('growth');

        $sameStoreLine = $this->sameStoreGrowthLine($filters, $sssgComparableOutletIds, $currentRange, $previousRange, $sameStoreInterval);

        return [
            'sameStoreGrowth' => $sameStore['growth'],
            'sameStoreGrowthSparkline' => $sameStoreLine['series'],
            'sameStoreGrowthInterval' => $sameStoreLine['interval'],
            'sameStoreNet' => $sameStoreLine['net'],
            'sameStoreEligibleOutletCount' => $sssgEligibleOutletIds->count(),
            'sameStoreComparableOutletCount' => $sssgComparableOutletIds->count(),
            'brandMarginPct' => $networkGross > 0
                ? (($networkGross - $networkIdealFood) / $networkGross) * 100
                : null,
            'outlets' => $sortedBySales->all(),
            'topPerformers' => $sortedByGrowth->take(self::TOP_LOW_LIMIT)->values()->all(),
            'lowPerformers' => $sortedByGrowth->sortBy('growth')->take(self::TOP_LOW_LIMIT)->values()->all(),
        ];
    }

    /**
     * Same-store growth alone, as outletPerformance() works it out (against
     * the filters' comparison), without the outlets' rows: for the
     * comparison period's own, which the KPI card's change in points moves
     * from. Null with no comparison.
     */
    public function sameStoreGrowth(DashboardFilters $filters): ?float
    {
        $currentRange = $filters->dateRange();
        $previousRange = $filters->previousDateRange();

        if ($currentRange === null || $previousRange === null) {
            return null;
        }

        [$currentRange, $previousRange] = $this->monthlyMtdTruncatedRanges($filters, $currentRange, $previousRange);

        return self::sameStore(
            $this->outletTotals($filters, $currentRange),
            $this->outletTotals($filters, $previousRange),
            $this->sssgEligibleOutletIds($filters, $currentRange, $previousRange),
        )['growth'];
    }

    /**
     * Same-store growth: the change in net sales over the eligible outlets that
     * sold in both periods. Null, not 0%, when none did: growth on a zero base
     * is undefined.
     *
     * @param  Collection<string, object{net: float}>  $current
     * @param  Collection<string, object{net: float}>  $previous
     * @param  Collection<int, string>  $eligible
     * @return array{growth: float|null, outletIds: Collection<int, string>}
     */
    private static function sameStore(Collection $current, Collection $previous, Collection $eligible): array
    {
        $counted = $current->filter(fn (object $cur, string|int $outletId) => $eligible->contains($outletId)
            && (float) ($previous->get($outletId)->net ?? 0) > 0);

        return [
            'growth' => self::growth($counted, $previous->intersectByKeys($counted)),
            'outletIds' => $counted->keys()->map(fn (string|int $outletId) => (string) $outletId)->values(),
        ];
    }

    /**
     * The change in net sales from the previous totals to the current ones;
     * null on a zero base.
     *
     * @param  Collection<string, object{net: float}>  $current
     * @param  Collection<string, object{net: float}>  $previous
     */
    private static function growth(Collection $current, Collection $previous): ?float
    {
        $before = (float) $previous->sum(fn (object $row) => (float) $row->net);

        return $before > 0
            ? (((float) $current->sum(fn (object $row) => (float) $row->net) - $before) / $before) * 100
            : null;
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $currentRange
     * @param  array{start: Carbon, end: Carbon}  $previousRange
     * @return array{
     *     0: array{start: Carbon, end: Carbon},
     *     1: array{start: Carbon, end: Carbon},
     * }
     */
    private function monthlyMtdTruncatedRanges(
        DashboardFilters $filters,
        array $currentRange,
        array $previousRange,
    ): array {
        if ($filters->period !== 'monthly') {
            return [$currentRange, $previousRange];
        }

        $lastBusinessDate = $this->martQuery
            ->builder(Mart::DailySales, $filters, DateWindow::fromRange($currentRange))
            ->max('business_date');

        if ($lastBusinessDate === null) {
            return [$currentRange, $previousRange];
        }

        $lastDay = Carbon::parse($lastBusinessDate)->day;
        $currentStart = $currentRange['start']->copy()->startOfDay();
        $previousStart = $previousRange['start']->copy()->startOfDay();

        // A month with sales on its last day is complete: against the whole
        // compared month, not one cut at the same day (June's 30th would
        // leave out 31 May).
        if ($lastDay >= $currentStart->daysInMonth) {
            return [$currentRange, $previousRange];
        }

        $currentEnd = $currentStart->copy()->day($lastDay)->endOfDay();

        // A compared calendar month is cut at the same day of the month; one
        // matched by day of week (weeks back) loses the same number of days.
        $previousEnd = Compare::isWholeMonths($previousStart->toDateString(), $previousRange['end']->toDateString())
            ? $previousStart->copy()->day(min($lastDay, $previousStart->daysInMonth))->endOfDay()
            : $previousRange['end']->copy()->subDays((int) $currentEnd->diffInDays($currentRange['end'], true))->endOfDay();

        return [
            ['start' => $currentRange['start'], 'end' => $currentEnd],
            ['start' => $previousRange['start'], 'end' => $previousEnd],
        ];
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $currentRange
     * @return array{start: Carbon, end: Carbon}
     */
    private function monthlyMtdTruncatedCurrentRange(DashboardFilters $filters, array $currentRange): array
    {
        $lastBusinessDate = $this->martQuery
            ->builder(Mart::DailySales, $filters, DateWindow::fromRange($currentRange))
            ->max('business_date');

        if ($lastBusinessDate === null) {
            return $currentRange;
        }

        $lastDay = Carbon::parse($lastBusinessDate)->day;
        $currentStart = $currentRange['start']->copy()->startOfDay();
        $currentEndDay = min($lastDay, $currentStart->daysInMonth);

        return [
            'start' => $currentRange['start'],
            'end' => $currentStart->copy()->day($currentEndDay)->endOfDay(),
        ];
    }

    /**
     * Same-store growth through the period, one point a slice (hi-fi v1.2
     * Same-Store Growth Trend): by the interval rule, or `$interval` when one
     * was picked and the period offers it. Each slice's net sales from the
     * counted outlets against the matching slice of the comparison, lined up
     * as its days are (Day of Week or Exact Date). `net` carries both sides,
     * for the chart and its tooltip; `series` is the growth of each slice
     * the comparison has sales for, for a spark line.
     *
     * @param  Collection<int, string>  $comparableOutletIds
     * @param  array{start: Carbon, end: Carbon}  $currentRange
     * @param  array{start: Carbon, end: Carbon}|null  $previousRange
     * @return array{series: list<float>, interval: TrendInterval, net: MetricData}
     */
    private function sameStoreGrowthLine(
        DashboardFilters $filters,
        Collection $comparableOutletIds,
        array $currentRange,
        ?array $previousRange,
        ?TrendInterval $interval,
    ): array {
        $scoped = $filters->withDateRange($currentRange);
        $scoped = $previousRange === null ? $scoped : $scoped->comparedBy(DashboardFilters::COMPARE_CUSTOM, [
            $previousRange['start']->toDateString(),
            $previousRange['end']->toDateString(),
        ]);
        // Offered by the whole period, as the dropdown lists them, though a
        // month still open draws only to its last day with sales.
        $period = $filters->dateRange() ?? $currentRange;
        $offered = TrendInterval::offeredFor($period['start'], $period['end']);
        $points = $interval !== null && in_array($interval, $offered, true)
            ? $this->trendSeries->pointsBy($scoped, $interval, Mart::DailySales)
            : $this->trendSeries->points($scoped, Mart::DailySales);

        if ($previousRange === null || $comparableOutletIds->isEmpty()) {
            return ['series' => [], 'interval' => $points->interval, 'net' => MetricData::of(null, null, interval: $points->interval)];
        }

        $sums = $this->trendSeries->sums(
            $points,
            Mart::DailySales,
            $scoped,
            ['net' => 'COALESCE(SUM(net_sales), 0)'],
            fn (Builder $query) => $query->whereIn('outlet_id', $comparableOutletIds->all()),
        );
        $current = $sums['current']['net'];
        $before = $sums['previous']['net'] ?? [];
        $series = [];

        foreach ($points->period($current) as $index => $net) {
            $then = $before[$index] ?? 0.0;

            if ($then > 0) {
                $series[] = ($net / $then - 1) * 100;
            }
        }

        return [
            'series' => $series,
            'interval' => $points->interval,
            'net' => $points->metric(array_sum($current), array_sum($before), $current, $before),
        ];
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $dateRange
     * @return Collection<string, object{outlet_id: string, outlet_name: string, net: float, gross: float, orders: int}>
     */
    private function outletTotals(DashboardFilters $filters, array $dateRange): Collection
    {
        return $this->martQuery->grouped(
            Mart::DailySales,
            $filters,
            self::OUTLET_TOTAL_AGGREGATES,
            self::OUTLET_TOTAL_GROUP,
            'net',
            'desc',
            null,
            DateWindow::fromRange($dateRange),
        )->keyBy('outlet_id');
    }

    /**
     * Outlet Gross Margin (ADR-016): sales-mart gross_sales minus recipe Ideal Food Cost
     * on the menu-performance mart. recipeFoodCostPct uses that same menu ideal_food_cost.
     *
     * @param  array{start: Carbon, end: Carbon}  $dateRange
     * @return Collection<string, float>
     */
    private function outletIdealFoodCosts(DashboardFilters $filters, array $dateRange): Collection
    {
        return $this->martQuery
            ->builder(Mart::DailyMenu, $filters, DateWindow::fromRange($dateRange))
            ->selectRaw('outlet_id, SUM(ideal_food_cost) as ideal_food_cost')
            ->groupBy('outlet_id')
            ->get()
            ->mapWithKeys(function ($row) {
                if ($row->ideal_food_cost === null) {
                    return [];
                }

                return [(string) $row->outlet_id => (float) $row->ideal_food_cost];
            });
    }

    private const LEGACY_OPEN_DATE_ASSUMED_MATURE = '2020-01-01';

    /**
     * Same-store growth maturity: open by the start of the comparison, so
     * it traded through both it and the period, and not stopped before the
     * period's end.
     *
     * HH POS (mst_store) has no store open date; dim rows may be null until the
     * HH seed path in int_outlets_canonical lands. Treat null as
     * {@see self::LEGACY_OPEN_DATE_ASSUMED_MATURE} so same-store maturity can
     * still be evaluated.
     *
     * @param  array{start: Carbon, end: Carbon}  $currentRange
     * @param  array{start: Carbon, end: Carbon}  $previousRange
     * @return Collection<int, string>
     */
    private function sssgEligibleOutletIds(
        DashboardFilters $filters,
        array $currentRange,
        array $previousRange,
    ): Collection {
        $maturityCutoff = $previousRange['start']->min($currentRange['start'])->copy()->toDateString();
        $currentEnd = $currentRange['end']->copy()->toDateString();

        $query = $this->martQuery->builder(Mart::DimOutlet, $filters)
            ->whereRaw(
                'COALESCE(start_operation_date, ?) <= ?',
                [self::LEGACY_OPEN_DATE_ASSUMED_MATURE, $maturityCutoff],
            )
            ->where(function ($builder) use ($currentEnd) {
                $builder->whereNull('stop_operation_date')
                    ->orWhere('stop_operation_date', '>=', $currentEnd);
            });

        return $query->pluck('source_outlet_id');
    }

    /**
     * @param  Collection<int, string>  $sourceOutletIds
     * @return Collection<string, DimOutletGeo>
     */
    private function outletGeoBySourceId(DashboardFilters $filters, Collection $sourceOutletIds): Collection
    {
        if ($sourceOutletIds->isEmpty()) {
            return collect();
        }

        $query = $this->martQuery->builder(Mart::DimOutletGeo, $filters)
            ->whereIn('source_outlet_id', $sourceOutletIds->all())
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        return $query->get([
            'source_outlet_id',
            'latitude',
            'longitude',
            'geo_precision',
            'map_pane',
        ])->keyBy(fn (DimOutletGeo $geo) => (string) $geo->source_outlet_id);
    }

    /**
     * @param  Collection<int, string>  $sourceOutletIds
     * @return Collection<string, string|null>
     */
    private function outletRegionBySourceId(DashboardFilters $filters, Collection $sourceOutletIds): Collection
    {
        if ($sourceOutletIds->isEmpty()) {
            return collect();
        }

        $query = $this->martQuery->builder(Mart::DimOutlet, $filters)
            ->whereIn('source_outlet_id', $sourceOutletIds->all());

        return $query
            ->get(['source_outlet_id', 'region_name'])
            ->mapWithKeys(fn (DimOutlet $outlet) => [
                (string) $outlet->source_outlet_id => filled($outlet->region_name)
                    ? (string) $outlet->region_name
                    : null,
            ]);
    }
}

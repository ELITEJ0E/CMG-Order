<?php

namespace App\Services\Menu;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\MetricTrendBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Backs the Menu Domain Page's Overview Tab. Also serves every other page's
 * "menu snapshot" needs — the top-level Dashboard Overview page
 * (topItemsByQuantity, plus the same summary/daily-series pair) and the
 * Sales Domain Page (salesMixTrend) — since those compute the same kind of
 * top-level Menu metric the Overview Tab itself shows, just for a different
 * caller. See ADR-017.
 */
class MenuOverviewQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /** @var array<string, array{expression: string, cast: 'int'|'float'}> */
    private const SUMMARY_METRICS = [
        'totalItems' => ['expression' => 'COUNT(DISTINCT product_id)', 'cast' => 'int'],
        'avgRevenuePerItem' => [
            'expression' => 'COALESCE(SUM(gross_amount), 0) / NULLIF(COUNT(DISTINCT product_id), 0)',
            'cast' => 'float',
        ],
        'grossSales' => ['expression' => 'COALESCE(SUM(gross_amount), 0)', 'cast' => 'float'],
        'idealFoodCost' => ['expression' => 'COALESCE(SUM(ideal_food_cost), 0)', 'cast' => 'float'],
    ];

    /** @var array<string, string> */
    private const PRODUCT_RANK_AGGREGATES = [
        'gross_amount' => 'SUM(gross_amount)',
        'quantity' => 'SUM(quantity)',
    ];

    /** @var array<int, string> */
    private const PRODUCT_RANK_GROUP = ['product_id', 'product_name'];

    /** @var array<string, 'asc'|'desc'> */
    private const PRODUCT_RANKS = [
        'bestSeller' => 'desc',
        'lowestPerformer' => 'asc',
    ];

    /**
     * @return array{
     *     totalItems: int,
     *     avgRevenuePerItem: float,
     *     grossSales: float,
     *     recipeFoodCost: float,
     *     idealFoodCost: float,
     *     grossProfit: float,
     *     grossMarginPct: float,
     *     recipeFoodCostPct: float,
     *     idealFoodCostPct: float,
     *     bestSellerName: string,
     *     bestSellerGross: float,
     *     bestSellerQuantity: int,
     *     lowestPerformerName: string,
     *     lowestPerformerGross: float,
     *     lowestPerformerQuantity: int,
     *     trends?: array{
     *         grossSales: array{previousValue: float|null, contextKind: string},
     *         grossProfit: array{previousValue: float|null, contextKind: string},
     *         grossMarginPct: array{previousValue: float|null, contextKind: string},
     *         recipeFoodCostPct: array{previousValue: float|null, contextKind: string},
     *     },
     * }
     */
    public function summary(DashboardFilters $filters): array
    {
        $summary = $this->buildSummary($filters);
        $comparison = $filters->comparison();

        if ($comparison === null) {
            $summary['trends'] = [
                'grossSales' => MetricTrendBuilder::empty(),
                'grossProfit' => MetricTrendBuilder::empty(),
                'grossMarginPct' => MetricTrendBuilder::empty(),
                'recipeFoodCostPct' => MetricTrendBuilder::empty(),
            ];

            return $summary;
        }

        $previous = $this->buildSummary($comparison);
        $summary['trends'] = [
            'grossSales' => MetricTrendBuilder::buildCurrencyTrend($previous['grossSales']),
            'grossProfit' => MetricTrendBuilder::buildCurrencyTrend($previous['grossProfit']),
            'grossMarginPct' => MetricTrendBuilder::buildPercentagePointTrend($previous['grossMarginPct']),
            'recipeFoodCostPct' => MetricTrendBuilder::buildPercentagePointTrend($previous['recipeFoodCostPct']),
        ];

        return $summary;
    }

    /**
     * @return array{
     *     totalItems: int,
     *     avgRevenuePerItem: float,
     *     grossSales: float,
     *     recipeFoodCost: float,
     *     idealFoodCost: float,
     *     grossProfit: float,
     *     grossMarginPct: float,
     *     recipeFoodCostPct: float,
     *     idealFoodCostPct: float,
     *     bestSellerName: string,
     *     bestSellerGross: float,
     *     bestSellerQuantity: int,
     *     lowestPerformerName: string,
     *     lowestPerformerGross: float,
     *     lowestPerformerQuantity: int,
     * }
     */
    private function buildSummary(DashboardFilters $filters): array
    {
        $summary = $this->martQuery->aggregate(MartFamily::Menu, $filters, self::SUMMARY_METRICS);
        $profit = $this->profitFromSales(
            $this->scopedSum(MartFamily::Sales, $filters, 'COALESCE(SUM(gross_sales), 0)'),
            (float) $summary['idealFoodCost'],
        );

        $summary['recipeFoodCost'] = $profit['recipeFoodCost'];
        $summary['grossProfit'] = $profit['grossProfit'];
        $summary['grossMarginPct'] = $profit['grossMarginPct'];
        $summary['recipeFoodCostPct'] = $profit['recipeFoodCostPct'];
        $summary['idealFoodCostPct'] = $summary['recipeFoodCostPct'];

        foreach (self::PRODUCT_RANKS as $prefix => $direction) {
            $rank = $this->productRank($filters, $direction);
            $summary["{$prefix}Name"] = $rank['name'];
            $summary["{$prefix}Gross"] = $rank['gross'];
            $summary["{$prefix}Quantity"] = $rank['quantity'];
        }

        return $summary;
    }

    /**
     * Gross profit for the scope without the summary's rankings: gross sales
     * less the recipe cost of the items sold, and both as a share of sales.
     *
     * @return array{grossSales: float, recipeFoodCost: float, grossProfit: float, grossMarginPct: float, recipeFoodCostPct: float}
     */
    public function profit(DashboardFilters $filters): array
    {
        return $this->profitFromSales(
            $this->scopedSum(MartFamily::Sales, $filters, 'COALESCE(SUM(gross_sales), 0)'),
            $this->scopedSum(MartFamily::Menu, $filters, 'COALESCE(SUM(ideal_food_cost), 0)'),
        );
    }

    /**
     * Both sides follow the channel/order-type filters: the menu marts carry
     * each channel's quantities, and recipe unit cost is channel-independent.
     *
     * @return array{grossSales: float, recipeFoodCost: float, grossProfit: float, grossMarginPct: float, recipeFoodCostPct: float}
     */
    private function profitFromSales(float $grossSales, float $recipeFoodCost): array
    {
        $grossProfit = $grossSales - $recipeFoodCost;

        return [
            'grossSales' => $grossSales,
            'recipeFoodCost' => $recipeFoodCost,
            'grossProfit' => $grossProfit,
            'grossMarginPct' => $this->percentageOfSales($grossProfit, $grossSales),
            'recipeFoodCostPct' => $this->percentageOfSales($recipeFoodCost, $grossSales),
        ];
    }

    /**
     * Menu-item gross sales by day from the daily menu mart (same source as
     * summary grossSales). Monthly period returns day-of-month keys ("1".."N")
     * through the last day with data.
     *
     * @return array<string, float>|list<float>
     */
    public function dailyGrossSales(DashboardFilters $filters): array
    {
        $salesByDate = $this->dailyMetricByDate(
            Mart::DailyMenu,
            $filters,
            'COALESCE(SUM(gross_amount), 0)',
        );

        if ($salesByDate->isEmpty()) {
            return [];
        }

        if ($filters->usesMonthlyMart()) {
            return $this->dayKeyedSeriesFromDates($salesByDate);
        }

        return $salesByDate->values()->all();
    }

    /**
     * Outlet Gross Profit by day: daily gross sales minus daily Ideal Food Cost.
     * Monthly period returns day-of-month keys ("1".."N") through the last day with data.
     *
     * @return array<string, float>|list<float>
     */
    public function dailyGrossProfit(DashboardFilters $filters): array
    {
        $salesByDate = $this->dailyMetricByDate(
            Mart::DailySales,
            $filters,
            'COALESCE(SUM(gross_sales), 0)',
        );
        $idealFoodCostByDate = $this->dailyMetricByDate(
            Mart::DailyMenu,
            $filters,
            'COALESCE(SUM(ideal_food_cost), 0)',
        );

        $dates = $salesByDate->keys()
            ->merge($idealFoodCostByDate->keys())
            ->unique()
            ->sort()
            ->values();

        if ($dates->isEmpty()) {
            return [];
        }

        $profitByDate = $dates->mapWithKeys(function (string $date) use ($salesByDate, $idealFoodCostByDate) {
            return [
                $date => (float) ($salesByDate->get($date) ?? 0) - (float) ($idealFoodCostByDate->get($date) ?? 0),
            ];
        });

        if ($filters->usesMonthlyMart()) {
            return $this->dayKeyedSeriesFromDates($profitByDate);
        }

        return $profitByDate->values()->all();
    }

    /**
     * Ideal Food Cost % by day: daily Ideal Food Cost over daily gross sales.
     * Monthly period returns day-of-month keys ("1".."N") through the last day with data.
     *
     * @return array<string, float>|list<float>
     */
    public function dailyFoodCostPct(DashboardFilters $filters): array
    {
        $salesByDate = $this->dailyMetricByDate(
            Mart::DailySales,
            $filters,
            'COALESCE(SUM(gross_sales), 0)',
        );
        $idealFoodCostByDate = $this->dailyMetricByDate(
            Mart::DailyMenu,
            $filters,
            'COALESCE(SUM(ideal_food_cost), 0)',
        );

        $dates = $salesByDate->keys()
            ->merge($idealFoodCostByDate->keys())
            ->unique()
            ->sort()
            ->values();

        if ($dates->isEmpty()) {
            return [];
        }

        $pctByDate = $dates->mapWithKeys(function (string $date) use ($salesByDate, $idealFoodCostByDate) {
            $gross = (float) ($salesByDate->get($date) ?? 0);
            $ideal = (float) ($idealFoodCostByDate->get($date) ?? 0);

            return [
                $date => $this->percentageOfSales($ideal, $gross),
            ];
        });

        if ($filters->usesMonthlyMart()) {
            return $this->dayKeyedSeriesFromDates($pctByDate);
        }

        return $pctByDate->values()->all();
    }

    /**
     * @return array{name: string, gross: float, quantity: int}
     */
    private function productRank(DashboardFilters $filters, string $direction): array
    {
        $row = $this->martQuery->groupedFirst(
            MartFamily::Menu,
            $filters,
            self::PRODUCT_RANK_AGGREGATES,
            self::PRODUCT_RANK_GROUP,
            'gross_amount',
            $direction,
        );

        if ($row === null) {
            return [
                'name' => '—',
                'gross' => 0.0,
                'quantity' => 0,
            ];
        }

        return [
            'name' => $row->product_name,
            'gross' => (float) $row->gross_amount,
            'quantity' => (int) $row->quantity,
        ];
    }

    /**
     * Sums an expression over a whole filter-scoped mart family.
     */
    private function scopedSum(MartFamily $family, DashboardFilters $filters, string $expression): float
    {
        $row = $this->martQuery
            ->builder($family, $filters)
            ->selectRaw("{$expression} as value")
            ->first();

        return (float) ($row?->value ?? 0);
    }

    /**
     * dailyGrossSales() / dailyGrossProfit() are always daily regardless of
     * $filters->period, so this takes a concrete Mart rather than a MartFamily.
     *
     * @return Collection<string, float>
     */
    private function dailyMetricByDate(
        Mart $mart,
        DashboardFilters $filters,
        string $expression,
    ): Collection {
        return $this->martQuery
            ->builder($mart, $filters)
            ->selectRaw("business_date, {$expression} as value")
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->get()
            ->mapWithKeys(function ($row) {
                $date = $row->business_date instanceof Carbon
                    ? $row->business_date->toDateString()
                    : Carbon::parse($row->business_date)->toDateString();

                return [$date => (float) $row->value];
            });
    }

    /**
     * @param  Collection<string, float>  $valuesByDate
     * @return array<string, float>
     */
    private function dayKeyedSeriesFromDates(Collection $valuesByDate): array
    {
        $byDay = $valuesByDate->mapWithKeys(
            fn (float $value, string $date) => [(string) Carbon::parse($date)->day => $value],
        );

        $lastDay = $byDay->keys()->map(fn ($day) => (int) $day)->max();

        if ($lastDay === null) {
            return [];
        }

        $series = [];
        for ($day = 1; $day <= $lastDay; $day++) {
            $series[(string) $day] = (float) ($byDay->get((string) $day) ?? 0);
        }

        return $series;
    }

    private function percentageOfSales(float $numerator, float $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }

        return round(($numerator / $denominator) * 100, 2);
    }

    /**
     * @return list<array{rank: int, name: string, category: string, quantity: int, gross: float, marginPct: float}>
     */
    public function topItemsByQuantity(DashboardFilters $filters, int $limit = 10): array
    {
        return $this->rankedItems($filters, 'quantity', 'desc', $limit);
    }

    /**
     * @return list<array{rank: int, name: string, category: string, quantity: int, gross: float, marginPct: float}>
     */
    public function topItemsByGross(DashboardFilters $filters, int $limit = 5): array
    {
        return $this->rankedItems($filters, 'gross_amount', 'desc', $limit);
    }

    /**
     * @return list<array{rank: int, name: string, category: string, quantity: int, gross: float, marginPct: float}>
     */
    public function lowestMarginItems(DashboardFilters $filters, int $limit = 10): array
    {
        return $this->rankedItems($filters, 'gross_margin_pct', 'asc', $limit, withMarginDelta: true);
    }

    /**
     * Shortlist of recently-launched items for the Menu Overview trio row
     * ('new-items' panel, alongside topItemsByGross/lowestMarginItems). Rows
     * come pre-filtered by mart_daily/monthly_new_item_performance to
     * products whose first_sale_date — MIN(business_date) across
     * fct_order_items for that product, a proxy for launch date since no
     * genuine one exists in this pipeline — falls within 90 days of the
     * row's business_date. See that dbt model's header comment for the full
     * reasoning. first_sale_date rides along per row (functionally
     * dependent on product_id, like product_name/category_name) so the UI
     * can show how new each item is.
     *
     * @return list<array{rank: int, productId: string, name: string, category: string, quantity: int, gross: float, marginPct: float, firstSaleDate: string, daysSinceFirstSale: int}>
     */
    public function newItemPerformance(DashboardFilters $filters, int $limit = 10): array
    {
        $aggregates = [
            'gross_amount' => 'SUM(gross_amount)',
            'quantity' => 'SUM(quantity)',
            'gross_margin_pct' => 'CASE WHEN SUM(gross_amount) > 0 THEN SUM(gross_profit) / SUM(gross_amount) * 100 ELSE 0 END',
        ];

        $groupBy = ['product_id', 'product_name', 'category_name', 'first_sale_date'];

        $rows = $this->martQuery->grouped(MartFamily::MenuNewItems, $filters, $aggregates, $groupBy, 'gross_amount', 'desc');

        $reference = $filters->dateRange()['end'] ?? Carbon::now();

        return $rows
            ->values()
            ->map(function ($row) use ($reference) {
                $firstSaleDate = Carbon::parse($row->first_sale_date)->startOfDay();

                return [
                    'productId' => (string) $row->product_id,
                    'name' => (string) $row->product_name,
                    'category' => (string) $row->category_name,
                    'quantity' => (int) $row->quantity,
                    'gross' => (float) $row->gross_amount,
                    'marginPct' => (float) $row->gross_margin_pct,
                    'firstSaleDate' => $firstSaleDate->toDateString(),
                    'daysSinceFirstSale' => max(0, (int) $firstSaleDate->diffInDays($reference->copy()->startOfDay())),
                ];
            })
            ->filter(fn (array $row) => $row['daysSinceFirstSale'] <= 30)
            ->take($limit)
            ->values()
            ->map(fn (array $row, int $index) => ['rank' => $index + 1, ...$row])
            ->all();
    }

    /** @var list<string> */
    private const ITEM_CLASS_ORDER = ['Food', 'Beverage', 'Dessert', 'Merchandise', 'Other'];

    /**
     * Sales mix stacked-area as a share of daily menu gross.
     *
     * HH: when mart rows carry item_class (from seed_eios_hh_item_classes via
     * dim_products), series are those classes — Food / Beverage / Dessert /
     * Merchandise — with unmapped items in Other. MK and any tenant with no
     * mapped classes keep the fallback: top 4 category_name values by gross,
     * remainder Other. Always the daily mart so the area has more than one
     * point. Share is of menu gross, not a separately computed net-sales figure.
     *
     * Only consumed by the Sales Domain Page's salesMixArea panel today —
     * kept here rather than a Sales-namespaced class because it computes a
     * Menu-mart metric; naming follows what's computed, not who calls it.
     *
     * @return array{series: list<array{key: string, label: string, color: string}>, points: list<array{label: string, values: array<string, float>}>}
     */
    public function salesMixTrend(DashboardFilters $filters): array
    {
        if ($this->hasMappedItemClass($filters)) {
            return $this->itemClassShareTrend($filters);
        }

        return $this->topCategoryShareTrend($filters);
    }

    private function hasMappedItemClass(DashboardFilters $filters): bool
    {
        return $this->martQuery
            ->builder(Mart::DailyMenu, $filters)
            ->whereNotNull('item_class')
            ->where('item_class', '!=', '')
            ->exists();
    }

    /**
     * @return array{series: list<array{key: string, label: string, color: string, gross: float}>, points: list<array{label: string, values: array<string, float>}>}
     */
    private function itemClassShareTrend(DashboardFilters $filters): array
    {
        $aggregates = [
            'gross_amount' => 'COALESCE(SUM(gross_amount), 0)',
        ];

        $totals = $this->martQuery->grouped(
            Mart::DailyMenu,
            $filters,
            $aggregates,
            ['item_class'],
            'gross_amount',
            'desc',
        );

        $labels = $totals
            ->map(fn ($row) => $this->itemClassLabel($row->item_class ?? null))
            ->unique()
            ->values()
            ->all();

        $ordered = [];
        foreach (self::ITEM_CLASS_ORDER as $name) {
            if (in_array($name, $labels, true)) {
                $ordered[] = $name;
            }
        }
        $unexpected = array_values(array_diff($labels, self::ITEM_CLASS_ORDER));
        sort($unexpected);
        $ordered = array_merge($ordered, $unexpected);

        $grossByLabel = [];
        foreach ($totals as $row) {
            $label = $this->itemClassLabel($row->item_class ?? null);
            $grossByLabel[$label] = ($grossByLabel[$label] ?? 0.0) + (float) $row->gross_amount;
        }

        $namedKeys = [];
        $series = [];
        foreach ($ordered as $index => $name) {
            $key = strtolower($name);
            $namedKeys[$name] = $key;
            $series[] = [
                'key' => $key,
                'label' => $name,
                'color' => $this->mixColor($index),
                'gross' => $grossByLabel[$name] ?? 0.0,
            ];
        }

        $daily = $this->martQuery->grouped(
            Mart::DailyMenu,
            $filters,
            $aggregates,
            ['business_date', 'item_class'],
            'business_date',
            'asc',
        );

        return $this->sharePointsFromDaily($daily, $namedKeys, $series, fn ($row) => $this->itemClassLabel($row->item_class ?? null));
    }

    /**
     * @return array{series: list<array{key: string, label: string, color: string, gross: float}>, points: list<array{label: string, values: array<string, float>}>}
     */
    private function topCategoryShareTrend(DashboardFilters $filters): array
    {
        $aggregates = [
            'gross_amount' => 'COALESCE(SUM(gross_amount), 0)',
        ];

        $totals = $this->martQuery->grouped(
            Mart::DailyMenu,
            $filters,
            $aggregates,
            ['category_name'],
            'gross_amount',
            'desc',
        );

        if ($totals->isEmpty()) {
            return ['series' => [], 'points' => []];
        }

        $topCategories = $totals->take(4)->values();
        $otherGross = $totals->skip(4)->sum(fn ($row) => (float) $row->gross_amount);

        $namedKeys = [];
        $series = [];
        foreach ($topCategories as $index => $row) {
            $name = (string) $row->category_name;
            $key = 'cat-'.$index;
            $namedKeys[$name] = $key;
            $series[] = [
                'key' => $key,
                'label' => $name,
                'color' => $this->mixColor($index),
                'gross' => (float) $row->gross_amount,
            ];
        }

        $hasOther = $totals->count() > 4;
        if ($hasOther) {
            $series[] = [
                'key' => 'other',
                'label' => 'Other',
                'color' => $this->mixColor(count($namedKeys)),
                'gross' => $otherGross,
            ];
        }

        $daily = $this->martQuery->grouped(
            Mart::DailyMenu,
            $filters,
            $aggregates,
            ['business_date', 'category_name'],
            'business_date',
            'asc',
        );

        return $this->sharePointsFromDaily(
            $daily,
            $namedKeys,
            $series,
            fn ($row) => (string) $row->category_name,
            dropUnmappedOther: ! $hasOther,
        );
    }

    private function itemClassLabel(mixed $value): string
    {
        $label = trim((string) $value);

        return $label === '' ? 'Other' : $label;
    }

    private function mixColor(int $index): string
    {
        $colors = [
            'var(--chart-1)',
            'var(--chart-2)',
            'var(--chart-3)',
            'var(--chart-4)',
            'var(--chart-5)',
        ];

        return $colors[$index % count($colors)];
    }

    /**
     * @param  Collection<int, object>  $daily
     * @param  array<string, string>  $namedKeys
     * @param  list<array{key: string, label: string, color: string, gross?: float}>  $series
     * @param  callable(object): string  $labelOf
     * @return array{series: list<array{key: string, label: string, color: string, gross?: float}>, points: list<array{label: string, values: array<string, float>}>}
     */
    private function sharePointsFromDaily(
        Collection $daily,
        array $namedKeys,
        array $series,
        callable $labelOf,
        bool $dropUnmappedOther = false,
    ): array {
        if ($series === []) {
            return ['series' => [], 'points' => []];
        }

        $byDate = [];
        foreach ($daily as $row) {
            $date = $row->business_date instanceof Carbon
                ? $row->business_date->toDateString()
                : Carbon::parse($row->business_date)->toDateString();
            $key = $namedKeys[$labelOf($row)] ?? 'other';
            if ($key === 'other' && $dropUnmappedOther) {
                continue;
            }
            $byDate[$date][$key] = ($byDate[$date][$key] ?? 0) + (float) $row->gross_amount;
        }

        ksort($byDate);

        $seriesKeys = array_column($series, 'key');
        $points = [];
        foreach ($byDate as $date => $amounts) {
            $total = array_sum($amounts);
            if ($total <= 0) {
                continue;
            }

            $values = [];
            foreach ($seriesKeys as $key) {
                $values[$key] = ($amounts[$key] ?? 0.0) / $total;
            }

            $points[] = [
                'label' => Carbon::parse($date)->format('j M'),
                'values' => $values,
            ];
        }

        return ['series' => $series, 'points' => $points];
    }

    /**
     * @return list<array{rank: int, name: string, category: string, quantity: int, gross: float, marginPct: float}>
     */
    private function rankedItems(
        DashboardFilters $filters,
        string $orderBy,
        string $direction,
        int $limit,
        bool $withMarginDelta = false,
    ): array {
        $aggregates = [
            'gross_amount' => 'SUM(gross_amount)',
            'quantity' => 'SUM(quantity)',
            'gross_margin_pct' => 'CASE WHEN SUM(gross_amount) > 0 THEN SUM(gross_profit) / SUM(gross_amount) * 100 ELSE 0 END',
        ];

        $groupBy = ['product_id', 'product_name', 'category_name'];

        $rows = $this->martQuery->grouped(MartFamily::Menu, $filters, $aggregates, $groupBy, $orderBy, $direction, $limit);

        $previousMargins = $withMarginDelta
            ? $this->previousMarginPctByProduct($filters, $rows->pluck('product_id')->map(fn ($id) => (string) $id)->all())
            : [];

        return $rows
            ->values()
            ->map(function ($row, int $index) use ($previousMargins, $withMarginDelta) {
                $marginPct = (float) $row->gross_margin_pct;
                $productId = (string) $row->product_id;
                $prevMargin = $previousMargins[$productId] ?? null;

                return [
                    'rank' => $index + 1,
                    'productId' => $productId,
                    'name' => (string) $row->product_name,
                    'category' => (string) $row->category_name,
                    'quantity' => (int) $row->quantity,
                    'gross' => (float) $row->gross_amount,
                    'marginPct' => $marginPct,
                    'marginDeltaPp' => $withMarginDelta
                        ? MenuMarginHelper::marginDeltaPp($marginPct, $prevMargin)
                        : null,
                ];
            })
            ->all();
    }

    /**
     * @param  list<string>  $productIds
     * @return array<string, float>
     */
    private function previousMarginPctByProduct(DashboardFilters $filters, array $productIds): array
    {
        $previousFilters = $filters->comparison();

        if ($previousFilters === null || $productIds === []) {
            return [];
        }

        $aggregates = [
            'gross_amount' => 'COALESCE(SUM(gross_amount), 0)',
            'gross_profit' => 'COALESCE(SUM(gross_profit), 0)',
        ];

        $rows = $this->martQuery->grouped(
            MartFamily::Menu,
            $previousFilters,
            $aggregates,
            ['product_id'],
            'gross_amount',
            'desc',
        );

        return $rows
            ->filter(fn ($row) => in_array((string) $row->product_id, $productIds, true))
            ->mapWithKeys(function ($row) {
                $margin = MenuMarginHelper::marginPct((float) $row->gross_amount, (float) $row->gross_profit);

                return $margin !== null ? [(string) $row->product_id => $margin] : [];
            })
            ->all();
    }
}

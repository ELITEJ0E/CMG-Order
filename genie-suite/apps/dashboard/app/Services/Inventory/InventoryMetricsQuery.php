<?php

namespace App\Services\Inventory;

use App\Data\Inventory\InventoryOverviewData;
use App\Data\Shared\DimensionBreakdownData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Support\Collection;

/**
 * Inventory dashboard — sourced from mart_daily_inventory_items (MK/eios
 * only; no eios_hh inventory source exists anywhere in this pipeline).
 * ending_quantity/ending_value are a point-in-time BALANCE snapshot, not a
 * flow, so every "current state" method here reads the LATEST business_date
 * within the selected filter window, never SUMs across days.
 * wastage_value/food_cost ARE flows and are summed across the window.
 */
class InventoryMetricsQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * Latest business_date with a row inside the selected filter window, or
     * null when the mart has no data for this tenant/period (e.g. an
     * eios_hh tenant, which has no inventory source at all).
     */
    private function latestBusinessDate(DashboardFilters $filters): ?string
    {
        $latest = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)->max('business_date');

        return $latest !== null ? (string) $latest : null;
    }

    public function overview(DashboardFilters $filters): InventoryOverviewData
    {
        $latest = $this->latestBusinessDate($filters);

        if ($latest === null) {
            return new InventoryOverviewData(totalValue: 0.0, stockOnHand: 0.0, outOfStockCount: 0);
        }

        $row = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->where('business_date', $latest)
            ->selectRaw('COALESCE(SUM(ending_value), 0) as total_value, COALESCE(SUM(ending_quantity), 0) as stock_on_hand, COUNT(*) FILTER (WHERE ending_quantity = 0) as out_of_stock_count')
            ->first();

        return new InventoryOverviewData(
            totalValue: (float) ($row->total_value ?? 0),
            stockOnHand: (float) ($row->stock_on_hand ?? 0),
            outOfStockCount: (int) ($row->out_of_stock_count ?? 0),
        );
    }

    /**
     * Inventory value by category (Inventory > Overview "value-category"
     * panel), shaped as a DimensionBreakdownRow-style list to reuse
     * SalesByChannelPanel.vue — netSales is ending_value, orders is item
     * count (not a real "orders" concept here, same generic-column reuse
     * TierBreakdownRow already makes for tier net sales). category_name is
     * the raw source_category_id (no name-lookup table exists — see the
     * dbt model's header).
     *
     * @return list<DimensionBreakdownData>
     */
    public function byCategory(DashboardFilters $filters): array
    {
        $latest = $this->latestBusinessDate($filters);

        if ($latest === null) {
            return [];
        }

        $rows = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->where('business_date', $latest)
            ->selectRaw('category_name, COALESCE(SUM(ending_value), 0) as value, COUNT(*) as item_count')
            ->groupBy('category_name')
            ->orderByDesc('value')
            ->get();

        $totalValue = $rows->sum(fn ($row) => (float) $row->value);

        return $rows
            ->map(fn ($row) => new DimensionBreakdownData(
                dimensionKey: (string) $row->category_name,
                label: (string) $row->category_name,
                netSales: (float) $row->value,
                orders: (int) $row->item_count,
                sharePct: $totalValue > 0 ? ((float) $row->value / $totalValue) * 100 : 0.0,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<array{item: string, category: string, qty: float, value: float, status: string, statusTone: string}>
     */
    public function topStockItems(DashboardFilters $filters, int $limit = 10): array
    {
        $latest = $this->latestBusinessDate($filters);

        if ($latest === null) {
            return [];
        }

        $rows = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->where('business_date', $latest)
            ->orderByDesc('ending_value')
            ->limit($limit)
            ->get();

        return $this->formatStockRows($rows);
    }

    /**
     * @return list<array{item: string, category: string, qty: float, value: float, status: string, statusTone: string}>
     */
    public function outOfStockItems(DashboardFilters $filters, int $limit = 200): array
    {
        $latest = $this->latestBusinessDate($filters);

        if ($latest === null) {
            return [];
        }

        $rows = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->where('business_date', $latest)
            ->where('ending_quantity', 0)
            ->orderBy('item_name')
            ->limit($limit)
            ->get();

        return $this->formatStockRows($rows);
    }

    /**
     * @return list<array{item: string, category: string, qty: float, value: float, status: string, statusTone: string}>
     */
    public function allStockItems(DashboardFilters $filters, int $limit = 500): array
    {
        $latest = $this->latestBusinessDate($filters);

        if ($latest === null) {
            return [];
        }

        $rows = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->where('business_date', $latest)
            ->orderByDesc('ending_value')
            ->limit($limit)
            ->get();

        return $this->formatStockRows($rows);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{item: string, category: string, qty: float, value: float, status: string, statusTone: string}>
     */
    private function formatStockRows($rows): array
    {
        return $rows
            ->map(function ($row) {
                $inStock = (float) $row->ending_quantity > 0;

                return [
                    'item' => (string) $row->item_name,
                    'category' => (string) $row->category_name,
                    'qty' => round((float) $row->ending_quantity, 1),
                    'value' => round((float) $row->ending_value, 2),
                    'status' => $inStock ? 'In stock' : 'Out of stock',
                    'statusTone' => $inStock ? 'good' : 'bad',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Waste against stock held (Inventory > Health) — wastage value summed
     * across the selected period vs. the latest business_date's total
     * stock value.
     *
     * @return array{wasteValue: float, stockValue: float, wastePct: float}
     */
    public function waste(DashboardFilters $filters): array
    {
        $wasteValue = (float) ($this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->sum('wastage_value') ?? 0);

        $stockValue = $this->overview($filters)->totalValue;

        return [
            'wasteValue' => $wasteValue,
            'stockValue' => $stockValue,
            'wastePct' => $stockValue > 0 ? ($wasteValue / $stockValue) * 100 : 0.0,
        ];
    }

    /** @var array<string, array{expression: string, cast: 'int'|'float'}> */
    private const VALUE_TREND_METRICS = [
        'value' => ['expression' => 'COALESCE(SUM(ending_value), 0)', 'cast' => 'float'],
    ];

    /**
     * Inventory value trend (Inventory > Overview "value-trend" panel) —
     * stock value per business_date across the whole selected window,
     * unlike overview()'s totalValue which reads only the LATEST
     * business_date. ending_value is already ending_quantity * unit_price
     * (precomputed in mart_daily_inventory_items.sql), so this just sums
     * it per day. Uses MartQuery::series(), the shared day-series
     * extraction, since this needs one row per calendar day, not a
     * bucketed average.
     *
     * @return array{labels: list<string>, value: list<float>|array<string, float>}
     */
    public function valueTrend(DashboardFilters $filters): array
    {
        return $this->martQuery->series(Mart::DailyInventoryItems, $filters, self::VALUE_TREND_METRICS);
    }

    /**
     * Inventory turnover (Inventory > Overview) — cost of goods used
     * (fct_inventory_ending.food_cost, summed across the selected period)
     * divided by the average of each day's total stock value in that same
     * period. A turnover of 1.0 means the business used through its
     * average stock value once over the period.
     *
     * @return array{turnoverRatio: float, cogs: float, avgStockValue: float}
     */
    public function turnover(DashboardFilters $filters): array
    {
        $cogs = (float) ($this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->sum('food_cost') ?? 0);

        $dailyTotals = $this->martQuery->builder(Mart::DailyInventoryItems, $filters)
            ->selectRaw('business_date, SUM(ending_value) as day_value')
            ->groupBy('business_date')
            ->get();

        $avgStockValue = $dailyTotals->isNotEmpty()
            ? (float) $dailyTotals->avg(fn ($row) => (float) $row->day_value)
            : 0.0;

        return [
            'turnoverRatio' => $avgStockValue > 0 ? $cogs / $avgStockValue : 0.0,
            'cogs' => $cogs,
            'avgStockValue' => $avgStockValue,
        ];
    }
}

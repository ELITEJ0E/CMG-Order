<?php

namespace App\Services\Sales;

use App\Data\Sales\SalesMetricsSummaryData;
use App\Data\Shared\DimensionBreakdownData;
use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\MetricTrendBuilder;

class SalesMetricsQuery
{
    public function __construct(
        private readonly SalesOutletPerformanceQuery $outletPerformanceQuery,
        private readonly MartQuery $martQuery,
    ) {}

    /** @var array<string, array{expression: string, cast: 'int'|'float'}> */
    private const SUMMARY_METRICS = [
        'gross' => ['expression' => 'COALESCE(SUM(gross_sales), 0)', 'cast' => 'float'],
        'collected' => ['expression' => 'COALESCE(SUM(amount_collected), 0)', 'cast' => 'float'],
        'net' => ['expression' => 'COALESCE(SUM(net_sales), 0)', 'cast' => 'float'],
        'orders' => ['expression' => 'COALESCE(SUM(total_orders), 0)', 'cast' => 'int'],
        'discounts' => ['expression' => 'COALESCE(SUM(total_discounts), 0)', 'cast' => 'float'],
    ];

    public function summary(DashboardFilters $filters): SalesMetricsSummaryData
    {
        $metrics = $this->martQuery->aggregate(MartFamily::Sales, $filters, self::SUMMARY_METRICS);
        $current = [
            ...$metrics,
            'aov' => $metrics['orders'] > 0 ? $metrics['net'] / $metrics['orders'] : 0.0,
        ];

        $comparison = $filters->comparison();
        $previous = [
            'net' => 0.0,
            'aov' => 0.0,
            'orders' => 0,
        ];

        if ($comparison !== null) {
            $previousMetrics = $this->martQuery->aggregate(MartFamily::Sales, $comparison, self::SUMMARY_METRICS);
            $previous = [
                'net' => (float) $previousMetrics['net'],
                'aov' => $previousMetrics['orders'] > 0
                    ? $previousMetrics['net'] / $previousMetrics['orders']
                    : 0.0,
                'orders' => (int) $previousMetrics['orders'],
            ];
        }

        return new SalesMetricsSummaryData(
            gross: (float) $current['gross'],
            collected: (float) $current['collected'],
            net: (float) $current['net'],
            orders: (int) $current['orders'],
            aov: (float) $current['aov'],
            discounts: (float) $current['discounts'],
            trends: [
                'net' => MetricTrendBuilder::buildCurrencyTrend($previous['net']),
                'aov' => MetricTrendBuilder::buildCurrencyTrend($previous['aov']),
                'orders' => MetricTrendBuilder::buildCountTrend((float) $previous['orders']),
            ],
        );
    }

    /**
     * @return array{
     *     sameStoreGrowth: float|null,
     *     sameStoreGrowthSparkline: list<float>,
     *     sameStoreGrowthInterval: TrendInterval,
     *     sameStoreNet: MetricData,
     *     sameStoreComparableOutletCount: int,
     *     topPerformers: list<array{name: string, net: float, orders: int, growth: float, delta: float}>,
     *     lowPerformers: list<array{name: string, net: float, orders: int, growth: float, delta: float}>,
     * }
     */
    public function outletPerformance(DashboardFilters $filters, ?TrendInterval $sameStoreInterval = null): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->loadOutletPerformance($filters, $sameStoreInterval));
    }

    private function loadOutletPerformance(DashboardFilters $filters, ?TrendInterval $sameStoreInterval): array
    {
        return $this->outletPerformanceQuery->outletPerformance($filters, $sameStoreInterval);
    }

    /**
     * Same-store growth over any period, against its comparison (see
     * SalesOutletPerformanceQuery::sameStoreGrowth()): the comparison
     * period's own is what the KPI card's change in points moves from.
     */
    public function sameStoreGrowth(DashboardFilters $filters): ?float
    {
        return $this->outletPerformanceQuery->sameStoreGrowth($filters);
    }

    /**
     * @return list<DimensionBreakdownData>
     */
    public function salesByChannel(DashboardFilters $filters): array
    {
        $aggregates = [
            'net_sales' => 'COALESCE(SUM(net_sales), 0)',
            'total_orders' => 'COALESCE(SUM(total_orders), 0)',
        ];

        $rows = $this->martQuery->grouped(
            MartFamily::Sales,
            $filters,
            $aggregates,
            ['channel', 'channel_display'],
            'net_sales',
            'desc',
        );

        $totalNet = $rows->sum(fn ($row) => (float) $row->net_sales);

        return $rows
            ->map(function ($row) use ($totalNet) {
                $net = (float) $row->net_sales;
                $channel = (string) $row->channel;

                return new DimensionBreakdownData(
                    dimensionKey: $channel,
                    label: filled($row->channel_display ?? null)
                        ? (string) $row->channel_display
                        : $channel,
                    netSales: $net,
                    orders: (int) $row->total_orders,
                    sharePct: $totalNet > 0 ? ($net / $totalNet) * 100 : 0.0,
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<DimensionBreakdownData>
     */
    public function salesByOrderType(DashboardFilters $filters): array
    {
        $aggregates = [
            'net_sales' => 'COALESCE(SUM(net_sales), 0)',
            'total_orders' => 'COALESCE(SUM(total_orders), 0)',
        ];

        $rows = $this->martQuery->grouped(
            MartFamily::Sales,
            $filters,
            $aggregates,
            ['order_type', 'order_type_display'],
            'net_sales',
            'desc',
        );

        $totalNet = $rows->sum(fn ($row) => (float) $row->net_sales);

        return $rows
            ->map(function ($row) use ($totalNet) {
                $net = (float) $row->net_sales;
                $orderType = (string) $row->order_type;

                return new DimensionBreakdownData(
                    dimensionKey: $orderType,
                    label: filled($row->order_type_display ?? null)
                        ? (string) $row->order_type_display
                        : $orderType,
                    netSales: $net,
                    orders: (int) $row->total_orders,
                    sharePct: $totalNet > 0 ? ($net / $totalNet) * 100 : 0.0,
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<DimensionBreakdownData>
     */
    public function salesByPaymentMethod(DashboardFilters $filters): array
    {
        $aggregates = [
            'net_sales' => 'COALESCE(SUM(net_sales), 0)',
            'total_orders' => 'COALESCE(SUM(total_orders), 0)',
        ];

        $rows = $this->martQuery->grouped(
            MartFamily::SalesByPaymentMethod,
            $filters,
            $aggregates,
            ['payment_method'],
            'net_sales',
            'desc',
        );

        $totalNet = $rows->sum(fn ($row) => (float) $row->net_sales);

        return $rows
            ->map(function ($row) use ($totalNet) {
                $net = (float) $row->net_sales;
                $paymentMethod = (string) $row->payment_method;

                return new DimensionBreakdownData(
                    dimensionKey: $paymentMethod,
                    label: $paymentMethod,
                    netSales: $net,
                    orders: (int) $row->total_orders,
                    sharePct: $totalNet > 0 ? ($net / $totalNet) * 100 : 0.0,
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<DimensionBreakdownData>
     */
    public function salesByCustomerSegment(DashboardFilters $filters): array
    {
        $aggregates = [
            'net_sales' => 'COALESCE(SUM(net_sales), 0)',
            'total_orders' => 'COALESCE(SUM(total_orders), 0)',
        ];

        $rows = $this->martQuery->grouped(
            MartFamily::SalesByCustomerSegment,
            $filters,
            $aggregates,
            ['segment'],
            'net_sales',
            'desc',
        );

        $totalNet = $rows->sum(fn ($row) => (float) $row->net_sales);

        return $rows
            ->map(function ($row) use ($totalNet) {
                $net = (float) $row->net_sales;
                $segment = (string) $row->segment;

                return new DimensionBreakdownData(
                    dimensionKey: $segment,
                    label: ucfirst($segment),
                    netSales: $net,
                    orders: (int) $row->total_orders,
                    sharePct: $totalNet > 0 ? ($net / $totalNet) * 100 : 0.0,
                );
            })
            ->values()
            ->all();
    }
}

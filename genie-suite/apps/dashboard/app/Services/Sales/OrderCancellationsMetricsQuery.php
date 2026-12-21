<?php

namespace App\Services\Sales;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\Mart\SeriesShaper;
use App\Services\Dashboard\MetricTrendBuilder;
use Illuminate\Support\Carbon;

/**
 * Cancellation, refund and fulfilment rates are all order counts over the same
 * denominator — orders placed (completed + voided + cancelled + refunded) — so
 * the three always add up to 100%.
 */
class OrderCancellationsMetricsQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /** @var array<string, array{expression: string, cast: 'int'|'float'}> */
    private const SERIES_METRICS = [
        'amount' => ['expression' => 'COALESCE(SUM(cancel_refund_amount), 0)', 'cast' => 'float'],
        'orders' => ['expression' => 'COALESCE(SUM(cancel_refund_orders), 0)', 'cast' => 'int'],
        'voidedAndCancelledOrders' => [
            'expression' => "COALESCE(SUM(CASE WHEN order_status IN ('voided', 'cancelled') THEN cancel_refund_orders ELSE 0 END), 0)",
            'cast' => 'int',
        ],
        'refundedOrders' => [
            'expression' => "COALESCE(SUM(CASE WHEN order_status = 'refunded' THEN cancel_refund_orders ELSE 0 END), 0)",
            'cast' => 'int',
        ],
    ];

    /** @var array<string, array{expression: string, cast: 'int'|'float'}> */
    private const SUMMARY_METRICS = self::SERIES_METRICS;

    /**
     * Rates are computed in PHP from two marts, so only `cast` is read when
     * shaping (see dailyRates()).
     *
     * @var array<string, array{expression: string, cast: 'float'}>
     */
    private const RATE_SERIES_METRICS = [
        'cancellationRatePct' => ['expression' => '', 'cast' => 'float'],
        'refundRatePct' => ['expression' => '', 'cast' => 'float'],
        'fulfilmentRatePct' => ['expression' => '', 'cast' => 'float'],
    ];

    /**
     * @return array{
     *     amount: float,
     *     orders: int,
     *     voidedAndCancelledOrders: int,
     *     refundedOrders: int,
     *     cancellationRatePct: float,
     *     refundRatePct: float,
     *     fulfilmentRatePct: float,
     *     trends: array{
     *         amount: array{previousValue: float|null, contextKind: string},
     *         cancellationRatePct?: array{previousValue: float|null, contextKind: string},
     *         refundRatePct?: array{previousValue: float|null, contextKind: string},
     *         fulfilmentRatePct?: array{previousValue: float|null, contextKind: string},
     *     },
     * }
     */
    public function summary(
        DashboardFilters $filters,
        int $completedOrders,
        int $previousCompletedOrders = 0,
    ): array {
        $metrics = $this->martQuery->aggregate(Mart::DailyCancellations, $filters, self::SUMMARY_METRICS);

        $summary = [
            'amount' => (float) $metrics['amount'],
            'orders' => (int) $metrics['orders'],
            'voidedAndCancelledOrders' => (int) $metrics['voidedAndCancelledOrders'],
            'refundedOrders' => (int) $metrics['refundedOrders'],
            ...self::rates($completedOrders, $metrics),
        ];

        $comparison = $filters->comparison();

        if ($comparison !== null) {
            $previousMetrics = $this->martQuery->aggregate(Mart::DailyCancellations, $comparison, self::SUMMARY_METRICS);
            $previousRates = self::rates($previousCompletedOrders, $previousMetrics);

            $summary['trends'] = [
                'amount' => MetricTrendBuilder::buildCurrencyTrend(
                    (float) $previousMetrics['amount'],
                ),
                'cancellationRatePct' => MetricTrendBuilder::buildPercentagePointTrend(
                    $previousRates['cancellationRatePct'],
                ),
                'refundRatePct' => MetricTrendBuilder::buildPercentagePointTrend(
                    $previousRates['refundRatePct'],
                ),
                'fulfilmentRatePct' => MetricTrendBuilder::buildPercentagePointTrend(
                    $previousRates['fulfilmentRatePct'],
                ),
            ];
        } else {
            $summary['trends'] = [];
        }

        return $summary;
    }

    /**
     * Daily cancel/refund series keyed by day-of-month for monthly period.
     * The rate series are aligned by business date across the sales and
     * cancellations marts, so a day with sales but no cancellations reads 0%.
     *
     * @return array{
     *     labels: list<string>,
     *     amount: array<string, float>|list<float>,
     *     orders: array<string, int>|list<int>,
     *     voidedAndCancelledOrders: array<string, int>|list<int>,
     *     refundedOrders: array<string, int>|list<int>,
     *     cancellationRatePct: array<string, float>|list<float>,
     *     refundRatePct: array<string, float>|list<float>,
     *     fulfilmentRatePct: array<string, float>|list<float>,
     * }
     */
    public function dailySummary(DashboardFilters $filters): array
    {
        $series = $this->martQuery->series(Mart::DailyCancellations, $filters, self::SERIES_METRICS);

        $rates = $this->dailyRates($filters);

        foreach (array_keys(self::RATE_SERIES_METRICS) as $key) {
            $series[$key] = $rates[$key];
        }

        return $series;
    }

    /**
     * @return array<string, array<string, float>|list<float>|list<string>>
     */
    private function dailyRates(DashboardFilters $filters): array
    {
        $dayKey = fn (object $row): string => Carbon::parse($row->business_date)->toDateString();

        $completedByDay = $this->martQuery->builder(Mart::DailySales, $filters)
            ->selectRaw('business_date, COALESCE(SUM(total_orders), 0) as completed_orders')
            ->groupBy('business_date')
            ->get()
            ->keyBy($dayKey);

        $cancelsByDay = $this->martQuery->builder(Mart::DailyCancellations, $filters)
            ->selectRaw('business_date, '.collect(self::SERIES_METRICS)
                ->map(fn (array $config, string $key) => "{$config['expression']} as \"{$key}\"")
                ->implode(', '))
            ->groupBy('business_date')
            ->get()
            ->keyBy($dayKey);

        $rows = $completedByDay->keys()
            ->merge($cancelsByDay->keys())
            ->unique()
            ->sort()
            ->map(function (string $day) use ($completedByDay, $cancelsByDay) {
                $cancels = $cancelsByDay->get($day);

                return (object) [
                    'business_date' => $day,
                    ...self::rates(
                        (int) ($completedByDay->get($day)?->completed_orders ?? 0),
                        [
                            'orders' => $cancels?->orders ?? 0,
                            'voidedAndCancelledOrders' => $cancels?->voidedAndCancelledOrders ?? 0,
                            'refundedOrders' => $cancels?->refundedOrders ?? 0,
                        ],
                    ),
                ];
            })
            ->values();

        return $filters->usesMonthlyMart()
            ? SeriesShaper::dayKeyed($rows, self::RATE_SERIES_METRICS, 'business_date')
            : SeriesShaper::plain($rows, self::RATE_SERIES_METRICS, 'business_date');
    }

    /**
     * The three rates over orders placed: completed orders plus the cancelled
     * and refunded ones. Each reads 0% when no order was placed.
     *
     * @param  array{orders: int|float|string, voidedAndCancelledOrders: int|float|string, refundedOrders: int|float|string}  $cancels
     * @return array{cancellationRatePct: float, refundRatePct: float, fulfilmentRatePct: float}
     */
    public static function rates(int $completedOrders, array $cancels): array
    {
        $placedOrders = $completedOrders + (int) $cancels['orders'];

        return [
            'cancellationRatePct' => self::sharePct((int) $cancels['voidedAndCancelledOrders'], $placedOrders),
            'refundRatePct' => self::sharePct((int) $cancels['refundedOrders'], $placedOrders),
            'fulfilmentRatePct' => self::sharePct($completedOrders, $placedOrders),
        ];
    }

    private static function sharePct(int $orders, int $placedOrders): float
    {
        return $placedOrders > 0 ? ($orders / $placedOrders) * 100 : 0.0;
    }
}

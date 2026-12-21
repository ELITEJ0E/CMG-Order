<?php

namespace App\Services\Operations;

use App\Data\Outlets\OutletOperationsRowData;
use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendSeries;
use App\Services\Sales\OrderCancellationsMetricsQuery;

/**
 * The six operations measures shared by Operations, Fulfillment and Outlet
 * Details: average prep, serve and delivery time (seconds), and the
 * fulfillment, cancellation and refund rates (counts over orders placed). Each
 * figure is the period's totals, as each point is its own, so the card agrees
 * with its series, and
 * names the outlet behind it: the slowest, or the one with the worst rate.
 */
class OperationsKpis
{
    private const TIMES = [
        'prepTime' => ['prep', 'prepOrders'],
        'serveTime' => ['serve', 'serveOrders'],
        'deliveryTime' => ['delivery', 'deliveryOrders'],
    ];

    private const RATES = [
        'fulfillmentRate' => 'fulfilmentRatePct',
        'cancellationRate' => 'cancellationRatePct',
        'refundRate' => 'refundRatePct',
    ];

    public function __construct(private readonly TrendSeries $trendSeries) {}

    /**
     * @param  list<OutletOperationsRowData>  $outlets  the scope's outlets, from OutletOperationsQuery, to name the one behind each figure
     * @return array{prepTime: MetricData, serveTime: MetricData, deliveryTime: MetricData, fulfillmentRate: MetricData, cancellationRate: MetricData, refundRate: MetricData}
     */
    public function for(DashboardFilters $filters, array $outlets = []): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters, $outlets));
    }

    private function load(DashboardFilters $filters, array $outlets): array
    {
        $points = $this->trendSeries->points($filters, Mart::HourlyOrderLifecycle, Mart::DailySales, Mart::DailyCancellations);
        $lifecycle = $this->trendSeries->sums($points, Mart::HourlyOrderLifecycle, $filters, [
            'prep' => 'COALESCE(SUM(prep_seconds_sum), 0)',
            'prepOrders' => 'COALESCE(SUM(prep_order_count), 0)',
            'serve' => 'COALESCE(SUM(serve_seconds_sum), 0)',
            'serveOrders' => 'COALESCE(SUM(serve_order_count), 0)',
            'delivery' => 'COALESCE(SUM(delivery_seconds_sum), 0)',
            'deliveryOrders' => 'COALESCE(SUM(delivery_order_count), 0)',
        ]);
        $completed = $this->trendSeries->sums($points, Mart::DailySales, $filters, [
            'completed' => 'COALESCE(SUM(total_orders), 0)',
        ]);
        $cancels = $this->trendSeries->sums($points, Mart::DailyCancellations, $filters, [
            'orders' => 'COALESCE(SUM(cancel_refund_orders), 0)',
            'voidedAndCancelledOrders' => "COALESCE(SUM(CASE WHEN order_status IN ('voided', 'cancelled') THEN cancel_refund_orders ELSE 0 END), 0)",
            'refundedOrders' => "COALESCE(SUM(CASE WHEN order_status = 'refunded' THEN cancel_refund_orders ELSE 0 END), 0)",
        ]);

        // Both marts share the period, so the comparison is there for both or neither.
        $current = [...$completed['current'], ...$cancels['current']];
        $previous = $completed['previous'] === null ? null : [...$completed['previous'], ...$cancels['previous']];

        $metrics = [];

        $average = fn (float $sum, float $orders) => $orders > 0 ? $sum / $orders : 0.0;

        foreach (self::TIMES as $id => [$seconds, $count]) {
            $total = fn (array $sums) => array_sum($sums[$count]) > 0
                ? array_sum($sums[$seconds]) / array_sum($sums[$count])
                : null;
            $byPoint = fn (array $sums) => TrendSeries::combine([$sums[$seconds], $sums[$count]], $average);

            $metrics[$id] = $points->metric(
                $total($lifecycle['current']),
                $lifecycle['previous'] === null ? null : $total($lifecycle['previous']),
                $byPoint($lifecycle['current']),
                $lifecycle['previous'] === null ? null : $byPoint($lifecycle['previous']),
                self::slowest($outlets, $id),
            );
        }

        foreach (self::RATES as $id => $rate) {
            $total = fn (array $sums) => array_sum($sums['completed']) + array_sum($sums['orders']) > 0
                ? OrderCancellationsMetricsQuery::rates((int) array_sum($sums['completed']), [
                    'orders' => array_sum($sums['orders']),
                    'voidedAndCancelledOrders' => array_sum($sums['voidedAndCancelledOrders']),
                    'refundedOrders' => array_sum($sums['refundedOrders']),
                ])[$rate]
                : null;
            $byPoint = fn (array $sums) => TrendSeries::combine(
                [$sums['completed'], $sums['orders'], $sums['voidedAndCancelledOrders'], $sums['refundedOrders']],
                fn (float $completed, float $orders, float $cancelled, float $refunded) => OrderCancellationsMetricsQuery::rates((int) $completed, [
                    'orders' => $orders,
                    'voidedAndCancelledOrders' => $cancelled,
                    'refundedOrders' => $refunded,
                ])[$rate],
            );

            $metrics[$id] = $points->metric(
                $total($current),
                $previous === null ? null : $total($previous),
                $byPoint($current),
                $previous === null ? null : $byPoint($previous),
                self::worst($outlets, $id),
            );
        }

        return $metrics;
    }

    /**
     * The outlet with the longest time, when there is more than one to compare.
     *
     * @param  list<OutletOperationsRowData>  $outlets
     */
    private static function slowest(array $outlets, string $id): ?string
    {
        return self::extreme($outlets, $id, fn (float $value, float $best) => $value > $best);
    }

    /**
     * The outlet with the worst rate, when there is more than one to compare
     * and the rate is not already perfect.
     *
     * @param  list<OutletOperationsRowData>  $outlets
     */
    private static function worst(array $outlets, string $id): ?string
    {
        $higherIsWorse = $id !== 'fulfillmentRate';
        $perfect = $higherIsWorse ? 0.0 : 100.0;

        return self::extreme(
            $outlets,
            $id,
            fn (float $value, float $worst) => $higherIsWorse ? $value > $worst : $value < $worst,
            fn (float $value) => $value !== $perfect,
        );
    }

    /**
     * @param  list<OutletOperationsRowData>  $outlets
     * @param  callable(float, float): bool  $beats
     * @param  (callable(float): bool)|null  $counts
     */
    private static function extreme(array $outlets, string $id, callable $beats, ?callable $counts = null): ?string
    {
        $measured = array_values(array_filter($outlets, fn (OutletOperationsRowData $row) => $row->{$id} !== null));

        if (count($measured) < 2) {
            return null;
        }

        $pick = null;

        foreach ($measured as $row) {
            if ($pick === null || $beats($row->{$id}, $pick->{$id})) {
                $pick = $row;
            }
        }

        return $counts === null || $counts($pick->{$id}) ? $pick->name : null;
    }
}

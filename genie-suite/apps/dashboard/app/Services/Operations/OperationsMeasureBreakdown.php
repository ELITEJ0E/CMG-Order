<?php

namespace App\Services\Operations;

use App\Data\Shared\MeasureBreakdownRowData;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Breakdown\BreakdownRows;
use App\Services\Breakdown\MartSums;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Sales\OrderCancellationsMetricsQuery;

/**
 * An operations measure split by outlet, channel or order type, worst first,
 * each row with its share of the orders behind the measure: the timed orders
 * for a time, the orders placed for a rate. The figures are worked out as on
 * the KPI cards (`OperationsKpis`).
 */
class OperationsMeasureBreakdown
{
    public function __construct(private readonly MartSums $martSums) {}

    /**
     * @return list<MeasureBreakdownRowData>
     */
    public function for(DashboardFilters $filters, OperationsMeasure $measure, BreakdownDimension $dimension): array
    {
        $comparison = $filters->comparison();

        return BreakdownRows::rank(
            $this->figures($filters, $measure, $dimension),
            $comparison === null ? null : $this->figures($comparison, $measure, $dimension),
            additive: false,
            descending: ! $measure->higherIsBetter(),
        );
    }

    /**
     * @return array<string, array{name: string, value: float, weight: float}>
     */
    private function figures(DashboardFilters $filters, OperationsMeasure $measure, BreakdownDimension $dimension): array
    {
        $column = $measure->lifecycleColumn();

        return $column === null
            ? $this->rates($filters, $measure, $dimension)
            : $this->times($filters, $column, $dimension);
    }

    /**
     * @return array<string, array{name: string, value: float, weight: float}>
     */
    private function times(DashboardFilters $filters, string $column, BreakdownDimension $dimension): array
    {
        $sums = $this->martSums->by(Mart::HourlyOrderLifecycle, $filters, $dimension, [
            'seconds' => "SUM({$column}_seconds_sum)",
            'orders' => "SUM({$column}_order_count)",
        ]);

        $figures = [];

        foreach ($sums as $key => $row) {
            if ($row['orders'] > 0) {
                $figures[$key] = ['name' => (string) $row['name'], 'value' => $row['seconds'] / $row['orders'], 'weight' => $row['orders']];
            }
        }

        return $figures;
    }

    /**
     * @return array<string, array{name: string, value: float, weight: float}>
     */
    private function rates(DashboardFilters $filters, OperationsMeasure $measure, BreakdownDimension $dimension): array
    {
        $completed = $this->martSums->by(Mart::DailySales, $filters, $dimension, ['orders' => 'SUM(total_orders)']);
        $cancels = $this->martSums->by(Mart::DailyCancellations, $filters, $dimension, [
            'orders' => 'SUM(cancel_refund_orders)',
            'voidedAndCancelledOrders' => "SUM(CASE WHEN order_status IN ('voided', 'cancelled') THEN cancel_refund_orders ELSE 0 END)",
            'refundedOrders' => "SUM(CASE WHEN order_status = 'refunded' THEN cancel_refund_orders ELSE 0 END)",
        ]);
        $rate = match ($measure) {
            OperationsMeasure::FulfillmentRate => 'fulfilmentRatePct',
            OperationsMeasure::CancellationRate => 'cancellationRatePct',
            default => 'refundRatePct',
        };

        $figures = [];

        foreach (array_keys($completed + $cancels) as $key) {
            $done = (int) ($completed[$key]['orders'] ?? 0);
            $lost = $cancels[$key] ?? ['orders' => 0, 'voidedAndCancelledOrders' => 0, 'refundedOrders' => 0];
            $placed = $done + (int) $lost['orders'];

            if ($placed > 0) {
                $figures[(string) $key] = [
                    'name' => (string) ($completed[$key]['name'] ?? $cancels[$key]['name']),
                    'value' => OrderCancellationsMetricsQuery::rates($done, $lost)[$rate],
                    'weight' => (float) $placed,
                ];
            }
        }

        return $figures;
    }
}

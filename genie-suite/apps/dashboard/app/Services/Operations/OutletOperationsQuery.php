<?php

namespace App\Services\Operations;

use App\Data\Outlets\OutletOperationsRowData;
use App\Models\Core\DimOutlet;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Sales\OrderCancellationsMetricsQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every outlet in scope with its operations for the period (IA v0.3 Outlets by
 * Time, Outlets by Rate and the Outlets table's Operations view): average prep,
 * serve and delivery time, the three order rates, and the days it sent nothing.
 * An outlet is in the list when any of the three marts holds a row for it.
 */
class OutletOperationsQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @return list<OutletOperationsRowData>
     */
    public function byOutlet(DashboardFilters $filters): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->loadByOutlet($filters));
    }

    private function loadByOutlet(DashboardFilters $filters): array
    {
        $sales = $this->martQuery->builder(Mart::DailySales, $filters)
            ->selectRaw('
                outlet_id,
                MAX(outlet_name) as outlet_name,
                COALESCE(SUM(total_orders), 0) as orders,
                COUNT(DISTINCT business_date) as reported_days,
                MAX(business_date) as last_day
            ')
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row) => (string) $row->outlet_id);

        $lifecycle = $this->martQuery->builder(Mart::HourlyOrderLifecycle, $filters)
            ->selectRaw('
                outlet_id,
                MAX(outlet_name) as outlet_name,
                COALESCE(SUM(prep_seconds_sum), 0) as prep_seconds_sum,
                COALESCE(SUM(prep_order_count), 0) as prep_order_count,
                COALESCE(SUM(serve_seconds_sum), 0) as serve_seconds_sum,
                COALESCE(SUM(serve_order_count), 0) as serve_order_count,
                COALESCE(SUM(delivery_seconds_sum), 0) as delivery_seconds_sum,
                COALESCE(SUM(delivery_order_count), 0) as delivery_order_count
            ')
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row) => (string) $row->outlet_id);

        $cancels = $this->martQuery->builder(Mart::DailyCancellations, $filters)
            ->selectRaw("
                outlet_id,
                COALESCE(SUM(cancel_refund_orders), 0) as orders,
                COALESCE(SUM(CASE WHEN order_status IN ('voided', 'cancelled') THEN cancel_refund_orders ELSE 0 END), 0) as \"voidedAndCancelledOrders\",
                COALESCE(SUM(CASE WHEN order_status = 'refunded' THEN cancel_refund_orders ELSE 0 END), 0) as \"refundedOrders\"
            ")
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row) => (string) $row->outlet_id);

        $outletIds = $sales->keys()->merge($lifecycle->keys())->merge($cancels->keys())->unique()->values();

        if ($outletIds->isEmpty()) {
            return [];
        }

        $outlets = $this->outlets($filters, $outletIds);
        $period = $this->reportingPeriod($filters, $sales);

        return $outletIds
            ->map(function (string $id) use ($sales, $lifecycle, $cancels, $outlets, $period) {
                $sold = $sales->get($id);
                $timed = $lifecycle->get($id);
                $cancelled = $cancels->get($id);
                $outlet = $outlets->get($id);

                $completed = (int) ($sold->orders ?? 0);
                $placed = $completed + (int) ($cancelled->orders ?? 0);
                $rates = $placed > 0
                    ? OrderCancellationsMetricsQuery::rates($completed, [
                        'orders' => $cancelled->orders ?? 0,
                        'voidedAndCancelledOrders' => $cancelled->voidedAndCancelledOrders ?? 0,
                        'refundedOrders' => $cancelled->refundedOrders ?? 0,
                    ])
                    : null;

                return new OutletOperationsRowData(
                    id: $id,
                    name: (string) ($outlet?->display_name ?? $outlet?->outlet_name ?? $sold->outlet_name ?? $timed->outlet_name ?? $id),
                    region: $outlet?->region(),
                    orders: $completed,
                    placedOrders: $placed,
                    prepTime: self::average($timed?->prep_seconds_sum, $timed?->prep_order_count),
                    prepOrders: (int) ($timed->prep_order_count ?? 0),
                    serveTime: self::average($timed?->serve_seconds_sum, $timed?->serve_order_count),
                    serveOrders: (int) ($timed->serve_order_count ?? 0),
                    deliveryTime: self::average($timed?->delivery_seconds_sum, $timed?->delivery_order_count),
                    deliveryOrders: (int) ($timed->delivery_order_count ?? 0),
                    fulfillmentRate: $rates['fulfilmentRatePct'] ?? null,
                    cancellationRate: $rates['cancellationRatePct'] ?? null,
                    refundRate: $rates['refundRatePct'] ?? null,
                    daysNotReported: $period === null
                        ? 0
                        : max(0, self::operatingDays($outlet, $period) - (int) ($sold->reported_days ?? 0)),
                );
            })
            ->sortBy(fn (OutletOperationsRowData $row) => mb_strtolower($row->name))
            ->values()
            ->all();
    }

    /**
     * The outlets' names, regions and operating dates, keyed by source outlet id.
     * The dimension has no outlet_id column, so MartScope applies only the tenant.
     *
     * @param  Collection<int, string>  $outletIds
     * @return Collection<string, DimOutlet>
     */
    private function outlets(DashboardFilters $filters, Collection $outletIds): Collection
    {
        return $this->martQuery->builder(Mart::DimOutlet, $filters)
            ->whereIn('source_outlet_id', $outletIds->all())
            ->get([
                'source_outlet_id',
                'outlet_name',
                'display_name',
                'region_name',
                'override_region',
                'start_operation_date',
                'stop_operation_date',
            ])
            ->keyBy(fn (DimOutlet $outlet) => (string) $outlet->source_outlet_id);
    }

    /**
     * The days an outlet could have reported on: the period up to the latest
     * day any outlet in scope reported, so a feed that is behind, or today
     * before it closes, does not count against every outlet.
     *
     * @param  Collection<string, object>  $sales
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function reportingPeriod(DashboardFilters $filters, Collection $sales): ?array
    {
        $range = $filters->dateRange();
        $lastDay = $sales->max('last_day');

        if ($range === null || $lastDay === null) {
            return null;
        }

        return [
            'start' => $range['start']->copy()->startOfDay(),
            'end' => $range['end']->copy()->startOfDay()->min(Carbon::parse($lastDay)->startOfDay()),
        ];
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private static function operatingDays(?DimOutlet $outlet, array $period): int
    {
        $start = $period['start']->copy();
        $end = $period['end']->copy();

        if ($outlet?->start_operation_date !== null) {
            $start = $start->max($outlet->start_operation_date->copy()->startOfDay());
        }

        if ($outlet?->stop_operation_date !== null) {
            $end = $end->min($outlet->stop_operation_date->copy()->startOfDay());
        }

        return $start->gt($end) ? 0 : (int) $start->diffInDays($end) + 1;
    }

    private static function average(int|float|string|null $sum, int|float|string|null $count): ?float
    {
        return (int) $count > 0 ? (float) $sum / (int) $count : null;
    }
}

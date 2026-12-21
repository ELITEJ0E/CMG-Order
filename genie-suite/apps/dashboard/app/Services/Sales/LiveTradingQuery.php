<?php

namespace App\Services\Sales;

use App\Data\Sales\LiveTradingData;
use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use App\Models\Core\DimOutlet;
use App\Services\Dashboard\BusinessDay;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Support\Carbon;

/**
 * Today's trading so far (IA v0.3 Live Updates). Reads hourly sales to now:
 * an Open Day from the latest Sync, a Closed Day from the batch marts, so the
 * same day last week is found on either side of the Watermark. "Today" is the
 * latest day the feed holds for the scope, so a feed that is behind reads as
 * behind rather than as a day of zeros. The live band follows the outlet and
 * channel filters only: order types sit with the period controls below it.
 */
class LiveTradingQuery
{
    /** How far back an outlet's last report is looked for. */
    private const LAST_REPORT_LOOKBACK_DAYS = 35;

    public function __construct(private readonly MartQuery $martQuery) {}

    public function snapshot(DashboardFilters $filters): LiveTradingData
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): LiveTradingData => $this->loadSnapshot($filters));
    }

    private function loadSnapshot(DashboardFilters $filters): LiveTradingData
    {
        $scope = $filters->withoutOrderTypes();
        $latest = $this->martQuery->builder(Mart::HourlySales, $scope, DateWindow::open())
            ->selectRaw('MAX(business_date) as day, MAX(refreshed_at) as refreshed_at')
            ->first();

        if ($latest?->day === null) {
            return new LiveTradingData(
                day: null,
                throughHour: null,
                comparisonDay: null,
                todaySales: MetricData::none(),
                todayOrders: MetricData::none(),
                outletsInScope: count($this->operatingOutlets($scope, BusinessDay::today())),
                notReporting: [],
                lastSyncAt: null,
            );
        }

        $day = Carbon::parse($latest->day)->startOfDay();
        $comparisonDay = $day->copy()->subWeek();
        $today = $this->byHour($scope, $day);
        $throughHour = $today === [] ? 0 : max(array_keys($today));
        $comparison = $this->byHour($scope, $comparisonDay);
        $outlets = $this->operatingOutlets($scope, $day);
        $todaySales = $this->toThisHour($today, $comparison, $throughHour, 'net');

        return new LiveTradingData(
            day: $day->toDateString(),
            throughHour: $throughHour,
            comparisonDay: $comparisonDay->toDateString(),
            todaySales: $todaySales,
            todayOrders: $this->toThisHour($today, $comparison, $throughHour, 'orders'),
            outletsInScope: count($outlets),
            notReporting: $this->notReporting($scope, $outlets, $day),
            lastSyncAt: $latest->refreshed_at === null ? null : Carbon::parse($latest->refreshed_at)->toIso8601String(),
        );
    }

    /**
     * @return array<int, array{net: float, orders: int}>
     */
    private function byHour(DashboardFilters $scope, Carbon $day): array
    {
        return $this->martQuery
            ->builder(Mart::HourlySales, $scope, DateWindow::range($day->copy()->startOfDay(), $day->copy()->endOfDay()))
            ->selectRaw('hour, COALESCE(SUM(net_sales), 0) as net, COALESCE(SUM(total_orders), 0) as orders')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->hour => ['net' => (float) $row->net, 'orders' => (int) $row->orders]])
            ->all();
    }

    /**
     * Running totals through the hour, both days cut at the same hour.
     *
     * @param  array<int, array{net: float, orders: int}>  $today
     * @param  array<int, array{net: float, orders: int}>  $comparison
     */
    private function toThisHour(array $today, array $comparison, int $throughHour, string $key): MetricData
    {
        $running = fn (array $byHour) => array_map(
            fn (int $hour) => array_sum(array_map(
                fn (int $h) => $byHour[$h][$key] ?? 0,
                range(0, $hour),
            )),
            range(0, $throughHour),
        );

        $series = $running($today);
        $previousSeries = $running($comparison);

        return MetricData::of(
            end($series) ?: 0,
            $comparison === [] ? null : (end($previousSeries) ?: 0),
            $series,
            $comparison === [] ? [] : $previousSeries,
            interval: TrendInterval::Hour,
        );
    }

    /**
     * Outlets in scope open on the day, keyed by outlet id: opened by then and
     * not stopped before it (the rule SalesOutletPerformanceQuery uses; status
     * codes differ by source, so they are not read).
     *
     * @return array<string, string>
     */
    private function operatingOutlets(DashboardFilters $scope, Carbon $day): array
    {
        $date = $day->toDateString();
        $outletIds = $scope->outletIds();

        // The dimension has no outlet_id column, so MartScope applies only the tenant.
        return $this->martQuery->builder(Mart::DimOutlet, $scope)
            ->when($outletIds !== [], fn ($query) => $query->whereIn('source_outlet_id', $outletIds))
            ->where(fn ($query) => $query->whereNull('start_operation_date')->orWhere('start_operation_date', '<=', $date))
            ->where(fn ($query) => $query->whereNull('stop_operation_date')->orWhere('stop_operation_date', '>=', $date))
            ->get(['source_outlet_id', 'outlet_name', 'display_name'])
            ->mapWithKeys(fn (DimOutlet $outlet) => [
                (string) $outlet->source_outlet_id => (string) ($outlet->display_name ?? $outlet->outlet_name ?? $outlet->source_outlet_id),
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $outlets
     * @return list<array{id: string, name: string, lastReportedDay: string|null}>
     */
    private function notReporting(DashboardFilters $scope, array $outlets, Carbon $day): array
    {
        $lastReported = $this->martQuery
            ->builder(Mart::HourlySales, $scope, DateWindow::range(
                $day->copy()->subDays(self::LAST_REPORT_LOOKBACK_DAYS)->startOfDay(),
                $day->copy()->endOfDay(),
            ))
            ->selectRaw('outlet_id, MAX(business_date) as last_day')
            ->groupBy('outlet_id')
            ->pluck('last_day', 'outlet_id');

        return collect($outlets)
            ->map(fn (string $name, string $id) => [
                'id' => (string) $id,
                'name' => $name,
                'lastReportedDay' => $lastReported->has($id) ? Carbon::parse($lastReported->get($id))->toDateString() : null,
            ])
            ->filter(fn (array $outlet) => $outlet['lastReportedDay'] !== $day->toDateString())
            ->sortBy(fn (array $outlet) => $outlet['lastReportedDay'] ?? '')
            ->values()
            ->all();
    }
}

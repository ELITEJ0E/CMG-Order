<?php

namespace App\Services\Dashboard;

use App\Data\Shared\TrendInterval;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Grain;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Figures shaped for a KPI card's spark line and a measure's trend
 * (MetricData::series and previousSeries) on the points the hi-fi v1.2
 * interval rule cuts the period into (TrendPoints): by the hour, day, week,
 * month or year. Every measure lines its period and comparison up the same
 * way, missing points included. A point with no rows reads as zero.
 *
 * The marts are summed by day (or by hour) and the sums added into points
 * before a measure is made of them, so a rate or an average over a week or
 * a month is the week's or the month's own (its sums divided), not an
 * average of its days.
 */
final class TrendSeries
{
    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly LiveHour $liveHour,
    ) {}

    /**
     * The points for measures read from `$marts`, by the interval rule. A
     * single day goes by the hour when every one of them has an hourly form
     * (Mart::hourly()); else it is one point, which the frontend shows as the
     * figure with no line (HITL 34 a). Under Today the hours run to the one
     * today's figures reach.
     */
    public function points(DashboardFilters $filters, Mart ...$marts): TrendPoints
    {
        $range = $filters->dateRange();
        $days = $range === null ? 0 : (int) round($range['start']->copy()->startOfDay()->diffInDays($range['end']->copy()->startOfDay())) + 1;

        return $this->pointsBy($filters, TrendInterval::forDays($days), ...$marts);
    }

    /**
     * The points for measures read from `$marts` by an interval picked on the
     * chart (an interval dropdown), as points() cuts them: by the hour only
     * when every mart has an hourly form, else by the day.
     */
    public function pointsBy(DashboardFilters $filters, TrendInterval $interval, Mart ...$marts): TrendPoints
    {
        if ($interval === TrendInterval::Hour && ($marts === [] || array_filter($marts, fn (Mart $mart) => $mart->hourly() === null) !== [])) {
            $interval = TrendInterval::Day;
        }

        $tenantId = $filters->tenantId();
        $throughHour = $interval === TrendInterval::Hour && $filters->periodIsToday && $tenantId !== null && $tenantId > 0
            ? $this->liveHour->for($tenantId)
            : null;

        return TrendPoints::for($filters, $interval, $throughHour);
    }

    /**
     * A point a day whatever the period's length: the Members and Rewards
     * figures (HITL 34 b).
     */
    public function daily(DashboardFilters $filters): TrendPoints
    {
        return TrendPoints::for($filters, TrendInterval::Day);
    }

    /**
     * Sums by point for the period and its comparison, one point-keyed map per alias.
     *
     * @param  array<string, string>  $aggregates  alias => SQL aggregate
     * @param  (Closure(Builder): mixed)|null  $scope  narrows the rows beyond the filters, such as to one item
     * @return array{current: array<string, array<int, float>>, previous: array<string, array<int, float>>|null}
     */
    public function sums(TrendPoints $points, Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope = null): array
    {
        $comparison = $filters->comparison();

        return [
            'current' => $this->byPoint($points, $mart, $filters, $aggregates, $scope, false),
            'previous' => $comparison === null ? null : $this->byPoint($points, $mart, $comparison, $aggregates, $scope, true),
        ];
    }

    /**
     * Snapshots by day for the period and its comparison: for a measure that
     * is a level, not a flow (a headcount, a balance), so its days are not
     * summed. Each day reads the latest value at or before it, so a day with
     * no row carries the one before, and the first days carry the latest
     * value from before the range. The maps run from the start of the range
     * to its end or today, whichever is earlier, leaving out days before any
     * value. The last entry is the value as of the end of the range.
     *
     * Daily points and daily-grain marts only: a level has no sum over a
     * week, and a monthly mart has no days to carry.
     *
     * @param  array<string, string>  $aggregates  alias => SQL aggregate, one value per day
     * @param  (Closure(Builder): mixed)|null  $scope  narrows the rows beyond the filters
     * @return array{current: array<string, array<int, float>>, previous: array<string, array<int, float>>|null}
     */
    public function snapshots(TrendPoints $points, Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope = null): array
    {
        if ($points->interval !== TrendInterval::Day) {
            throw new LogicException('TrendSeries::snapshots() needs daily points.');
        }

        if ($mart->descriptor()->grain !== Grain::Daily) {
            throw new LogicException('TrendSeries::snapshots() needs a daily-grain mart.');
        }

        $comparison = $filters->comparison();
        $fold = fn (array $maps, bool $isComparison) => array_map(fn (array $byDate) => $points->fold($byDate, $isComparison), $maps);

        return [
            'current' => $fold($this->carried($mart, $filters, $aggregates, $scope), false),
            'previous' => $comparison === null ? null : $fold($this->carried($mart, $comparison, $aggregates, $scope), true),
        ];
    }

    /**
     * Combine point-keyed maps point by point, for a measure made of others (AOV, gross profit).
     *
     * @param  list<array<int, float>>  $maps
     * @param  callable(float ...): float  $combine
     * @return array<int, float>
     */
    public static function combine(array $maps, callable $combine): array
    {
        $points = array_unique(array_merge(...array_map('array_keys', $maps)));
        sort($points);

        $combined = [];

        foreach ($points as $point) {
            $combined[$point] = $combine(...array_map(fn (array $map) => $map[$point] ?? 0.0, $maps));
        }

        return $combined;
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  (Closure(Builder): mixed)|null  $scope
     * @return array<string, array<int, float>>
     */
    private function byPoint(TrendPoints $points, Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope, bool $comparison): array
    {
        if ($points->interval !== TrendInterval::Hour) {
            return array_map(fn (array $byDate) => $points->fold($byDate, $comparison), $this->byDate($mart, $filters, $aggregates, $scope));
        }

        $hourly = $mart->hourly() ?? throw new LogicException("{$mart->name} has no hourly form to read by the hour.");
        $selects = collect($aggregates)
            ->map(fn (string $expression, string $alias) => "{$expression} as \"{$alias}\"")
            ->implode(', ');

        $rows = $this->martQuery->builder($hourly, $filters)
            ->when($scope !== null, $scope)
            ->selectRaw("hour, {$selects}")
            ->groupBy('hour')
            ->toBase()
            ->get();

        $maps = array_fill_keys(array_keys($aggregates), []);

        foreach ($rows as $row) {
            $point = $points->pointOfHour((int) $row->hour);

            if ($point === null) {
                continue;
            }

            foreach (array_keys($aggregates) as $alias) {
                $maps[$alias][$point] = ($maps[$alias][$point] ?? 0.0) + (float) ($row->{$alias} ?? 0);
            }
        }

        return array_map(function (array $byPoint) {
            ksort($byPoint);

            return $byPoint;
        }, $maps);
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  (Closure(Builder): mixed)|null  $scope
     * @return array<string, array<string, float>>
     */
    private function byDate(Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope): array
    {
        $dateColumn = $mart->descriptor()->grain->dateColumn();
        $selects = collect($aggregates)
            ->map(fn (string $expression, string $alias) => "{$expression} as \"{$alias}\"")
            ->implode(', ');

        $rows = $this->martQuery->builder($mart, $filters)
            ->when($scope !== null, $scope)
            ->selectRaw("{$dateColumn} as day, {$selects}")
            ->groupBy($dateColumn)
            ->toBase()
            ->get();

        $maps = array_fill_keys(array_keys($aggregates), []);

        foreach ($rows as $row) {
            $date = Carbon::parse($row->day)->toDateString();

            foreach (array_keys($aggregates) as $alias) {
                $maps[$alias][$date] = (float) ($row->{$alias} ?? 0);
            }
        }

        return $maps;
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  (Closure(Builder): mixed)|null  $scope
     * @return array<string, array<string, float>>
     */
    private function carried(Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope): array
    {
        $range = $filters->dateRange();
        $byDate = $this->byDate($mart, $filters, $aggregates, $scope);

        if ($range === null) {
            return $byDate;
        }

        $opening = $this->opening($mart, $filters, $aggregates, $scope, $range['start']);
        $days = self::days($range['start'], $range['end']->copy()->min(BusinessDay::today()));
        $carried = [];

        foreach (array_keys($aggregates) as $alias) {
            $value = $opening[$alias] ?? null;
            $carried[$alias] = [];

            foreach ($days as $date) {
                $value = $byDate[$alias][$date] ?? $value;

                if ($value !== null) {
                    $carried[$alias][$date] = $value;
                }
            }
        }

        return $carried;
    }

    /**
     * The latest day's values before the range starts, or null when there is none.
     *
     * @param  array<string, string>  $aggregates
     * @param  (Closure(Builder): mixed)|null  $scope
     * @return array<string, float>|null
     */
    private function opening(Mart $mart, DashboardFilters $filters, array $aggregates, ?Closure $scope, Carbon $start): ?array
    {
        $dateColumn = $mart->descriptor()->grain->dateColumn();
        $selects = collect($aggregates)
            ->map(fn (string $expression, string $alias) => "{$expression} as \"{$alias}\"")
            ->implode(', ');
        $before = DateWindow::range(Carbon::create(1970, 1, 1), $start->copy()->subDay()->endOfDay());

        $row = $this->martQuery->builder($mart, $filters, $before)
            ->when($scope !== null, $scope)
            ->selectRaw($selects)
            ->groupBy($dateColumn)
            ->orderByDesc($dateColumn)
            ->limit(1)
            ->toBase()
            ->first();

        if ($row === null) {
            return null;
        }

        $values = [];

        foreach (array_keys($aggregates) as $alias) {
            $values[$alias] = (float) ($row->{$alias} ?? 0);
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    private static function days(Carbon $start, Carbon $end): array
    {
        $days = [];
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $days[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $days;
    }
}

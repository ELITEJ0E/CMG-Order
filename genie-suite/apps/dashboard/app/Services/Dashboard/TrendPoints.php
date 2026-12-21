<?php

namespace App\Services\Dashboard;

use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use Illuminate\Support\Carbon;

/**
 * The points a trend or spark line draws for a period, as the hi-fi v1.2
 * interval rule cuts it (TrendInterval::forDays), and which of the period's
 * and the comparison's days or hours each point takes:
 *
 * - by the hour, a single day's hours: all 24, or under Today hours 0 to
 *   the hour today's figures reach (LiveHour), on both sides;
 * - by the day, every day;
 * - by the week, seven days counted back from the period's last day, so the
 *   first week may be short;
 * - by the month or the year, the calendar's, cut to the period.
 *
 * The comparison lines up by position, as its days already do: day N of the
 * comparison goes to the point that takes day N of the period. The period's
 * series runs to the point today is in; the comparison's covers every point
 * it has days for. TrendSeries reads the marts into these points; the
 * frontend cuts the same points from the period and the interval
 * (`trendPoints` in lib/trend-chart.ts).
 */
final class TrendPoints
{
    /**
     * @param  list<array{0: int, 1: int}>  $points  each point's first and last day, as offsets from the period's first day; or its hour, twice
     * @param  array<int, int>  $pointOfDay  a day offset (or an hour) => the point it falls in
     */
    private function __construct(
        public readonly TrendInterval $interval,
        private readonly array $points,
        private readonly array $pointOfDay,
        private readonly ?Carbon $start,
        private readonly int $periodCount,
        private readonly ?Carbon $comparisonStart,
        private readonly int $comparedDays,
        private readonly int $comparisonCount,
    ) {}

    /**
     * @param  int|null  $throughHour  under Today, the last hour to read (LiveHour); null reads all 24
     */
    public static function for(DashboardFilters $filters, TrendInterval $interval, ?int $throughHour = null): self
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return new self($interval, [], [], null, 0, null, 0, 0);
        }

        $start = $range['start']->copy()->startOfDay();
        $end = $range['end']->copy()->startOfDay();
        $length = self::offset($start, $end) + 1;
        $compare = $filters->previousDateRange();
        $comparisonStart = $compare === null ? null : $compare['start']->copy()->startOfDay();
        $comparisonLength = $compare === null ? 0 : self::offset($comparisonStart, $compare['end']->copy()->startOfDay()) + 1;

        if ($interval === TrendInterval::Hour) {
            $hours = $throughHour === null ? 24 : max(0, min(23, $throughHour)) + 1;
            $points = array_map(fn (int $hour) => [$hour, $hour], range(0, $hours - 1));
            $begun = $start->lessThanOrEqualTo(BusinessDay::today());

            return new self(
                $interval,
                $points,
                range(0, $hours - 1),
                $start,
                $begun ? $hours : 0,
                $comparisonStart,
                $compare === null ? 0 : $hours,
                $compare === null ? 0 : $hours,
            );
        }

        $points = self::slices($interval, $start, $end, $length);
        $pointOfDay = [];

        foreach ($points as $index => [$from, $to]) {
            for ($day = $from; $day <= $to; $day++) {
                $pointOfDay[$day] = $index;
            }
        }

        $lastDay = min($length - 1, self::offset($start, BusinessDay::today()));
        $comparedDays = min($length, $comparisonLength);

        return new self(
            $interval,
            $points,
            $pointOfDay,
            $start,
            count(array_filter($points, fn (array $point) => $point[0] <= $lastDay)),
            $comparisonStart,
            $comparedDays,
            count(array_filter($points, fn (array $point) => $point[0] < $comparedDays)),
        );
    }

    /**
     * The point a day of the period (or of the comparison) falls in, or null
     * when it falls in none.
     */
    public function pointOfDate(string $date, bool $comparison = false): ?int
    {
        $from = $comparison ? $this->comparisonStart : $this->start;

        if ($from === null) {
            return null;
        }

        $offset = self::offset($from, Carbon::parse($date)->startOfDay());

        if ($offset < 0 || ($comparison && $offset >= $this->comparedDays)) {
            return null;
        }

        return $this->pointOfDay[$offset] ?? null;
    }

    /** The point an hour of the day falls in, or null past the hours read. */
    public function pointOfHour(int $hour): ?int
    {
        return $this->interval === TrendInterval::Hour ? ($this->pointOfDay[$hour] ?? null) : null;
    }

    /**
     * Day values summed into the points they fall in, in point order.
     *
     * @param  array<string, float>  $byDate  values keyed by Y-m-d
     * @return array<int, float>
     */
    public function fold(array $byDate, bool $comparison = false): array
    {
        $byPoint = [];

        foreach ($byDate as $date => $value) {
            $point = $this->pointOfDate((string) $date, $comparison);

            if ($point !== null) {
                $byPoint[$point] = ($byPoint[$point] ?? 0.0) + $value;
            }
        }

        ksort($byPoint);

        return $byPoint;
    }

    /**
     * The period's series (MetricData::series): a value for each point up to
     * the one today is in, zero where there is none.
     *
     * @param  array<int, float>  $byPoint
     * @return list<float>
     */
    public function period(array $byPoint): array
    {
        return self::padded($byPoint, $this->periodCount);
    }

    /**
     * The comparison's series (MetricData::previousSeries), point N under
     * point N; empty without a comparison.
     *
     * @param  array<int, float>|null  $byPoint
     * @return list<float>
     */
    public function comparison(?array $byPoint): array
    {
        return $byPoint === null ? [] : self::padded($byPoint, $this->comparisonCount);
    }

    /**
     * A measure with both series on these points.
     *
     * @param  array<int, float>  $current
     * @param  array<int, float>|null  $previousByPoint
     */
    public function metric(
        float|int|null $value,
        float|int|null $previous,
        array $current,
        ?array $previousByPoint,
        ?string $context = null,
    ): MetricData {
        return MetricData::of(
            $value,
            $previous,
            $this->period($current),
            $this->comparison($previousByPoint),
            $context,
            $this->interval,
        );
    }

    /**
     * Each point's first and last day, as offsets from the period's first.
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function slices(TrendInterval $interval, Carbon $start, Carbon $end, int $length): array
    {
        if ($interval === TrendInterval::Day) {
            return array_map(fn (int $day) => [$day, $day], range(0, $length - 1));
        }

        if ($interval === TrendInterval::Week) {
            $weeks = [];

            for ($last = $length - 1; $last >= 0; $last -= 7) {
                array_unshift($weeks, [max(0, $last - 6), $last]);
            }

            return $weeks;
        }

        $slices = [];
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            $close = $interval === TrendInterval::Month
                ? $cursor->copy()->endOfMonth()->startOfDay()
                : $cursor->copy()->endOfYear()->startOfDay();
            $close = $close->min($end);
            $slices[] = [self::offset($start, $cursor), self::offset($start, $close)];
            $cursor = $close->copy()->addDay();
        }

        return $slices;
    }

    /** Whole days from `$from` to `$to`, negative when `$to` is earlier. */
    private static function offset(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false));
    }

    /**
     * @param  array<int, float>  $byPoint
     * @return list<float>
     */
    private static function padded(array $byPoint, int $count): array
    {
        return array_map(fn (int $point) => $byPoint[$point] ?? 0.0, $count > 0 ? range(0, $count - 1) : []);
    }
}

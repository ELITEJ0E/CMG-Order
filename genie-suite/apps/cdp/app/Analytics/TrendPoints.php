<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;

/**
 * The points a trend or a KPI card's spark line draws for a period (HITL 54, answered: "data point should be based on
 * date range, can refer to dashboard"), as the Dashboard's interval rule cuts it (`TrendInterval::forDays`,
 * `TrendPoints`): up to 31 days by the day, up to 98 by the week, up to 731 by the month, longer by the year. The CDP
 * keeps no hours, so a single day is one point a day too.
 *
 * - By the day, every day.
 * - By the week, seven days counted back from the period's last day, so the first week may be short.
 * - By the month or the year, the calendar's, cut to the period.
 *
 * The compare range is cut into points the same way, from its own days (a month against a month), and they line up by
 * position: its first point under the period's first. Where it has more points the extras go, where fewer the missing
 * ones are null. Each reader adds a flow's days into its points and makes a rate from the summed parts, so a week's rate
 * is the week's own; a level (a headcount) reads its value on the point's last day, as a card reads it on the period's.
 */
final readonly class TrendPoints
{
    /**
     * @param  'day'|'week'|'month'|'year'  $interval
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $points  each point's first and last day
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}|null>|null  $previous  the compare range's, point by point, null where it has none
     */
    private function __construct(
        public string $interval,
        public array $points,
        public ?array $previous,
    ) {}

    public static function of(Period $period): self
    {
        $start = $period->start();
        $interval = self::intervalFor((int) $start->diffInDays($period->end) + 1);
        $points = self::points($interval, $start, $period->end);
        $previous = $period->previous();
        $before = $previous === null ? null : self::points($interval, ...$previous);

        return new self($interval, $points, $before === null ? null : array_map(fn (int $index): ?array => $before[$index] ?? null, array_keys($points)));
    }

    /**
     * @return 'day'|'week'|'month'|'year'
     */
    public static function intervalFor(int $days): string
    {
        return match (true) {
            $days <= 31 => 'day',
            $days <= 98 => 'week',
            $days <= 731 => 'month',
            default => 'year',
        };
    }

    /**
     * One value for each point of the period (or of the compare range), from its first and last day; a compare point
     * the range has none for is null.
     *
     * @template T
     *
     * @param  callable(CarbonImmutable, CarbonImmutable): T  $value
     * @return list<T|null>
     */
    public function map(callable $value, bool $previous = false): array
    {
        return array_map(fn (?array $point): mixed => $point === null ? null : $value($point[0], $point[1]), $previous ? ($this->previous ?? []) : $this->points);
    }

    /**
     * Day values (keyed `Y-m-d`) added into each point; a point with none reads `$none`, a compare point the range has
     * none for null.
     *
     * @template T
     *
     * @param  array<string, T>  $byDate
     * @param  T  $none
     * @param  callable(T, T): T  $add
     * @return list<T|null>
     */
    public function fold(array $byDate, mixed $none, callable $add, bool $previous = false): array
    {
        return $this->map(function (CarbonImmutable $from, CarbonImmutable $to) use ($byDate, $none, $add): mixed {
            $sum = $none;

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $value = $byDate[$day->toDateString()] ?? null;

                if ($value !== null) {
                    $sum = $add($sum, $value);
                }
            }

            return $sum;
        }, $previous);
    }

    /**
     * The interval and each point's dates, for the page to name them.
     *
     * @return array{interval: string, points: list<array{start: string, end: string}>}
     */
    public function toArray(): array
    {
        return [
            'interval' => $this->interval,
            'points' => array_map(fn (array $point): array => ['start' => $point[0]->toDateString(), 'end' => $point[1]->toDateString()], $this->points),
        ];
    }

    /**
     * Each point's first and last day, from `$start` to `$end`.
     *
     * @param  'day'|'week'|'month'|'year'  $interval
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private static function points(string $interval, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_map(
            fn (array $slice): array => [$start->addDays($slice[0]), $start->addDays($slice[1])],
            self::slices($interval, $start, (int) $start->diffInDays($end) + 1),
        );
    }

    /**
     * Each point as offsets from the first day.
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function slices(string $interval, CarbonImmutable $start, int $length): array
    {
        if ($interval === 'day') {
            return array_map(fn (int $day): array => [$day, $day], range(0, $length - 1));
        }

        if ($interval === 'week') {
            $weeks = [];

            for ($last = $length - 1; $last >= 0; $last -= 7) {
                array_unshift($weeks, [max(0, $last - 6), $last]);
            }

            return $weeks;
        }

        $key = fn (int $day): string => $start->addDays($day)->format($interval === 'month' ? 'Y-m' : 'Y');
        $slices = [];
        $first = 0;

        for ($day = 0; $day < $length; $day++) {
            if ($day === $length - 1 || $key($day + 1) !== $key($day)) {
                $slices[] = [$first, $day];
                $first = $day + 1;
            }
        }

        return $slices;
    }
}

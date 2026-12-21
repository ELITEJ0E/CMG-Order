<?php

namespace App\Segments;

use App\Analytics\Period;
use Carbon\CarbonImmutable;

/**
 * A Segment's figures over a period, day by day (CDP hi-fi v1.0 `segment.html`'s Segment Trend): Segment Performance's
 * figures for this one Segment, each as at a day, since a Segment is who matches on a day, not a sum over days. A day
 * reads the latest run on or before it, so a day the nightly build missed keeps the day before's; days before the
 * first run have none, and nor do days after the Segment was archived, when its runs stop. The tiles read the last
 * day against the compare range's last day, the dashed line the compare range, day under day. `firstRun` says a
 * Segment that has never run, and is not archived, waits on its first run (queued as it was saved): the card says so in
 * place of an empty chart.
 */
final readonly class SegmentTrend
{
    /** The figures, in the tiles' order. */
    public const FIGURES = ['members', 'visitsPerMonth', 'spendPerVisit', 'salesPerMonth', 'roomToGrow'];

    /**
     * @return array{days: list<string>, series: array<string, list<int|float|null>>, previous: array<string, list<int|float|null>>|null, now: array<string, int|float|null>|null, before: array<string, int|float|null>|null, firstRun: bool}
     */
    public function read(Segment $segment, Period $period): array
    {
        $start = $period->start();
        $dayBefore = $period->dayBefore();
        $compare = $period->previous();
        // A custom compare range may fall anywhere in the data, after the period too.
        $at = $this->asAt($segment, $start->min($dayBefore ?? $start)->min($compare[0] ?? $start), $period->end->max($dayBefore ?? $start));

        $days = self::days($start, $period->end);
        // The compare range day under day; where it is shorter the rest have none, where longer the extras go.
        $previous = $compare === null ? null : array_map(fn (int $index): ?string => $compare[0]->addDays($index)->lte($compare[1])
            ? $compare[0]->addDays($index)->toDateString()
            : null, array_keys($days));

        return [
            'days' => $days,
            'series' => self::series($at, $days),
            'previous' => $previous === null ? null : self::series($at, $previous),
            'now' => $at[$period->end->toDateString()],
            'before' => $dayBefore === null ? null : $at[$dayBefore->toDateString()],
            'firstRun' => ! $segment->isArchived() && ! SegmentRun::query()->where('segment_id', $segment->id)->exists(),
        ];
    }

    /**
     * Each day's figures from `$from` to `$to`, by date: the latest run on or before the day.
     *
     * @return array<string, array<string, int|float|null>|null>
     */
    private function asAt(Segment $segment, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $runs = SegmentRun::query()
            ->where('segment_id', $segment->id)
            ->whereBetween('as_of_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(fn (SegmentRun $run): string => $run->as_of_date->toDateString());
        $earlier = SegmentRun::query()
            ->where('segment_id', $segment->id)
            ->where('as_of_date', '<', $from->toDateString())
            ->orderByDesc('as_of_date')
            ->first();
        $archivedOn = $segment->archived_at?->toDateString();

        $carry = $earlier === null ? null : SegmentComparison::runFigures($earlier);
        $at = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $run = $runs->get($date);
            $carry = $run === null ? $carry : SegmentComparison::runFigures($run);
            $at[$date] = $archivedOn !== null && $date > $archivedOn ? null : $carry;
        }

        return $at;
    }

    /**
     * @return list<string>
     */
    private static function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    /**
     * @param  array<string, array<string, int|float|null>|null>  $at
     * @param  list<string|null>  $days  null for a day the compare range does not have
     * @return array<string, list<int|float|null>>
     */
    private static function series(array $at, array $days): array
    {
        return collect(self::FIGURES)
            ->mapWithKeys(fn (string $figure): array => [$figure => array_map(fn (?string $day): int|float|null => $day === null ? null : ($at[$day][$figure] ?? null), $days)])
            ->all();
    }
}

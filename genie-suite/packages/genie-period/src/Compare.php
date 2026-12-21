<?php

namespace Genie\Period;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * The dates a period is compared with (Period and Comparison Guidelines §6.2). Dates are `YYYY-MM-DD` calendar days,
 * start first; `$today` is the business date (only its date is read), which tells This Month and Year to Date from a
 * custom range. The client's twin is `compare-filter.ts` in `@genie/ui/lib/period`.
 */
final class Compare
{
    /**
     * The compare dates for a period in `$mode`; Custom is the dates picked (`$custom`), whatever Match By says.
     *
     * @param  array{0: string, 1: string}|null  $custom
     * @return array{0: string, 1: string}
     */
    public static function range(
        CompareMode $mode,
        string $start,
        string $end,
        CompareAlign $align,
        DateTimeInterface $today,
        ?array $custom = null,
    ): array {
        return match ($mode) {
            CompareMode::Custom => $custom === null
                ? throw new InvalidArgumentException('A custom comparison needs the dates picked.')
                : [$custom[0], $custom[1]],
            CompareMode::Year => self::yearBefore($start, $end, $align),
            CompareMode::Previous => self::previousPeriod($start, $end, $align, $today),
        };
    }

    /**
     * Previous Period. One day: the same weekday last week by Day of Week (D11), the day before by Exact Date. This
     * Month: the same weekdays four weeks earlier, or the same dates last month. A run of whole months: back by whole
     * weeks, or as many calendar months before (HITL 38). Any other range: back by whole weeks, so weekdays line up,
     * or as many days just before. Where it would equal Previous Year (Year to Date, twelve whole months, a whole
     * year) it is the year before (D8).
     *
     * @return array{0: string, 1: string}
     */
    public static function previousPeriod(string $start, string $end, CompareAlign $align, DateTimeInterface $today): array
    {
        if (self::previousIsYear($start, $end, $today)) {
            return self::yearBefore($start, $end, $align);
        }

        $first = Day::of($start);
        $last = Day::of($end);
        $days = (int) $first->diffInDays($last) + 1;

        if ($align === CompareAlign::Date && self::isWholeMonths($start, $end)) {
            $months = ($last->year - $first->year) * 12 + $last->month - $first->month + 1;

            return [
                $first->subMonthsNoOverflow($months)->toDateString(),
                $first->subDay()->toDateString(),
            ];
        }

        if (self::isToDate($start, $end, $today)) {
            if ($align === CompareAlign::Date) {
                return [
                    $first->subMonthNoOverflow()->toDateString(),
                    $last->subMonthNoOverflow()->toDateString(),
                ];
            }

            return self::shifted($first, $last, max(4, (int) ceil($days / 7)) * 7);
        }

        return self::previousDays($start, $end, $align);
    }

    /**
     * The days before a rolling period (the last N days, which move with the as-of date): back by whole weeks, so
     * weekdays line up, or as many days just before. Its dates are not picked, so the to-date, whole-month and
     * year rules of previousPeriod() never apply, even where the days happen to start on the 1st.
     *
     * @return array{0: string, 1: string}
     */
    public static function previousDays(string $start, string $end, CompareAlign $align): array
    {
        $first = Day::of($start);
        $last = Day::of($end);
        $days = (int) $first->diffInDays($last) + 1;

        return self::shifted($first, $last, $align === CompareAlign::Weekday ? (int) ceil($days / 7) * 7 : $days);
    }

    /**
     * Previous Year: by Day of Week the same ISO week and weekday a year before (D7), so after a 53-week year it is
     * not simply 52 weeks back; week 53, which the year before lacks, goes 52 weeks back, into the year's own first
     * week (HITL 40). By Exact Date the same dates, 29 February meeting the 28th. A run of whole months meets the same
     * months either way.
     *
     * @return array{0: string, 1: string}
     */
    public static function yearBefore(string $start, string $end, CompareAlign $align): array
    {
        if ($align === CompareAlign::Date || self::isWholeMonths($start, $end)) {
            return PeriodToken::previousYear($start, $end);
        }

        $first = Day::of($start);
        $days = (int) $first->diffInDays(Day::of($end));
        $year = $first->isoWeekYear() - 1;
        $from = $first->isoWeek() > CarbonImmutable::create($year, 12, 28, 0, 0, 0, 'UTC')->isoWeek()
            ? $first->subWeeks(52)
            : $first->setISODate($year, $first->isoWeek(), $first->dayOfWeekIso);

        return [$from->toDateString(), $from->addDays($days)->toDateString()];
    }

    /**
     * Whether Previous Period would equal Previous Year, so it is not offered (D8): Year to Date (from 1 January to
     * today, past January, where This Month names it), twelve whole months, a whole year.
     */
    public static function previousIsYear(string $start, string $end, DateTimeInterface $today): bool
    {
        $first = Day::of($start);
        $last = Day::of($end);

        if (self::isWholeMonths($start, $end)
            && ($last->year - $first->year) * 12 + $last->month - $first->month + 1 === 12) {
            return true;
        }

        return $first->month === 1 && $first->day === 1
            && $end === $today->format('Y-m-d')
            && (int) $today->format('n') > 1;
    }

    /**
     * Whether a range runs from a month's first day to today, as This Month and Year to Date do: they are matched by
     * Exact Date unless Match By says otherwise (HITL 39), every other period by Day of Week (D11).
     */
    public static function isToDate(string $start, string $end, DateTimeInterface $today): bool
    {
        return $start !== $end && Day::of($start)->day === 1 && $end === $today->format('Y-m-d');
    }

    /** The match a period opens on: Exact Date to date (This Month, Year to Date), else Day of Week. */
    public static function defaultAlign(string $start, string $end, DateTimeInterface $today): CompareAlign
    {
        return self::isToDate($start, $end, $today) ? CompareAlign::Date : CompareAlign::Weekday;
    }

    /** Whether a range runs from a month's first day to a month's last. */
    public static function isWholeMonths(string $start, string $end): bool
    {
        return Day::of($start)->day === 1 && Day::of($end)->isLastOfMonth();
    }

    /** @return array{0: string, 1: string} */
    private static function shifted(CarbonImmutable $first, CarbonImmutable $last, int $back): array
    {
        return [$first->subDays($back)->toDateString(), $last->subDays($back)->toDateString()];
    }
}

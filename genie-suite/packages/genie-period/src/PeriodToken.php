<?php

namespace Genie\Period;

/**
 * A date range as one short URL value, the shortest form that fits: `2026-07-14` (a day), `2026-07` (a whole month)
 * or `2026-07-13..2026-07-19` (any other range, such as a week). The client writes the same tokens
 * (`formatPeriodToken` in `@genie/ui/lib/period`).
 */
final class PeriodToken
{
    /**
     * The range a token stands for, earliest day first, or null when it is not one.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function parse(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }

        if (preg_match('/^(.+)\.\.(.+)$/', $token, $match)) {
            $start = Day::strict($match[1]);
            $end = Day::strict($match[2]);

            if ($start === null || $end === null) {
                return null;
            }

            return $start->lte($end)
                ? [$start->toDateString(), $end->toDateString()]
                : [$end->toDateString(), $start->toDateString()];
        }

        $day = Day::strict($token);

        if ($day !== null) {
            return [$day->toDateString(), $day->toDateString()];
        }

        $month = preg_match('/^\d{4}-\d{2}$/', $token) ? Day::strict($token.'-01') : null;

        return $month === null ? null : [$month->toDateString(), $month->endOfMonth()->toDateString()];
    }

    public static function format(string $start, string $end): string
    {
        if ($start === $end) {
            return $start;
        }

        if (self::isWholeMonth($start, $end)) {
            return substr($start, 0, 7);
        }

        return $start.'..'.$end;
    }

    /** What the range is: one day (`daily`), a Monday-to-Sunday week (`weekly`), a whole month (`monthly`), or `custom`. */
    public static function periodFor(string $start, string $end): string
    {
        if ($start === $end) {
            return 'daily';
        }

        if (self::isWholeMonth($start, $end)) {
            return 'monthly';
        }

        $first = Day::of($start);

        if ($first->isMonday() && $first->addDays(6)->toDateString() === $end) {
            return 'weekly';
        }

        return 'custom';
    }

    /**
     * The same days a year earlier; 29 February falls back to the 28th.
     *
     * @return array{0: string, 1: string}
     */
    public static function previousYear(string $start, string $end): array
    {
        return [
            Day::of($start)->subYearNoOverflow()->toDateString(),
            Day::of($end)->subYearNoOverflow()->toDateString(),
        ];
    }

    private static function isWholeMonth(string $start, string $end): bool
    {
        $first = Day::of($start);

        return $first->day === 1 && $first->endOfMonth()->toDateString() === $end;
    }
}

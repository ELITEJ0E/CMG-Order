<?php

namespace App\Segments;

/**
 * When in the day a Visit was (slice 12, D14), as dbt's `cdp_day_part` gives it in Malaysian time, on prototype v1.1's
 * hours (W7b): breakfast from 07:00, lunch from 11:00, tea from 15:00, dinner from 17:00 and supper from 21:00 until
 * 07:00. v1.1 starts lunch at 11:30 and ends Late night at close; the half hour before is lunch's and the hours to
 * 07:00 Late night's, so every order has one (deviations.md). The same for every Tenant. The cases are in the day's
 * order. Staff see v1.1's names (label()): `dinner` is Evening and `supper` Late night; the keys stay, as saved
 * Segment rules and the warehouse hold them.
 */
enum DayPart: string
{
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';
    case Tea = 'tea';
    case Dinner = 'dinner';
    case Supper = 'supper';

    /**
     * Its name, as the export writes it (the pages word it themselves, `dayPartLabel`).
     */
    public function label(): string
    {
        return match ($this) {
            self::Dinner => 'Evening',
            self::Supper => 'Late night',
            default => ucfirst($this->value),
        };
    }

    /**
     * The Day Part of a timestamp column, in SQL (All Transactions, slice 12d): the same hours as dbt's `cdp_day_part`.
     */
    public static function sql(string $column): string
    {
        $time = "({$column} at time zone 'Asia/Kuala_Lumpur')::time";

        return <<<SQL
            (case
                when {$time} < time '07:00' then 'supper'
                when {$time} < time '11:00' then 'breakfast'
                when {$time} < time '15:00' then 'lunch'
                when {$time} < time '17:00' then 'tea'
                when {$time} < time '21:00' then 'dinner'
                else 'supper'
            end)
            SQL;
    }

    /**
     * The Day Part with most Visits: the earlier in the day on a tie, and none without a Visit.
     *
     * @param  array<string, int>  $visits  by Day Part
     */
    public static function main(array $visits): ?self
    {
        $main = null;

        foreach (self::cases() as $part) {
            if (($visits[$part->value] ?? 0) > ($main === null ? 0 : $visits[$main->value])) {
                $main = $part;
            }
        }

        return $main;
    }
}

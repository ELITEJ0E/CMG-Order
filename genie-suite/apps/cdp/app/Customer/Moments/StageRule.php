<?php

namespace App\Customer\Moments;

use App\Analytics\Stage;
use Carbon\CarbonImmutable;

/**
 * A Member's Lifecycle Stage from their rhythm on a given day (slice 15, D5): the PHP side of dbt's
 * `cdp_lifecycle_stage` (`data-pipeline/dbt/shared/macros/lifecycle_stage.sql`), so All Members can show it live.
 * The two must agree; `rhythms:check` compares them each night on the warehouse's as-of date.
 *
 * - The stage gap is the Usual Gap held between 7 and 45 days, or 14 days while there is none (one day visited).
 * - Active up to 2× the stage gap days quiet, Lapsing up to 3×, At risk up to 4×, then Dormant; each limit at most
 *   180 days. A Member who never visited has no rhythm.
 */
final class StageRule
{
    public const int UNKNOWN_GAP_DAYS = 14;

    public const int MAX_QUIET_DAYS = 180;

    /** The most stage gaps quiet a Member stays in each stage. */
    private const array TIMES = ['active' => 2, 'lapsing' => 3, 'at_risk' => 4];

    /**
     * @param  string|null  $usualGapDays  one decimal, as `member_rhythms` has it
     */
    public static function of(?CarbonImmutable $lastVisitOn, ?string $usualGapDays, CarbonImmutable $on): Stage
    {
        if ($lastVisitOn === null) {
            return Stage::NeverVisited;
        }

        // Calendar days apart, whatever timezone each day was read in: a date read in UTC against the business day's
        // midnight in Kuala Lumpur would otherwise come up a day short.
        $quiet = (int) CarbonImmutable::parse($lastVisitOn->toDateString())->diffInDays(CarbonImmutable::parse($on->toDateString()), absolute: false);
        $gap = $usualGapDays === null ? self::UNKNOWN_GAP_DAYS : min(max((float) $usualGapDays, Rhythm::MIN_GAP_DAYS), Rhythm::MAX_GAP_DAYS);
        $lastDay = fn (string $stage): int => min((int) floor(self::TIMES[$stage] * $gap), self::MAX_QUIET_DAYS);

        return match (true) {
            $quiet > $lastDay('at_risk') => Stage::Dormant,
            $quiet > $lastDay('lapsing') => Stage::AtRisk,
            $quiet > $lastDay('active') => Stage::Lapsing,
            default => Stage::Active,
        };
    }

    /**
     * The same rule in SQL, over a `member_rhythms` row that may be missing (a Member who never visited). The day is
     * written into the SQL as a date literal, from a date, so it needs no binding.
     */
    public static function sql(CarbonImmutable $on, string $rhythms = 'member_rhythms'): string
    {
        $quiet = "(date '{$on->toDateString()}' - {$rhythms}.last_visit_on)";
        $gap = sprintf(
            '(case when %1$s.usual_gap_days is null then %2$d else least(greatest(%1$s.usual_gap_days, %3$d), %4$d) end)',
            $rhythms, self::UNKNOWN_GAP_DAYS, Rhythm::MIN_GAP_DAYS, Rhythm::MAX_GAP_DAYS,
        );
        $lastDay = fn (string $stage): string => sprintf('least(floor(%d * %s)::integer, %d)', self::TIMES[$stage], $gap, self::MAX_QUIET_DAYS);

        return "(case
            when {$rhythms}.last_visit_on is null then 'never_visited'
            when {$quiet} > {$lastDay('at_risk')} then 'dormant'
            when {$quiet} > {$lastDay('lapsing')} then 'at_risk'
            when {$quiet} > {$lastDay('active')} then 'lapsing'
            else 'active'
        end)";
    }
}

<?php

namespace App\Automations;

/**
 * When an Automation goes out after its trigger (CDP prototype v1.1, K8a), with its `timing_value` in days or %.
 * Each trigger takes some of them (AutomationTrigger::timings()).
 */
enum AutomationTiming: string
{
    /** As the Moment happens: when they joined, completed their profile, reached a tier, became Lapsing. */
    case RightAway = 'right_away';

    /** `timing_value` days after the Moment. */
    case DaysAfter = 'days_after';

    /** `timing_value` days before the day: a birthday, the day points expire. */
    case DaysBefore = 'days_before';

    /** On the birthday. */
    case OnTheDay = 'on_the_day';

    /** The 1st of the birthday month. */
    case MonthStart = 'month_start';

    /** When within `timing_value` % of the points the next tier needs. */
    case Within = 'within';

    /**
     * Whether it is counted in days, so it may go out at a set Send At time (the prototype's `dayBased`).
     */
    public function inDays(): bool
    {
        return in_array($this, [self::DaysAfter, self::DaysBefore, self::OnTheDay, self::MonthStart], true);
    }
}

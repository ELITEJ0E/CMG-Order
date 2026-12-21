<?php

namespace App\Customer\Loyalty;

use Carbon\CarbonImmutable;

/**
 * The qualifying points a tier is counted on (HITL 35): the 12 months up to the day, or the calendar year. A calendar
 * year's tier holds through the next: a Member counts the higher of last year's points and this year's so far.
 */
enum TierPeriod: string
{
    case Rolling12 = 'rolling_12';
    case CalendarYear = 'calendar_year';

    /**
     * The business days whose orders count on the day, as [first, last] pairs: the Member counts the highest of them.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function windows(CarbonImmutable $today): array
    {
        return match ($this) {
            self::Rolling12 => [[$today->subMonthsNoOverflow(ProgrammeVersion::TIER_MONTHS)->addDay(), $today]],
            self::CalendarYear => [
                [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay()],
                [$today->startOfYear(), $today],
            ],
        };
    }

    /**
     * The window a new order adds to: the one the next tier is reached in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function growing(CarbonImmutable $today): array
    {
        $windows = $this->windows($today);

        return $windows[array_key_last($windows)];
    }
}

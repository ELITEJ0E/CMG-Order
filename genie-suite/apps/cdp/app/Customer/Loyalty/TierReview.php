<?php

namespace App\Customer\Loyalty;

use Carbon\CarbonImmutable;

/**
 * How often tiers are reviewed (HITL 35): on the first business day of each month, of each quarter (January, April,
 * July and October) or of each year. A Member is reviewed on the first review day once their tier's 12 months are up.
 */
enum TierReview: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    /** Months between review days. */
    private function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
        };
    }

    /**
     * The latest review day on or before the day. The daily run reviews every Member due by it, so a day the run
     * missed is made up the next day.
     */
    public function lastOnOrBefore(CarbonImmutable $day): CarbonImmutable
    {
        $month = intdiv($day->month - 1, $this->months()) * $this->months() + 1;

        return $day->setDate($day->year, $month, 1)->startOfDay();
    }

    /**
     * The first review day after the day.
     */
    public function nextAfter(CarbonImmutable $day): CarbonImmutable
    {
        return $this->lastOnOrBefore($day)->addMonthsNoOverflow($this->months());
    }
}

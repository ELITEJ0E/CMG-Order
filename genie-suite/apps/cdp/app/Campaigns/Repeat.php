<?php

namespace App\Campaigns;

use App\Customer\BusinessDay;
use Carbon\CarbonImmutable;

/**
 * A repeating Campaign's rhythm (`campaign-builder.html` When: Repeat, Weekly or Monthly): each send a week or a
 * month after the one before, at the same Malaysian time, until the Campaign's end date.
 */
enum Repeat: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    /** The latest a repeating Campaign may end: 92 days after its first send (the builder's "within 3 months"). */
    public const int MOST_DAYS = 92;

    /**
     * The send after one at `$sendAt`, in Malaysian time; a month from the 31st lands on the month's last day.
     */
    public function after(CarbonImmutable $sendAt): CarbonImmutable
    {
        $local = $sendAt->setTimezone(BusinessDay::TIMEZONE);

        return ($this === self::Weekly ? $local->addWeek() : $local->addMonthNoOverflow())->utc();
    }
}

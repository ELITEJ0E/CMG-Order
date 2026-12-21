<?php

namespace App\Customer\Vouchers;

use Carbon\CarbonImmutable;

/**
 * The period a Voucher's uses per Member are counted in (HITL 31), by Malaysian business day (BusinessDay): in total,
 * a day, a week from Monday to Sunday, or a calendar month.
 */
enum UsesPeriod: string
{
    case Total = 'total';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    /**
     * The first business day of the period that has the day in it; null for in total.
     */
    public function firstDay(CarbonImmutable $day): ?CarbonImmutable
    {
        return match ($this) {
            self::Total => null,
            self::Day => $day->startOfDay(),
            self::Week => $day->startOfWeek(CarbonImmutable::MONDAY),
            self::Month => $day->startOfMonth(),
        };
    }
}

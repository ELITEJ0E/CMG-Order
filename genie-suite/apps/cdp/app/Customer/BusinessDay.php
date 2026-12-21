<?php

namespace App\Customer;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The Tenants trade in Malaysia, so their days are Malaysian (MYT), as Genie POS's `business_date` is: a tier is
 * reached on a day, and points expire on one.
 */
final class BusinessDay
{
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * The Malaysian day a moment falls on, as a date at midnight (no time zone of its own to carry), like the dates
     * read from the database.
     */
    public static function on(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->toDateString());
    }
}

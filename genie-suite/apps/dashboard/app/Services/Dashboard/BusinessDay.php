<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Carbon;

/**
 * Business dates follow the merchants' local calendar (dbt's
 * var('business_timezone')), while the app runs in UTC, where today is still
 * yesterday until 08:00 in Kuala Lumpur.
 */
final class BusinessDay
{
    /** Today's business date, at midnight in the app's timezone like the dates the marts hold. */
    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(config('dashboard.business_timezone'))->toDateString());
    }
}

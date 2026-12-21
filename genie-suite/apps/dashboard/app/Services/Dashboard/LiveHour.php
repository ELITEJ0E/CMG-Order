<?php

namespace App\Services\Dashboard;

use App\Models\Marts\HourlySalesByOutlet;
use Illuminate\Support\Carbon;

/**
 * The hour today's figures reach: the latest hour of the business date any
 * of the Tenant's outlets has sales in, or before the first sale, the hour it
 * is now in the merchants' timezone. A day compared with Today is read
 * through the same hour (HITL 39): at 11:42am, hours 0 to 11, so up to 12pm.
 * Tenant-wide, so a filter on a quiet outlet or order type does not cut the
 * comparison short. Read once per request (scoped binding).
 */
final class LiveHour
{
    /** @var array<int, int> */
    private array $hours = [];

    public function for(int $tenantId): int
    {
        return $this->hours[$tenantId] ??= $this->read($tenantId);
    }

    /**
     * The hour a day compared with Today runs to (12 for hours 0 to 11, "to
     * 12:00pm"), or null once it covers the whole day.
     */
    public function comparedTo(int $tenantId): ?int
    {
        $end = $this->for($tenantId) + 1;

        return $end < 24 ? $end : null;
    }

    private function read(int $tenantId): int
    {
        $hour = HourlySalesByOutlet::forTenant($tenantId)
            ->where('business_date', BusinessDay::today()->toDateString())
            ->max('hour');

        return $hour === null
            ? Carbon::now(config('dashboard.business_timezone'))->hour
            : (int) $hour;
    }
}

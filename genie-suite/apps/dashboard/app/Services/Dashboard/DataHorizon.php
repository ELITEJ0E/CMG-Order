<?php

namespace App\Services\Dashboard;

use App\Models\Marts\DailySalesByOutlet;
use App\Services\Sync\TenantSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PDOException;

/**
 * The first business date the Tenant has figures for: the Period filter's
 * "Data available" caption and the calendar's lower bound. Read from the
 * daily sales mart, the widest the Dashboard reads, and cached per Tenant
 * under its last successful Sync, so a Sync that loads older days moves it.
 * While the Tenant's Syncs can't be read, the mart is read uncached.
 */
final class DataHorizon
{
    /** A day at most between reads, for figures loaded outside a Sync. */
    private const TTL_SECONDS = 86_400;

    public function __construct(private readonly TenantSync $sync) {}

    public function firstDay(int $tenantId): ?string
    {
        try {
            $refreshedAt = $this->sync->refreshedAt($tenantId);
        } catch (PDOException $exception) {
            report($exception);

            return $this->read($tenantId);
        }

        $key = sprintf('dashboard:data-horizon:%d:%s', $tenantId, $refreshedAt ?? 'never');

        // An empty string stands for "no figures", which Cache cannot store as null.
        $day = Cache::remember($key, self::TTL_SECONDS, fn (): string => $this->read($tenantId) ?? '');

        return $day === '' ? null : $day;
    }

    private function read(int $tenantId): ?string
    {
        $first = DailySalesByOutlet::forTenant($tenantId)
            ->min('business_date');

        return $first === null ? null : Carbon::parse($first)->toDateString();
    }
}

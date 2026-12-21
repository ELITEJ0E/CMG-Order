<?php

namespace App\Customer\Consumer;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The days a Member used the mobile app or the mini program (HITL 14, group D2), for the Acquisition Funnel's App
 * Users. The CDP keeps no session, so a day counts when the Member signs in through a backend, or when the app's
 * backend calls for them by their `member_id`. Each is written once a day per client; a cache key spares the database
 * the repeats of a busy day.
 */
final class AppDays
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    public function record(string $memberId, ConsumerClient $client): void
    {
        $tenantId = $this->tenant->id();
        $today = BusinessDay::today();
        $key = "app-day:{$tenantId}:{$memberId}:{$client->value}:{$today->toDateString()}";

        if (! Cache::add($key, true, $today->addDay()->setTimezone('UTC'))) {
            return;
        }

        // A day not written is a figure a little low, never a Member's request refused: the next call writes it.
        try {
            CustomerDatabase::connection()->table('member_app_days')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'member_id' => $memberId,
                'client' => $client->value,
                'used_on' => $today->toDateString(),
                'recorded_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Cache::forget($key);
            report($exception);
        }
    }
}

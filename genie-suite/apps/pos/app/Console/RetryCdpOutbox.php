<?php

namespace App\Console;

use App\Cdp\CdpOutbox;
use App\Cdp\DeliverCdpEvents;
use App\Models\CdpOutboxRow;
use App\Outbox\OutboxStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * After an incident: puts the events given up for the CDP (B11; `failed`) back to be sent, with a fresh 7 days. A
 * capture forgotten when its event was given up is not back: that order goes as a walk-in.
 */
#[Signature('pos:cdp-outbox-retry {--tenant= : Only this Tenant\'s events}')]
#[Description('Send the events given up for the CDP again')]
final class RetryCdpOutbox extends Command
{
    public function handle(): int
    {
        $failed = CdpOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Failed)
            ->when($this->option('tenant') !== null, fn ($query) => $query->where('tenant_id', (int) $this->option('tenant')));
        $tenants = (clone $failed)->distinct()->pluck('tenant_id');

        $count = $failed->update([
            'status' => OutboxStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => now(),
            'give_up_at' => now()->addDays(CdpOutbox::GIVE_UP_DAYS),
            'last_error' => null,
            'updated_at' => now(),
        ]);

        foreach ($tenants as $tenantId) {
            DeliverCdpEvents::dispatch($tenantId);
        }

        $this->components->info("{$count} event(s) put back to be sent to the CDP.");

        return self::SUCCESS;
    }
}

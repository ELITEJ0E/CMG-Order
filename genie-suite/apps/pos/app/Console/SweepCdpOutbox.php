<?php

namespace App\Console;

use App\Cdp\DeliverCdpEvents;
use App\Cdp\MemberCaptures;
use App\Models\CdpOutboxRow;
use App\Outbox\OutboxStatus;
use App\Tenancy\PosTenants;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Every minute (routes/console.php): sends each Tenant's due events to the CDP (B11), in case no command since has.
 * At most hourly per Tenant, puts its parked events back to be sent when it has the CDP again; parked events count
 * toward their 7 days, and are given up after them.
 */
#[Signature('pos:cdp-outbox')]
#[Description('Send the events due to the CDP, and try parked ones again hourly')]
final class SweepCdpOutbox extends Command
{
    public const UNPARK_EVERY_SECONDS = 3600;

    public function handle(PosTenants $tenants, MemberCaptures $captures): int
    {
        $this->giveUpParked($captures);

        $parked = CdpOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Parked)->distinct()->pluck('tenant_id');
        foreach ($parked as $tenantId) {
            if (! Cache::add("cdp:unpark:{$tenantId}", true, self::UNPARK_EVERY_SECONDS)) {
                continue;
            }
            try {
                $offered = $tenants->hasCdp($tenantId);
            } catch (TenantDirectoryUnavailable) {
                continue;
            }
            if ($offered) {
                CdpOutboxRow::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $tenantId, 'status' => OutboxStatus::Parked])
                    ->update(['status' => OutboxStatus::Pending, 'next_attempt_at' => now(), 'updated_at' => now()]);
            }
        }

        $due = CdpOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Pending)->where('next_attempt_at', '<=', now())->distinct()->pluck('tenant_id');
        foreach ($due as $tenantId) {
            DeliverCdpEvents::dispatch($tenantId);
        }

        return self::SUCCESS;
    }

    private function giveUpParked(MemberCaptures $captures): void
    {
        $expired = CdpOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Parked)->where('give_up_at', '<=', now())->get();

        foreach ($expired as $row) {
            Log::critical('Gave up sending an event to the CDP after 7 days parked', ['tenant_id' => $row->tenant_id, 'event_id' => $row->event_id, 'event_type' => $row->event_type, 'order_id' => $row->order_id]);
            $row->forceFill(['status' => OutboxStatus::Failed, 'last_error' => 'parked'])->save();

            $capture = $row->event_type === 'OrderCompleted' ? ($row->payload['member']['capture'] ?? null) : null;
            $needed = is_string($capture) && CdpOutboxRow::query()->withoutGlobalScope('tenant')
                ->where(['tenant_id' => $row->tenant_id, 'order_id' => $row->order_id])
                ->whereIn('status', [OutboxStatus::Pending, OutboxStatus::Parked])
                ->where('payload->member->capture', $capture)
                ->exists();
            if (is_string($capture) && ! $needed) {
                $captures->forget($row->tenant_id, $row->order_id);
            }
        }
    }
}

<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the Deliveries held for the quiet hours once they end (slice 10, D10). Claiming sends a Delivery only while
 * it is queued, so a batch queued twice is harmless.
 */
#[Signature('sms:release-held')]
#[Description('Queue the SMS held for the quiet hours whose time has come')]
final class ReleaseHeldSms extends Command
{
    public function handle(): int
    {
        $released = 0;

        SmsDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', SmsDeliveryStatus::Queued->value)
            ->where('held_until', '<=', now())
            ->select(['id', 'tenant_id', 'sms_message_id'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (SmsDelivery $delivery): string => $delivery->tenant_id.':'.$delivery->sms_message_id)
            ->each(function ($deliveries) use (&$released): void {
                foreach ($deliveries->chunk(SmsGateways::BATCH) as $batch) {
                    $ids = $batch->modelKeys();

                    CustomerDatabase::transaction(function () use ($ids): void {
                        SmsDelivery::query()->withoutGlobalScope('tenant')->whereKey($ids)->update(['held_until' => null]);
                    });
                    DeliverSms::dispatch($batch->first()->tenant_id, array_values($ids));
                    $released += count($ids);
                }
            });

        $this->components->info("Queued {$released} held SMS.");

        return self::SUCCESS;
    }
}

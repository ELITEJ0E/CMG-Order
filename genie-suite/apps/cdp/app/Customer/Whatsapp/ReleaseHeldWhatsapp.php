<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerDatabase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the WhatsApp held for the quiet hours or the account's daily limit once their time comes (K2b). Claiming
 * sends a Delivery only while it is queued, so a batch queued twice is harmless; one the limit still holds is held
 * again.
 */
#[Signature('whatsapp:release-held')]
#[Description('Queue the WhatsApp held for the quiet hours or the daily limit whose time has come')]
final class ReleaseHeldWhatsapp extends Command
{
    public function handle(): int
    {
        $released = 0;

        WhatsappDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', WhatsappDeliveryStatus::Queued->value)
            ->where('held_until', '<=', now())
            ->select(['id', 'tenant_id', 'whatsapp_message_id'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (WhatsappDelivery $delivery): string => $delivery->tenant_id.':'.$delivery->whatsapp_message_id)
            ->each(function ($deliveries) use (&$released): void {
                foreach ($deliveries->chunk(WhatsappDeliveries::BATCH) as $batch) {
                    $ids = $batch->modelKeys();

                    CustomerDatabase::transaction(function () use ($ids): void {
                        WhatsappDelivery::query()->withoutGlobalScope('tenant')->whereKey($ids)->update(['held_until' => null]);
                    });
                    DeliverWhatsapp::dispatch($batch->first()->tenant_id, array_values($ids));
                    $released += count($ids);
                }
            });

        $this->components->info("Queued {$released} held WhatsApp.");

        return self::SUCCESS;
    }
}

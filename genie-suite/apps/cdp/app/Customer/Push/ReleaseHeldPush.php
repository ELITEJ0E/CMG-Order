<?php

namespace App\Customer\Push;

use App\Customer\CustomerDatabase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the pushes held for the quiet hours once they end (slice 9c, D13), as sms:release-held does for SMS.
 */
#[Signature('push:release-held')]
#[Description('Queue the pushes held for the quiet hours whose time has come')]
final class ReleaseHeldPush extends Command
{
    public function handle(): int
    {
        $released = 0;

        PushDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', PushDeliveryStatus::Queued->value)
            ->where('held_until', '<=', now())
            ->select(['id', 'tenant_id', 'push_message_id'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PushDelivery $delivery): string => $delivery->tenant_id.':'.$delivery->push_message_id)
            ->each(function ($deliveries) use (&$released): void {
                foreach ($deliveries->chunk(PushGateways::BATCH) as $batch) {
                    $ids = $batch->modelKeys();

                    CustomerDatabase::transaction(function () use ($ids): void {
                        PushDelivery::query()->withoutGlobalScope('tenant')->whereKey($ids)->update(['held_until' => null]);
                    });
                    DeliverPush::dispatch($batch->first()->tenant_id, array_values($ids));
                    $released += count($ids);
                }
            });

        $this->components->info("Queued {$released} held pushes.");

        return self::SUCCESS;
    }
}

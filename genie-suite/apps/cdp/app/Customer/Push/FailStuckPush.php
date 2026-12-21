<?php

namespace App\Customer\Push;

use App\Customer\Messaging\FailStuckSms;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fails the push Deliveries a job claimed but never answered for, because its worker died while sending (slice 9c),
 * as sms:fail-stuck does for SMS. Whether a provider sent it is unknown: it is not sent again, nor by SMS, since it
 * may have been.
 */
#[Signature('push:fail-stuck')]
#[Description('Fail the pushes left sending by a worker that stopped')]
final class FailStuckPush extends Command
{
    public function handle(): int
    {
        $failed = PushDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', PushDeliveryStatus::Sending->value)
            ->where('claimed_at', '<', now()->subMinutes(FailStuckSms::STUCK_AFTER_MINUTES))
            ->update(['status' => PushDeliveryStatus::Failed->value, 'failure' => 'The worker stopped while sending: a provider may or may not have sent it.', 'failed_at' => now()]);

        $this->components->info("Failed {$failed} pushes left sending.");

        return self::SUCCESS;
    }
}

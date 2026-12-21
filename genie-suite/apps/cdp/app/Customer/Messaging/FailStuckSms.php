<?php

namespace App\Customer\Messaging;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fails the Deliveries a job claimed but never answered for, because its worker died while sending (slice 9's
 * follow-up). Left at `sending`, one counts against the Member's frequency cap for ever, and its Broadcast never
 * finishes. Whether the gateway sent it is unknown, and the failure says so: it is not sent again, since it may have
 * been.
 */
#[Signature('sms:fail-stuck')]
#[Description('Fail the SMS left sending by a worker that stopped')]
final class FailStuckSms extends Command
{
    /** Far longer than a job waits on a gateway. */
    public const int STUCK_AFTER_MINUTES = 60;

    public const string FAILURE = 'The worker stopped while sending: the gateway may or may not have sent it.';

    public function handle(): int
    {
        $failed = SmsDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', SmsDeliveryStatus::Sending->value)
            ->where('claimed_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->update(['status' => SmsDeliveryStatus::Failed->value, 'failure' => self::FAILURE, 'failed_at' => now()]);

        $this->components->info("Failed {$failed} SMS left sending.");

        return self::SUCCESS;
    }
}

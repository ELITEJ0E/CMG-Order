<?php

namespace App\Customer\Whatsapp;

use App\Messaging\Whatsapp\WhatsappFailure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fails the WhatsApp Deliveries a job claimed but never answered for, because its worker died while sending (K2b), as
 * sms:fail-stuck does for SMS: left at `sending`, one counts against the frequency cap and the daily limit for ever.
 * It is not sent again, since it may have been.
 */
#[Signature('whatsapp:fail-stuck')]
#[Description('Fail the WhatsApp left sending by a worker that stopped')]
final class FailStuckWhatsapp extends Command
{
    /** Far longer than a job waits on the provider. */
    public const int STUCK_AFTER_MINUTES = 60;

    public const string FAILURE = 'The worker stopped while sending: the provider may or may not have sent it.';

    public function handle(): int
    {
        $failed = WhatsappDelivery::query()->withoutGlobalScope('tenant')
            ->where('status', WhatsappDeliveryStatus::Sending->value)
            ->where('claimed_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->update(['status' => WhatsappDeliveryStatus::Failed->value, 'failure_reason' => WhatsappFailure::Other->value, 'failure' => self::FAILURE, 'failed_at' => now()]);

        $this->components->info("Failed {$failed} WhatsApp left sending.");

        return self::SUCCESS;
    }
}

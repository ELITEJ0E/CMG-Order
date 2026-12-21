<?php

namespace App\Messaging\Whatsapp;

use App\Customer\Whatsapp\WhatsappReports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The fake Meta's delivery reports for one request, as the real ones arrive by the provider's webhook.
 */
final class FakeWhatsappReport implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string|null>  $reports  each message ID, and why it failed, or null when delivered
     */
    public function __construct(public readonly string $gateway, public readonly array $reports)
    {
        $this->onConnection(WhatsappReports::QUEUE);
    }

    public function handle(WhatsappReports $reports): void
    {
        foreach ($this->reports as $messageId => $failure) {
            $reports->apply($this->gateway, (string) $messageId, $failure === null ? null : WhatsappFailure::from($failure));
        }
    }
}

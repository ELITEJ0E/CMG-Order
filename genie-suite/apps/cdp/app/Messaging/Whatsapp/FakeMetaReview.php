<?php

namespace App\Messaging\Whatsapp;

use App\Broadcasting\Whatsapp\TemplateReviews;
use App\Broadcasting\Whatsapp\TemplateStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The fake Meta's review of a template, as the real one arrives by the provider's webhook.
 */
final class FakeMetaReview implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $gateway, public readonly string $providerId, public readonly TemplateStatus $status, public readonly ?string $rejection) {}

    public function handle(TemplateReviews $reviews): void
    {
        $reviews->apply($this->gateway, $this->providerId, $this->status, $this->rejection);
    }
}

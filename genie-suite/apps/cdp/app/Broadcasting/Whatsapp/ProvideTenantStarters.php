<?php

namespace App\Broadcasting\Whatsapp;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A Tenant new to the CDP gets the Beely starter WhatsApp templates (StarterTemplates), queued from its first sign-in
 * so that the provider is never waited on there.
 */
final class ProvideTenantStarters implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $tenantId) {}

    public function handle(StarterTemplates $starters): void
    {
        $starters->provide($this->tenantId);
    }
}

<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A device took, renewed or released a table lease at the outlet: its devices read the leases again
 * (`GET /tables/leases`). A nudge only, with nothing in it.
 */
final readonly class TableLeasesChanged implements ShouldBroadcastNow
{
    public function __construct(public string $outletId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(FeedAdvanced::channel($this->outletId));
    }

    public function broadcastAs(): string
    {
        return 'tables.leases';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }
}

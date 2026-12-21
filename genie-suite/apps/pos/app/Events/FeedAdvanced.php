<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * An outlet's change feed or catalogue moved: its devices read the feed (and the catalogue, when its version is not
 * the one they hold) again. A nudge only (ADR-050): it carries no record, and a device that misses it finds the
 * change on its next poll.
 */
final readonly class FeedAdvanced implements ShouldBroadcastNow
{
    public function __construct(
        public string $outletId,
        public int $head,
        public string $catalogVersion,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(self::channel($this->outletId));
    }

    public function broadcastAs(): string
    {
        return 'feed.advanced';
    }

    /** @return array{head: int, catalog_version: string} */
    public function broadcastWith(): array
    {
        return ['head' => $this->head, 'catalog_version' => $this->catalogVersion];
    }

    /** The outlet's channel, which its devices subscribe to as `private-outlet.{outletId}`. */
    public static function channel(string $outletId): string
    {
        return "outlet.{$outletId}";
    }
}

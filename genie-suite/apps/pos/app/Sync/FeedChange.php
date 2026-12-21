<?php

namespace App\Sync;

/** One record's document after a change, as the feed carries it. */
final readonly class FeedChange
{
    /** @param  array<string, mixed>  $document */
    public function __construct(public string $type, public string $id, public array $document) {}
}

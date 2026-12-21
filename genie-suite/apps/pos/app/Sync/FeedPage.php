<?php

namespace App\Sync;

/** A page of an outlet's change feed, or its snapshot, and the cursor to read on from. */
final readonly class FeedPage
{
    /** @param  list<FeedChange>  $changes */
    public function __construct(public array $changes, public Cursor $cursor, public bool $hasMore, public bool $snapshot) {}
}

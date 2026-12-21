<?php

namespace App\Sync;

/** The answer to a batch: one result per command taken in turn, and the sequence number the server expects next. */
final readonly class BatchResult
{
    /** @param  list<CommandResult>  $results */
    public function __construct(public array $results, public int $nextSequence) {}
}

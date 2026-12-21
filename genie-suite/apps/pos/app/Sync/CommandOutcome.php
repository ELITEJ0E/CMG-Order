<?php

namespace App\Sync;

/**
 * The answer to one command of a batch (POST /api/terminal/v1/sync/commands).
 */
enum CommandOutcome: string
{
    /** Applied: the order changed, and the change is on the outlet's feed. */
    case Accepted = 'accepted';
    /** Not applied, with a code; it still used its sequence number, so the device moves on to the next. */
    case Rejected = 'rejected';
    /** Sent before: answered as the first time (`original_status`, and its code if rejected). */
    case Duplicate = 'duplicate';
    /** Its sequence number was used by another command: the device's outbox is out of step with the server. */
    case SequenceConflict = 'sequence_conflict';
    /** A command before it is missing: the batch stops here, and `next_sequence` says what the server expects. */
    case SequenceGap = 'sequence_gap';
}

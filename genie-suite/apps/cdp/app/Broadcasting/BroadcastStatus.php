<?php

namespace App\Broadcasting;

/**
 * Where a Campaign's Broadcast stands (slice 10b, D11). An Automation run's is recorded as sent.
 */
enum BroadcastStatus: string
{
    /** Waiting for its time; staff can still change or cancel it. */
    case Scheduled = 'scheduled';

    /** Its time came: the Audience Snapshot, the Voucher and the SMS are under way. */
    case Sending = 'sending';

    case Sent = 'sent';

    case Cancelled = 'cancelled';

    /** Refused at its time, with the reason, before any Voucher or SMS went out. */
    case Failed = 'failed';

    /**
     * Yet to send: what has not happened yet still will.
     */
    public function isPending(): bool
    {
        return $this === self::Scheduled || $this === self::Sending;
    }
}

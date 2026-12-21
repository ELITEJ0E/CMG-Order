<?php

namespace App\Customer\Messaging;

/**
 * Where one SMS to one Member stands (slice 9, B5).
 */
enum SmsDeliveryStatus: string
{
    /** Waiting for its job. */
    case Queued = 'queued';
    /** Claimed by a job and handed to a gateway; never sent again, even if the job dies here. */
    case Sending = 'sending';
    /** A gateway accepted it; no report from the telco yet. */
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    /** Not sent: the Member had no SMS consent when the job ran, or was over the frequency cap (its SkipReason). */
    case Skipped = 'skipped';
}

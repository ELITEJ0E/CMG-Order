<?php

namespace App\Customer\Push;

/**
 * Where one push to one Member stands (slice 9c, D10). There is no delivered: neither FCM nor APNs tells the sender.
 */
enum PushDeliveryStatus: string
{
    /** Waiting for its job. */
    case Queued = 'queued';

    /** Claimed by a job and handed to the providers; never sent again, even if the job dies here. */
    case Sending = 'sending';

    /** A provider accepted it for at least one of the Member's phones. */
    case Sent = 'sent';

    /** Every phone refused it, or the providers never took it. */
    case Failed = 'failed';

    /** Not sent: why is its SkipReason. */
    case Skipped = 'skipped';
}

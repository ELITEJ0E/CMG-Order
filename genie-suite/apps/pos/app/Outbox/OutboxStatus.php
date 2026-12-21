<?php

namespace App\Outbox;

/**
 * Where a row of a transactional outbox is (B11's `cdp_outbox`, B14a's `einvoice_outbox`): waiting to be sent
 * (`pending`, maybe in backoff), done (`delivered`: the CDP took the event, or LHDN the submission or its answer),
 * refused for good (`rejected`, a POS bug), held while the far side will not take it (`parked`: a Tenant without the
 * CDP, MyInvois credentials missing), or given up (`failed`, until its retry command).
 */
enum OutboxStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Rejected = 'rejected';
    case Parked = 'parked';
    case Failed = 'failed';

    /** Still to reach the far side: an order's later events wait behind it. */
    public function holdsLater(): bool
    {
        return in_array($this, [self::Pending, self::Parked, self::Failed], true);
    }
}

<?php

namespace App\Customer\Vouchers;

/**
 * Where a Voucher stands (ADR-041): Create Voucher makes it active, and Save as Draft keeps an unfinished one as a draft
 * (§3); staff pause and resume an active one, and end it for good.
 */
enum VoucherStatus: string
{
    /** An unfinished save, which may lack its terms: never issued, tested or offered until it is created. */
    case Draft = 'draft';

    /** Issued by Campaigns, Automations and Rewards; its copies can be used. */
    case Active = 'active';

    /** Not issued for now, but the copies Members hold can still be used. */
    case Paused = 'paused';

    /** Not issued, and its unused copies leave the Wallets. Final. */
    case Ended = 'ended';

    /** Whether copies Members hold can still be held on an order. */
    public function copiesUsable(): bool
    {
        return $this === self::Active || $this === self::Paused;
    }
}

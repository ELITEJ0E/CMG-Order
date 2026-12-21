<?php

namespace App\Customer\Referrals;

use RuntimeException;

/**
 * A friend can't join with the referral code: no Member has it, referrals are off, or its Member may not refer now.
 */
final class CannotRefer extends RuntimeException
{
    /**
     * @param  'referral_code_unknown'|'referral_code_closed'  $reason
     */
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}

<?php

namespace App\Billing;

/**
 * Before billing exists (the user, 2026-11-30): the CDP records each message's cost and shows the spend, and every
 * send is allowed.
 */
final class NoBilling implements PaymentCheck
{
    public function allows(int $tenantId, int $sen): bool
    {
        return true;
    }
}

<?php

namespace App\Billing;

/**
 * Asked once before a send goes out, with what it will cost at most (CDP prototype v1.1, K2e). The seam Prepaid
 * Credits come in at: a suite balance, likely kept by the Back Office, once a paid channel is live in production.
 * Until then nothing is billed and every send is paid for (NoBilling).
 */
interface PaymentCheck
{
    /**
     * Whether the Tenant may spend this much, in sen, on one send.
     */
    public function allows(int $tenantId, int $sen): bool;
}

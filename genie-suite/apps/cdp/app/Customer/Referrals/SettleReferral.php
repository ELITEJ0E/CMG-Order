<?php

namespace App\Customer\Referrals;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Brings a referral in line with its friend's orders (D5), as its Tenant, once the order that changed has committed:
 * its job row is in the Customer API's database and commits with the order. The daily run makes up one a job missed.
 */
final class SettleReferral implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** It runs on the Customer API's own queue, whose jobs live in its database (ADR-025). */
    public function __construct(public readonly int $tenantId, public readonly int $referralId)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    public function handle(Referrals $referrals): void
    {
        CurrentTenant::run($this->tenantId, fn () => $referrals->settle($this->referralId));
    }
}

<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Gives the reward on reaching a tier (HITL 40) for one tier change, as its Tenant, once the change has committed:
 * its job row is in the Customer API's database and commits with it. Given once whatever runs it again, as the
 * daily run does for a job that failed.
 */
final class GiveTierReward implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** It runs on the Customer API's own queue, whose jobs live in its database (ADR-025). */
    public function __construct(public readonly int $tenantId, public readonly int $tierChangeId)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    public function handle(TierRewards $rewards): void
    {
        CurrentTenant::run($this->tenantId, function () use ($rewards): void {
            $change = TierChange::query()->find($this->tierChangeId);

            if ($change !== null) {
                $rewards->giveUp($change);
            }
        });
    }
}

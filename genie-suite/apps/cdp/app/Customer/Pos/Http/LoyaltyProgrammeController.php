<?php

namespace App\Customer\Pos\Http;

use App\Customer\Loyalty\ProgrammeVersion;
use Dedoc\Scramble\Attributes\Group;

/**
 * The Tenant's loyalty programme as the till needs it (contract §3.8).
 */
#[Group('Points')]
final class LoyaltyProgrammeController
{
    /**
     * Get the loyalty programme
     *
     * For the till's labels: whether loyalty is on, the earning rate, the tiers, what Members call points and expiry.
     * Read it at config sync and keep it; send its `ETag` back in `If-None-Match` for a `304` while it is unchanged.
     * It is never needed to work out what an order earns: the CDP does that.
     */
    public function __invoke(): LoyaltyProgrammeResource
    {
        return new LoyaltyProgrammeResource(ProgrammeVersion::current());
    }
}

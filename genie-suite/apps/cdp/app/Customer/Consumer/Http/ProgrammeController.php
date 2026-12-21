<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Loyalty\ProgrammeVersion;
use Dedoc\Scramble\Attributes\Group;

/**
 * The Tenant's loyalty programme as the calling backend needs it (consumer contract §3.2, v0.23): POS's read, plus
 * the points-to-cash terms on the backend's own orders.
 */
#[Group('Points-to-cash', weight: 4)]
final class ProgrammeController
{
    /**
     * Get the loyalty programme
     *
     * What POS's programme read answers (whether loyalty is on, the earning rate, the tiers, what Members call points
     * and expiry), plus `points_to_cash`: the rate and limits points are spent at as money off on this backend's
     * orders, or null when they can't be now. Read it before holding points, to offer the Member the most whole units
     * that fit their `points_available`, the order's `amount_due` and `max_share` of it. Send its `ETag` back in
     * `If-None-Match` for a `304` while it is unchanged. The CDP still checks each hold.
     */
    public function __invoke(): ProgrammeResource
    {
        return new ProgrammeResource(ProgrammeVersion::current());
    }
}

<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Members\Member;
use App\Http\Api\ApiProblem;
use Illuminate\Support\Str;

/**
 * The Member a backend names by the `sub` of the customer's Member Token (ADR-030), which it vouches for (ADR-031).
 * A `member_id` that is not the Tenant's live Member, a deleted one's included (slice 14), is `404 member_not_found`.
 */
final class SignedInMember
{
    /**
     * @throws ApiProblem
     */
    public static function find(string $memberId): Member
    {
        $member = Str::isUuid($memberId) ? Member::query()->find($memberId) : null;

        return $member ?? throw new ApiProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.');
    }
}

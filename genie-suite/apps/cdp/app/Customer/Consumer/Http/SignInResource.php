<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\MemberResource;
use App\Customer\Members\Member;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A signed-in Member, with their Member Token (ADR-030): keep it as the customer's session, and put its `sub` on what
 * is sent for them as `member_id`.
 *
 * @mixin Member
 */
final class SignInResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(Member $member, private readonly string $token, private readonly CarbonImmutable $expires, private readonly ?Referral $referral = null)
    {
        parent::__construct($member);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The Member Token: a JWT signed by the CDP (ES256), checked with the keys at `/.well-known/jwks.json`. Its `sub` is the `member_id`, with `tenant_id`, `aud` (your service client), `iss`, `iat` and `exp`. */
            'token' => $this->token,
            /** @var 'Bearer' */
            'token_type' => 'Bearer',
            /** It cannot be ended early: sign in again after. */
            'expires_at' => $this->expires->toIso8601ZuluString(),
            'member' => new MemberResource($this->resource),
            /**
             * The app only: the referral a new Member joined as with `referral_code` (D5), or null. `pending` waits
             * for their first order of at least `min_order` sen by `expires_on` (null: no limit); `blocked` never
             * rewards, as a check against referring oneself stopped it (`same_phone` or `same_device`).
             *
             * @var array{status: 'pending'|'blocked', blocked_reason: 'same_phone'|'same_device'|null, min_order: int, expires_on: string|null}|null
             */
            'referral' => $this->referral === null ? null : [
                'status' => $this->referral->status === ReferralStatus::Blocked ? 'blocked' : 'pending',
                'blocked_reason' => $this->referral->blocked_reason,
                'min_order' => $this->referral->rules['min_order'],
                'expires_on' => $this->referral->expires_on?->toDateString(),
            ],
        ];
    }
}

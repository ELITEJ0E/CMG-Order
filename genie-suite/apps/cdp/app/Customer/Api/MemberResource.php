<?php

namespace App\Customer\Api;

use App\Customer\Loyalty\MemberStanding;
use App\Customer\Members\Member;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Member as Genie POS and the consumer API's backends see them (the POS contract's §3.1, the consumer contract's
 * §3.1): their first name and loyalty standing only. None receives their phone, email, birthday or other profile
 * fields. Vouchers are in the mobile app's Wallet (slice 7), not here.
 *
 * @mixin Member
 */
final class MemberResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $standing = MemberStanding::of($this->id);

        return [
            'member_id' => $this->id,
            'first_name' => $this->first_name,
            /**
             * The Member's tier, or null while the Tenant's loyalty programme is off. `multiplier_bp` is in basis
             * points: 12500 is 1.25×. `perk` is what the tier gives, in a few words to show the Member, or null when
             * it has none; the tier's Vouchers are in the Member's Wallet.
             *
             * @var array{code: string, name: string, multiplier_bp: int, perk: string|null}|null
             */
            'tier' => $standing->tier === null ? null : ['code' => $standing->tier->code, 'name' => $standing->tier->name, 'multiplier_bp' => $standing->tier->multiplierBp, 'perk' => $standing->tier->perk],
            /**
             * The Points Ledger's balance. Negative when a void or refund took back points already spent: nothing
             * can be spent until later earnings pay it back. 0 while the programme is off.
             */
            'points_balance' => $standing->enabled ? $standing->balance : 0,
            /**
             * Points held on the Member's unpaid mini program orders (points-to-cash).
             */
            'points_held' => $standing->enabled ? $standing->held : 0,
            /**
             * What the Member can spend now, in the mini program: the balance less what is held, never below 0.
             */
            'points_available' => $standing->enabled ? $standing->available() : 0,
            /**
             * The next points to expire, and the day they are gone. Null when none will.
             */
            'points_expiring' => $standing->enabled ? $standing->expiring : null,
            /**
             * What the Tenant's Members call points (HITL 36): `one` for 1, `many` for any other number, such as
             * "point" and "points", or "bean" and "beans". Put it beside every number of points a Member reads.
             *
             * @var array{one: string, many: string}
             */
            'points_name' => $standing->pointsName,
            /**
             * The next tier, and the qualifying points still to earn to reach it: points at the base rate, before a
             * tier's multiplier, in the period the programme counts. Null at the top tier.
             */
            'next_tier' => $standing->nextTier === null ? null : ['code' => $standing->nextTier->code, 'name' => $standing->nextTier->name, 'points_to_go' => $standing->pointsToNextTier],
        ];
    }
}

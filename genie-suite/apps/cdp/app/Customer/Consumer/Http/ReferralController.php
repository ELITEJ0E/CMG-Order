<?php

namespace App\Customer\Consumer\Http;

use App\Customer\BusinessDay;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralInvite;
use App\Customer\Referrals\ReferralReward;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralStatus;
use App\Customer\Vouchers\Voucher;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Refer a Friend (D5), the mobile app's only: the Member's own code, what they and a friend get, and the invites the
 * app counts. A friend joins with the code through `members/verify`'s `referral_code`.
 */
#[Group('Referrals', 'Refer a Friend: a signed-in Member\'s referral code, what they and a friend get, and the invites they send. The mobile app\'s backend only (the mini program gets `403 referrals_app_only`). A friend who signs up in the app with the code (`referral_code` on `members/verify`) joins as their referral; their first order that qualifies rewards both, once. Name the Member by the `sub` of their Member Token.', weight: 4)]
final class ReferralController
{
    /**
     * Show the Member's Refer a Friend
     *
     * Their code, when they may refer now (referrals are on, and they are on a tier allowed): made the first time it is
     * asked for, and the same after. With the rules a friend who joins today is under, and how far the Member has got
     * this calendar year: a referrer rewarded `yearly_cap` times gets nothing more that year, though their friends
     * still do.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function show(string $member, Referrals $referrals): array
    {
        $referrer = SignedInMember::find($member);
        $terms = $referrals->terms();
        $canRefer = $referrals->mayRefer($referrer, $terms);
        $year = BusinessDay::today()->year;
        $rewarded = $referrals->rewardedIn($referrer->id, $year);
        $vouchers = Voucher::query()
            ->whereKey(array_filter([$terms->referrerReward?->voucherId, $terms->memberReward?->voucherId]))
            ->pluck('name', 'id');
        $reward = fn (?ReferralReward $reward): ?array => $reward === null ? null : [
            'kind' => $reward->kind,
            'points' => $reward->points,
            'voucher' => $reward->voucherId === null ? null : ['id' => $reward->voucherId, 'name' => $vouchers[$reward->voucherId] ?? null],
        ];
        $friends = Referral::query()->where('referrer_id', $referrer->id)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['data' => [
            /**
             * Their code, to share; null while they may not refer.
             *
             * @example K7M2QX9P
             */
            'code' => $canRefer ? $referrals->codeFor($referrer) : null,
            /** Whether they may refer now: referrals are on, and they are on the lowest tier allowed or above. */
            'can_refer' => $canRefer,
            /**
             * What a friend who joins today must do, and what each side gets: a Voucher's copy or points, or null for
             * nothing.
             *
             * @var array{min_order: int, within_days: int|null, yearly_cap: int, referrer_reward: array{kind: 'voucher'|'points', points: int|null, voucher: array{id: int, name: string|null}|null}|null, member_reward: array{kind: 'voucher'|'points', points: int|null, voucher: array{id: int, name: string|null}|null}|null}
             */
            'rules' => [
                'min_order' => $terms->minOrder,
                'within_days' => $terms->withinDays,
                'yearly_cap' => $terms->yearlyCap,
                'referrer_reward' => $reward($terms->referrerReward),
                'member_reward' => $reward($terms->memberReward),
            ],
            /**
             * Their friends so far: `joined` all who joined with their code, `rewarded` those whose first order
             * qualified, and `rewarded_this_year` how many rewarded them this calendar year, which the cap counts.
             *
             * @var array{joined: int, waiting: int, rewarded: int, rewarded_this_year: int}
             */
            'friends' => [
                'joined' => (int) $friends->sum(),
                'waiting' => (int) ($friends[ReferralStatus::Pending->value] ?? 0),
                'rewarded' => (int) ($friends[ReferralStatus::Rewarded->value] ?? 0),
                'rewarded_this_year' => $rewarded,
            ],
        ]];
    }

    /**
     * Count an invite
     *
     * The Member shared their code from Refer a Friend: staff see how many invites were sent. Only the count is kept,
     * never the friend's name or number. Send it once each time they share.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(409, 'referrals_closed', 'The Member may not refer now: referrals are off, or their tier is below the lowest allowed.')]
    public function invite(string $member, Request $request, Referrals $referrals): Response
    {
        $request->validate([
            /** How the app shared it, if it knows. */
            'channel' => ['nullable', Rule::in(ReferralInvite::CHANNELS)],
        ]);
        $referrer = SignedInMember::find($member);

        if (! $referrals->mayRefer($referrer, $referrals->terms())) {
            throw new ApiProblem(409, 'referrals_closed', 'The Member may not refer now.');
        }

        $referrals->recordInvite($referrer, $request->input('channel'));

        return response()->noContent();
    }
}

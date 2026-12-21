<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Rewards\ExchangeReward;
use App\Customer\Rewards\RewardShop;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The reward shop (slice 13d, ADR-032), for the mobile app's backend only (R9): a signed-in Member exchanges points
 * for a Reward, a Voucher the Tenant offers for points, and a copy of it goes in their Wallet.
 */
#[Group('Rewards', 'For the mobile app\'s backend only (client `genie-mobile-app`). The reward shop: a signed-in Member exchanges points for a Reward, one of the Tenant\'s Vouchers offered for points. The points are spent at once, and a copy of the Voucher goes in the Member\'s Wallet, to use like any other.', weight: 6)]
final class RewardsController
{
    /**
     * List the reward shop
     *
     * The Rewards the Tenant offers now to the Member's Tier, cheapest first, each with the terms of the Voucher it
     * buys and, for the Member, whether they can spend its points now and how many unused copies of its Voucher they
     * hold. Empty while the Tenant's loyalty programme is off, or it does not let Members claim vouchers with points.
     */
    #[RespondsWithProblem(403, 'rewards_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function index(RewardShopRequest $request, RewardShop $shop): AnonymousResourceCollection
    {
        return ShopRewardResource::collection($shop->for(SignedInMember::find($request->string('member_id')->toString())));
    }

    /**
     * Exchange points for a Reward
     *
     * Spends the Reward's points at once and puts a copy of its Voucher in the Member's Wallet: hold it on an order
     * like any other, beside any copies of it the Member holds already. The points are not given back if the copy is
     * never used. Only a Reward offered to the Member's Tier, whose Voucher the Member can use, can be exchanged, up to
     * its `redemptions_per_member` and until its `redeem_until`.
     *
     * @param  int  $reward  The `reward_id`.
     */
    #[Response(201, 'The points are spent, and the copy is in the Wallet.', type: RewardExchangeResource::class)]
    #[RespondsWithProblem(403, 'rewards_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(404, 'reward_not_found', 'The Tenant has no Reward with this `reward_id`.')]
    #[RespondsWithProblem(409, 'loyalty_not_enabled', 'The Tenant\'s loyalty programme is off.')]
    #[RespondsWithProblem(409, 'points_to_voucher_off', 'The Tenant does not let Members claim vouchers with points now.')]
    #[RespondsWithProblem(409, 'reward_unavailable', 'The Tenant no longer offers the Reward, its last day to redeem has passed, or its Voucher ended or expired.')]
    #[RespondsWithProblem(409, 'reward_limit_reached', 'The Member has exchanged the Reward as many times as one Member can (`redemptions_per_member`).')]
    #[RespondsWithProblem(409, 'reward_sold_out', 'The Reward\'s Voucher has no copies left under its cap.')]
    #[RespondsWithProblem(409, 'voucher_limit_reached', 'The Member has as many copies of the Reward\'s Voucher as one Member can be given.')]
    #[RespondsWithProblem(409, 'reward_not_for_tier', 'The Reward is not offered to the Member\'s Tier, which may have changed since the shop was listed.')]
    #[RespondsWithProblem(409, 'reward_not_for_member', 'The Reward\'s Voucher is for some tiers\' or Segments\' Members, and the Member is not among them (`member_not_eligible` in the shop).')]
    #[RespondsWithProblem(409, 'insufficient_points', 'The Member cannot spend that many points now. `points_available` says how many they can.')]
    public function exchange(string $reward, ExchangeRewardRequest $request, ExchangeReward $exchange): JsonResponse
    {
        $member = SignedInMember::find($request->string('member_id')->toString());
        $rewardId = ctype_digit($reward) && strlen($reward) <= 18 ? (int) $reward : throw ExchangeReward::notFound();

        return (new RewardExchangeResource($exchange->handle($member, $rewardId)))->response()->setStatusCode(201);
    }
}

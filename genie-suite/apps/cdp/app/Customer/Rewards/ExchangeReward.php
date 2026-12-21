<?php

namespace App\Customer\Rewards;

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\MemberStanding;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherEligibility;
use App\Customer\Vouchers\VoucherWallets;
use App\Http\Api\ApiProblem;

/**
 * A Member exchanges points for a Reward in the mobile app (slice 13d, D7): the points are spent at once, as a
 * `redeem` entry, and a copy of the Reward's Voucher goes in their Wallet, under the Reward's Voucher Issue, whatever
 * copies they hold already (slice 13e). Only a Reward open to the Member's Tier can be exchanged (D8), whose Voucher
 * the Member is among those who can use (VoucherEligibility), up to its own limit per Member and until its own last
 * day (HITL 45). Spent points are not given back if the copy is never used (R11).
 */
final readonly class ExchangeReward
{
    public function __construct(private PointsLedger $ledger, private VoucherWallets $wallets, private VoucherEligibility $eligibility) {}

    /**
     * @throws ApiProblem when the Reward cannot be exchanged now
     */
    public function handle(Member $member, int $rewardId): RewardExchange
    {
        return CustomerDatabase::transaction(function () use ($member, $rewardId): RewardExchange {
            // The Member's points are locked first, as everything that spends them does: two exchanges, or an exchange
            // and a points-to-cash hold, cannot spend the same points, and a deletion waits.
            $account = MemberPoints::lockFor($member->id);

            if (! Member::query()->whereKey($member->id)->exists()) {
                throw new ApiProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.');
            }

            $programme = ProgrammeVersion::current();

            if (! $programme->enabled) {
                throw new ApiProblem(409, 'loyalty_not_enabled', 'The Tenant\'s loyalty programme is off.');
            }

            if (! $programme->points_to_voucher) {
                throw new ApiProblem(409, 'points_to_voucher_off', 'The Tenant does not let Members claim vouchers with points now.');
            }

            $reward = Reward::query()->lockForUpdate()->find($rewardId) ?? throw self::notFound();
            // Locked so that it is not ended in the meantime, as when a Campaign issues it.
            $voucher = Voucher::query()->lockForUpdate()->findOrFail($reward->voucher_id);
            $reward->setRelation('voucher', $voucher);

            if (! $reward->onSale()) {
                throw new ApiProblem(409, 'reward_unavailable', 'The Reward is no longer offered.');
            }

            // The programme is on, so the standing has a Tier.
            if (! $reward->isFor(MemberStanding::of($member->id)->tier)) {
                throw new ApiProblem(409, 'reward_not_for_tier', 'The Reward is not offered to the Member\'s Tier.');
            }

            // Its Voucher's tiers or Segments, as the shop shows it.
            if (! $this->eligibility->allows($voucher, $member->id)) {
                throw new ApiProblem(409, 'reward_not_for_member', 'The Reward\'s Voucher is for some tiers\' or Segments\' Members, and the Member is not among them.');
            }

            // The Member's points lock keeps two exchanges of theirs from both passing this count.
            if ($reward->redemptionsLeftFor($member->id) === 0) {
                throw new ApiProblem(409, 'reward_limit_reached', "The Member has exchanged the Reward {$reward->redemptions_per_member} times, as many as one Member can.");
            }

            $available = $this->ledger->available($account);

            if ($reward->points > $available) {
                throw new ApiProblem(409, 'insufficient_points', "The Member can spend {$available} points now.", ['points_available' => $available]);
            }

            if ($reward->soldOut()) {
                throw new ApiProblem(409, 'reward_sold_out', 'The Reward\'s Voucher has no copies left.');
            }

            try {
                $copy = $this->wallets->addCopy($voucher, $member->id, IssueSource::reward($reward->id, $reward->name));
            } catch (CannotIssueVoucher) {
                throw new ApiProblem(409, 'voucher_limit_reached', 'The Member has as many copies of the Reward\'s Voucher as one Member can be given.');
            }

            return new RewardExchange($this->ledger->exchange($account, $reward->points, $copy->id), $reward, $copy);
        });
    }

    public static function notFound(): ApiProblem
    {
        return new ApiProblem(404, 'reward_not_found', 'The Tenant has no Reward with this `reward_id`.');
    }
}

<?php

namespace App\Customer\Rewards;

use App\Customer\Loyalty\MemberStanding;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\VoucherEligibility;

/**
 * The mobile app's reward shop for a Member (slice 13d, D8): the Rewards on sale to their Tier (slice 13e, D8),
 * cheapest first, each saying whether the Member can spend its points now, how many unused copies of its Voucher
 * they hold, how many more times they can exchange it under its limit (HITL 45), and, as sold out does, whether they
 * cannot exchange it because they are not among those who can use its Voucher (its tiers or Segments). Empty while
 * the Tenant's loyalty programme is off, or it does not let Members claim vouchers with points (HITL 37).
 */
final readonly class RewardShop
{
    public function __construct(private VoucherEligibility $eligibility) {}

    /**
     * @return list<ShopReward>
     */
    public function for(Member $member): array
    {
        $standing = MemberStanding::of($member->id);

        if (! $standing->enabled || ! ProgrammeVersion::current()->points_to_voucher) {
            return [];
        }

        $available = $standing->available();
        $rewards = Reward::query()->where('active', true)->with('voucher')->orderBy('points')->orderBy('id')->get()
            ->filter(fn (Reward $reward): bool => $reward->onSale() && $reward->isFor($standing->tier));
        // Exchanges the Member made of each limited Reward: their copies under its Voucher Issue, used or not.
        $limited = $rewards->filter(fn (Reward $reward): bool => $reward->redemptions_per_member !== null);
        $made = $limited->isEmpty() ? collect() : MemberVoucher::query()
            ->join('offer_issues', 'offer_issues.id', '=', 'member_vouchers.offer_issue_id')
            ->where('member_vouchers.member_id', $member->id)
            ->whereIn('offer_issues.issue_key', $limited->map(fn (Reward $reward): string => $reward->issueKey()))
            ->groupBy('offer_issues.issue_key')
            ->selectRaw('offer_issues.issue_key, count(*) as copies')
            ->pluck('copies', 'issue_key');
        // Copies given to the Member, not test copies Send to Test Members put in a test Member's Wallet (HITL 63).
        $unused = MemberVoucher::query()
            ->where('member_id', $member->id)
            ->where('status', MemberVoucherStatus::Unused)
            ->where('test', false)
            ->whereIn('voucher_id', $rewards->pluck('voucher_id')->unique())
            ->groupBy('voucher_id')
            ->selectRaw('voucher_id, count(*) as copies')
            ->pluck('copies', 'voucher_id');

        return $rewards
            ->map(fn (Reward $reward): ShopReward => new ShopReward(
                $reward,
                $reward->points <= $available,
                (int) ($unused[$reward->voucher_id] ?? 0),
                $reward->soldOut(),
                $reward->redemptions_per_member === null ? null : max(0, $reward->redemptions_per_member - (int) ($made[$reward->issueKey()] ?? 0)),
                ! $this->eligibility->allows($reward->voucher, $member->id),
            ))
            ->values()->all();
    }
}

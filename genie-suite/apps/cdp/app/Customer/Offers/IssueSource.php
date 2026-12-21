<?php

namespace App\Customer\Offers;

use App\Customer\Loyalty\Tier;
use App\Customer\Loyalty\TierRewardKind;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * What gives an offer (slice 10, D9; slice 13g): a Campaign's Broadcast, to the Members of its Audience Snapshot new
 * to the Campaign (slice 10b, D5), or one run of an Automation; a Reward, one copy of its Voucher per exchange (slice
 * 13d); a tier's rewards (HITL 40); a referral's (D5); a Direct to Wallet Voucher's holds (ADR-049); a promo code batch's
 * collections (ADR-050); in dev, the VoucherSeeder. Its key is unique per Tenant, so issuing again for the same Broadcast
 * or run does nothing more.
 * Issues from before slice 10b are keyed by their Campaign (`campaign:{id}`).
 */
final readonly class IssueSource
{
    private function __construct(
        public string $kind,
        public string $key,
        public string $name,
        public ?int $segmentId = null,
        public ?int $segmentVersionId = null,
        public ?string $segmentName = null,
        public ?CarbonInterface $factsAsOf = null,
        public ?int $userId = null,
    ) {}

    /**
     * A Campaign's Broadcast: its source is the Campaign, by name, and its key the Broadcast.
     */
    public static function broadcast(int $broadcastId, string $campaignName, int $segmentId, int $segmentVersionId, string $segmentName, CarbonInterface $factsAsOf, int $userId): self
    {
        return new self('campaign', 'broadcast:'.$broadcastId, $campaignName, $segmentId, $segmentVersionId, $segmentName, $factsAsOf, $userId);
    }

    public static function automationRun(int $runId, string $automationName): self
    {
        return new self('automation', 'automation-run:'.$runId, $automationName);
    }

    /**
     * A Reward's exchanges (slice 13d, D5): one running issue per Reward, which each exchange adds a copy to.
     */
    public static function reward(int $rewardId, string $rewardName): self
    {
        return new self('reward', 'reward:'.$rewardId, $rewardName);
    }

    /**
     * A tier's reward (HITL 40): one running issue per tier, reward and Voucher, which each Member given it adds a copy
     * to, as a Reward's exchanges do.
     */
    public static function tierReward(TierRewardKind $kind, Tier $tier, int $voucherId): self
    {
        return new self('tier', "tier:{$kind->value}:{$tier->code}:{$voucherId}", match ($kind) {
            TierRewardKind::Up => __(':tier tier: on reaching it', ['tier' => $tier->name]),
            TierRewardKind::Birthday => __(':tier tier: in the birthday month', ['tier' => $tier->name]),
            TierRewardKind::Monthly => __(':tier tier: each month', ['tier' => $tier->name]),
        });
    }

    /**
     * A referral's reward (D5): one running issue per side and Voucher, which each referral that gives it adds a copy
     * to, as a tier's rewards do.
     *
     * @param  'referrer'|'member'  $side
     */
    public static function referral(string $side, int $voucherId): self
    {
        return new self('referral', "referral:{$side}:{$voucherId}", $side === 'referrer' ? __('Referral: for the referrer') : __('Referral: for the new member'));
    }

    /**
     * A Direct to Wallet Voucher (ADR-049): one running issue per Voucher, which each copy made when the app holds it on
     * an order adds to.
     */
    public static function wallet(int $voucherId): self
    {
        return new self('wallet', 'wallet:'.$voucherId, __('Direct to wallet'));
    }

    /**
     * A promo Voucher's code batch (ADR-050): one running issue per batch, which each Member who collects one of its codes
     * in the app adds a copy to. Its key is the batch's (`VoucherCodeBatch::issueKey`), and its name the batch's, as the
     * Codes tab names it.
     */
    public static function promoCode(int $batchId, string $batchName): self
    {
        return new self('promo_code', 'code-batch:'.$batchId, $batchName);
    }

    /**
     * Send to Test Members (HITL 63): staff put the Voucher in the Wallets of the Members with their Test Phones (K2e). Each send is its own issue, with
     * who sent it; its copies are marked as tests.
     */
    public static function test(int $userId): self
    {
        return new self('test', 'test:'.Str::uuid(), __('Test send'), userId: $userId);
    }

    /**
     * Dev data only (VoucherSeeder): an issue to the given Members, as slice 7's issue to a Segment was. Each call is
     * its own issue, so a run reaches the Members who joined since the last.
     */
    public static function seeded(string $name, ?int $userId): self
    {
        return new self('segment', 'seed:'.Str::uuid(), $name, userId: $userId);
    }
}

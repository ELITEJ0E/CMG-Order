<?php

namespace App\Customer\Vouchers;

use App\Campaigns\VoucherCarrier;
use App\Campaigns\VoucherCarriers;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Referrals\ReferralRules;
use App\Customer\Referrals\ReferralTerms;
use App\Customer\Rewards\Reward;

/**
 * Each Voucher's stage (VoucherStage, HITL 104), read for a list of them at once: what gives each comes from the
 * Campaigns and Automations that carry it (VoucherCarriers, the CDP's seam), the Rewards in the shop, the tiers'
 * rewards, the referral rules and a promo Voucher's code batches.
 */
final readonly class VoucherStages
{
    public function __construct(private VoucherCarriers $carriers) {}

    /**
     * @param  iterable<Voucher>  $vouchers
     * @param  array<int, list<VoucherCarrier>>|null  $carriers  their carriers by Voucher ID, when the caller has read
     *                                                           them already (VoucherCarriers::of)
     * @return array<int, VoucherStage> by Voucher ID
     */
    public function of(iterable $vouchers, ?array $carriers = null): array
    {
        $vouchers = collect($vouchers)->keyBy('id');
        $ids = $vouchers->keys()->map(fn ($id): int => (int) $id)->values()->all();
        $carriers ??= $this->carriers->of($ids);
        $rewarded = self::rewarded($ids);

        return $vouchers->map(fn (Voucher $voucher): VoucherStage => VoucherStage::of($voucher, $carriers[$voucher->id] ?? [], isset($rewarded[$voucher->id])))->all();
    }

    /**
     * @param  list<VoucherCarrier>|null  $carriers  its carriers, when the caller has read them already
     */
    public function one(Voucher $voucher, ?array $carriers = null): VoucherStage
    {
        return $this->of([$voucher], $carriers === null ? null : [$voucher->id => $carriers])[$voucher->id];
    }

    /**
     * The Vouchers of these a Reward in the shop (on, and not past its last day to redeem), a tier's reward in the
     * programme in force, or the referral rules give, and the promo Vouchers with a batch of codes to collect (ADR-050).
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private static function rewarded(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $today = BusinessDay::today()->toDateString();
        $shop = Reward::query()->whereIn('voucher_id', $ids)->where('active', true)
            ->where(fn ($query) => $query->whereNull('redeem_until')->orWhereDate('redeem_until', '>=', $today))
            ->pluck('voucher_id');

        $programme = ProgrammeVersion::current();
        $tiers = $programme->enabled
            ? collect($programme->tierList())->flatMap(fn (Tier $tier): array => [$tier->rewardUp, $tier->rewardBirthday, $tier->rewardMonthly])
            : collect();

        $rules = ReferralRules::query()->first();
        $terms = $rules === null ? null : ReferralTerms::of($rules);
        $referrals = $terms?->enabled ? [$terms->referrerReward?->voucherId, $terms->memberReward?->voucherId] : [];

        $codes = VoucherCodeBatch::query()->whereIn('voucher_id', $ids)->distinct()->pluck('voucher_id');

        return $shop->concat($tiers)->concat($referrals)->concat($codes)
            ->filter(fn ($id): bool => $id !== null && in_array((int) $id, $ids, true))
            ->mapWithKeys(fn ($id): array => [(int) $id => true])
            ->all();
    }
}

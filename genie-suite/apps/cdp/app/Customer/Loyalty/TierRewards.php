<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Database\Query\Builder;

/**
 * Tier rewards (HITL 40): the loyalty engine, not an Automation, puts a tier's Vouchers in its Members' Wallets, under
 * the Offers seam as any issue is, with no SMS or push: the copy is in the Wallet the app shows. Each is given once in
 * its time, which a `tier_rewards` row records:
 *
 * - on reaching the tier: once each time a Member moves up to it, at that version's reward, from the order or the
 *   change that took them there (a job), and made up by the daily run for UP_DAYS;
 * - in the birthday month: once a year, from the 1st of the month, at the tier the Member is on when it is given;
 * - each month: once a month, from the 1st, at the tier the Member is on when it is given.
 *
 * Only while the programme is on, and only for a Tenant with the Mobile App, whose Wallet Members see. A reward that
 * can't be given (the Voucher paused, ended or out of copies, the Member at their limit of it) is tried again each day
 * while its time lasts, and an anonymised Member is given nothing.
 */
final class TierRewards
{
    /** How long a reward on reaching a tier that could not be given is tried again for. */
    public const UP_DAYS = 7;

    public function __construct(private readonly VoucherWallets $wallets, private readonly TenantDirectory $directory, private readonly CurrentTenant $tenant) {}

    /**
     * Whether the current Tenant's tiers give their rewards now: it has the Mobile App and its programme is on.
     *
     * @throws TenantDirectoryUnavailable when whether it has the Mobile App can't be known now: the job is tried again,
     *                                    and the daily run goes on to the next Tenant and makes this one up the day after
     */
    public function giving(ProgrammeVersion $programme): bool
    {
        return $programme->enabled && ($this->directory->find($this->tenant->id())?->isEntitledTo(Entitlement::MobileApp) ?? false);
    }

    /**
     * The reward on reaching the tier a change moved the Member to: given when the change took them up, under the
     * version in force then. A change because the programme dropped their tier is not a reaching, nor is moving down.
     */
    public function giveUp(TierChange $change): bool
    {
        $programme = ProgrammeVersion::inForceAt($change->recorded_at);
        $to = $programme->tier($change->to_tier);

        if ($to?->rewardUp === null || ! $this->giving(ProgrammeVersion::current()) || $change->reason === TierChangeReason::Programme) {
            return false;
        }

        if ($change->from_tier !== null) {
            $from = $programme->tier($change->from_tier);

            if ($from === null || $programme->rank($to) <= $programme->rank($from)) {
                return false;
            }
        }

        return $this->give($change->member_id, TierRewardKind::Up, 'change:'.$change->id, $to);
    }

    /**
     * The daily run, for the current Tenant: rewards on reaching a tier in the last UP_DAYS not given yet, then this
     * month's and this birthday month's. Returns how many were given.
     */
    public function run(CarbonImmutable $today): int
    {
        $programme = ProgrammeVersion::current();

        if (! $this->giving($programme)) {
            return 0;
        }

        $given = 0;
        $changes = TierChange::query()
            ->where('recorded_at', '>=', now()->subDays(self::UP_DAYS))
            ->whereNot('reason', TierChangeReason::Programme)
            ->whereNotExists(fn (Builder $query) => $query->from('tier_rewards')
                ->whereColumn('tier_rewards.tenant_id', 'member_tier_changes.tenant_id')
                ->whereColumn('tier_rewards.member_id', 'member_tier_changes.member_id')
                ->where('tier_rewards.kind', TierRewardKind::Up->value)
                ->whereRaw("tier_rewards.period = 'change:' || member_tier_changes.id"))
            ->orderBy('id')
            ->get();

        foreach ($changes as $change) {
            $given += (int) $this->giveUp($change);
        }

        foreach ($programme->tierList() as $tier) {
            $given += $this->giveEach($tier, TierRewardKind::Monthly, $today->format('Y-m'), $today);
            $given += $this->giveEach($tier, TierRewardKind::Birthday, $today->format('Y'), $today);
        }

        return $given;
    }

    /**
     * The tier's monthly or birthday reward to each Member on it who has not had one in this period, whatever tier
     * they had it at: one a month, and one a year in the birthday month.
     */
    private function giveEach(Tier $tier, TierRewardKind $kind, string $period, CarbonImmutable $today): int
    {
        $voucherId = $tier->reward($kind);

        // Whether it can be given at all, before trying it for each Member.
        if ($voucherId === null || ! (Voucher::query()->live()->find($voucherId)?->isIssuable() ?? false)) {
            return 0;
        }

        $due = Member::query()
            ->join('member_points', fn ($join) => $join->on('member_points.member_id', '=', 'members.id')->on('member_points.tenant_id', '=', 'members.tenant_id'))
            ->where('member_points.tier', $tier->code)
            ->when($kind === TierRewardKind::Birthday, fn ($query) => $query->whereRaw('extract(month from members.birthday) = ?', [$today->month]))
            ->whereNotExists(fn (Builder $query) => $query->from('tier_rewards')
                ->whereColumn('tier_rewards.tenant_id', 'members.tenant_id')
                ->whereColumn('tier_rewards.member_id', 'members.id')
                ->where('tier_rewards.kind', $kind->value)
                ->where('tier_rewards.period', $period))
            ->orderBy('members.id')
            ->pluck('members.id');

        $given = 0;

        foreach ($due as $memberId) {
            $given += (int) $this->give($memberId, $kind, $period, $tier);
        }

        return $given;
    }

    /**
     * One reward to one Member, once in its period. The Voucher is locked first, as every copy added under its caps
     * is, so two runs giving the same reward wait on each other and the second finds it given.
     */
    private function give(string $memberId, TierRewardKind $kind, string $period, Tier $tier): bool
    {
        $voucherId = $tier->reward($kind);

        return $voucherId !== null && CustomerDatabase::transaction(function () use ($memberId, $kind, $period, $tier, $voucherId): bool {
            $voucher = Voucher::query()->live()->lockForUpdate()->find($voucherId);

            if ($voucher === null || ! $voucher->isOpen()) {
                return false;
            }

            if (TierReward::query()->where(['member_id' => $memberId, 'kind' => $kind, 'period' => $period])->exists()) {
                return false;
            }

            // An anonymised Member is soft deleted, so not found.
            if (! Member::query()->whereKey($memberId)->exists()) {
                return false;
            }

            try {
                $copy = $this->wallets->addCopy($voucher, $memberId, IssueSource::tierReward($kind, $tier, $voucher->id));
            } catch (CannotIssueVoucher) {
                return false;
            }

            TierReward::query()->create([
                'member_id' => $memberId,
                'kind' => $kind,
                'period' => $period,
                'tier' => $tier->code,
                'voucher_id' => $voucher->id,
                'member_voucher_id' => $copy->id,
                'given_at' => now(),
            ]);

            return true;
        });
    }
}

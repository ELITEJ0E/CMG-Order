<?php

namespace App\Customer\Referrals;

use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\PosOrder;
use App\Customer\Push\PushDevice;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Referrals (CDP hi-fi v1.0 `referral-rules.html`, `referrals.html`; group D5), a Mobile App product: a Member shares
 * their code from Refer a Friend; a friend who signs up in the app with it joins as a referral, under the rules then;
 * their first order that qualifies (at least the minimum after refunds, within the days allowed) rewards both, once,
 * under the Offers seam for a Voucher and in the Points Ledger for points. Then:
 *
 * - a referrer who has had their rewarded referrals for the calendar year gets nothing more that year; the friend is
 *   rewarded all the same, having done what they were asked;
 * - a reward that can't be given (the Voucher paused, ended or out of copies, the Member at their limit of it) is tried
 *   again each day for RETRY_DAYS, then recorded as not given;
 * - a void, or a refund that leaves the order below the minimum, takes both back: an unused copy leaves the Wallet,
 *   points are debited; a copy used already stays used;
 * - checks against referring oneself block a referral when the friend joins: the number was an anonymised Member's,
 *   or the phone is one the referrer uses the app on or one another referral joined on.
 *
 * Only for a Tenant with the Mobile App: codes are the app's, and nothing is given while the Tenant has no app. Turning
 * referrals off stops new sign-ups with a code; friends who joined before still qualify on the rules they joined under.
 */
final class Referrals
{
    /** How long a reward that could not be given is tried again for. */
    public const int RETRY_DAYS = 7;

    /** A code's characters: no 0, O, 1, I or L. */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const int CODE_LENGTH = 8;

    /** The rules' fields that may be empty. */
    private const array NULLABLE = ['min_tier', 'within_days', 'referrer_reward', 'member_reward'];

    public function __construct(
        private readonly VoucherWallets $wallets,
        private readonly PointsLedger $ledger,
        private readonly TenantDirectory $directory,
        private readonly CurrentTenant $tenant,
        private readonly ChangeLog $log,
    ) {}

    /**
     * The current Tenant's rules, or the defaults (off) before staff save any.
     */
    public function terms(): ReferralTerms
    {
        $row = ReferralRules::query()->first();

        return $row === null ? ReferralTerms::defaults() : ReferralTerms::of($row);
    }

    /**
     * Saves the rules, with what changed in the Change Log, and returns its entry: null when nothing changed. They
     * apply to friends who join from now.
     */
    public function save(ReferralTerms $terms, int $userId): ?ChangeLogEntry
    {
        return $this->log->transaction(function () use ($terms, $userId): ?ChangeLogEntry {
            $row = ReferralRules::query()->lockForUpdate()->first();

            return $this->write($row, $terms, $userId);
        });
    }

    /**
     * Undoes a save of the rules (CDP prototype v1.1 `referral-rules.html`, a dialog's Undo): the fields it changed go
     * back to what they were, as long as they still hold what it saved. Returns false, changing nothing, when they have
     * changed since or the entry is not a save of the rules this user made.
     */
    public function undo(int $entryId, int $userId): bool
    {
        return $this->log->transaction(function () use ($entryId, $userId): bool {
            $row = ReferralRules::query()->lockForUpdate()->first();
            $entry = ChangeLogEntry::query()
                ->where('area', ChangeArea::Referrals)
                ->where('action', 'referrals.update')
                ->where('user_id', $userId)
                ->find($entryId);

            if ($row === null || $entry === null) {
                return false;
            }

            $now = ReferralTerms::of($row)->toArray();
            $before = $now;

            foreach ($entry->details as $detail) {
                $field = $detail['field'];

                // A field the save made from nothing has nothing to go back to.
                if (! array_key_exists($field, $now) || ($detail['before'] === null && ! in_array($field, self::NULLABLE, true))) {
                    return false;
                }

                if (self::same($now, $field, $detail['after']) === false) {
                    return false;
                }

                $before[$field] = $detail['before'];
            }

            $this->write($row, ReferralTerms::fromArray($before), $userId);

            return true;
        });
    }

    /**
     * Whether a field holds a value, read as the rules read it: the Change Log keeps a reward's keys in its own order.
     *
     * @param  array<string, mixed>  $now
     */
    private static function same(array $now, string $field, mixed $value): bool
    {
        if ($value === null) {
            return $now[$field] === null;
        }

        return ReferralTerms::fromArray([...$now, $field => $value])->toArray()[$field] === $now[$field];
    }

    private function write(?ReferralRules $row, ReferralTerms $terms, int $userId): ?ChangeLogEntry
    {
        $before = $row === null ? null : ReferralTerms::of($row)->toArray();
        $after = $terms->toArray();

        ReferralRules::query()->updateOrCreate([], [...$after, 'user_id' => $userId]);

        $changes = [];

        foreach ($after as $field => $value) {
            if ($before === null || $before[$field] !== $value) {
                $changes[$field] = [$before[$field] ?? null, $value];
            }
        }

        return $changes === [] ? null : $this->log->record($userId, ChangeArea::Referrals, 'referrals.update', ['referral_rules'], $changes);
    }

    /**
     * Whether the current Tenant gives referral rewards now: it has the Mobile App.
     *
     * @throws TenantDirectoryUnavailable when that can't be known now: the job is tried again, and the daily run makes
     *                                    the Tenant up the day after
     */
    public function giving(): bool
    {
        return $this->directory->find($this->tenant->id())?->isEntitledTo(Entitlement::MobileApp) ?? false;
    }

    /**
     * Whether the Member may refer under the rules: referrals are on, and they are on the lowest tier allowed or above.
     * A Member with no tier yet is on the first.
     */
    public function mayRefer(Member $member, ReferralTerms $terms): bool
    {
        if (! $terms->enabled || $member->trashed()) {
            return false;
        }

        if ($terms->minTier === null) {
            return true;
        }

        $programme = ProgrammeVersion::current();
        $least = $programme->tier($terms->minTier);
        $theirs = $programme->tier(MemberPoints::query()->where('member_id', $member->id)->value('tier')) ?? $programme->tierList()[0] ?? null;

        // A tier the programme no longer has lets no one refer, until staff choose again.
        return $least !== null && $theirs !== null && $programme->rank($theirs) >= $programme->rank($least);
    }

    /**
     * The Member's own code, made the first time it is asked for.
     */
    public function codeFor(Member $member): string
    {
        $code = ReferralCode::query()->where('member_id', $member->id)->value('code');

        while ($code === null) {
            try {
                $code = ReferralCode::query()->create(['member_id' => $member->id, 'code' => self::newCode()])->code;
            } catch (UniqueConstraintViolationException) {
                // Another request made theirs first, or the code is someone else's: read again, or try another.
                $code = ReferralCode::query()->where('member_id', $member->id)->value('code');
            }
        }

        return $code;
    }

    /**
     * The Member whose code it is, if a friend may join with it now.
     *
     * @throws CannotRefer when no Member has it, referrals are off, or its Member may not refer
     */
    public function referrerFor(string $code): Member
    {
        $terms = $this->terms();
        $memberId = ReferralCode::query()->where('code', self::normalise($code))->value('member_id');
        $referrer = $memberId === null ? null : Member::query()->find($memberId);

        if ($referrer === null) {
            throw new CannotRefer('referral_code_unknown', __('No Member has this referral code.'));
        }

        if (! $this->mayRefer($referrer, $terms)) {
            throw new CannotRefer('referral_code_closed', __('This referral code can\'t be used now.'));
        }

        return $referrer;
    }

    /**
     * A new Member who signed up in the app with a code joins as a referral, under the rules now. A check against
     * referring oneself blocks it; it is kept all the same, so staff see it.
     *
     * @param  string  $deviceId  the app's ID for the phone they signed up on
     *
     * @throws CannotRefer as referrerFor
     */
    public function accept(Member $member, string $code, string $deviceId): Referral
    {
        $referrer = $this->referrerFor($code);
        $terms = $this->terms();
        $today = BusinessDay::today();
        $deviceHash = hash_hmac('sha256', $deviceId, (string) config('app.key'));
        $blocked = match (true) {
            $terms->checks(ReferralCheck::Phone) && $this->numberUsedBefore((string) $member->phone) => 'same_phone',
            $terms->checks(ReferralCheck::Device) && $this->deviceUsedBefore($referrer, $deviceId, $deviceHash) => 'same_device',
            default => null,
        };

        return Referral::query()->create([
            'referrer_id' => $referrer->id,
            'member_id' => $member->id,
            'code' => self::normalise($code),
            'rules' => $terms->snapshot(),
            'status' => $blocked === null ? ReferralStatus::Pending : ReferralStatus::Blocked,
            'blocked_reason' => $blocked,
            // One phone brings in one referral: a blocked one does not hold the phone.
            'device_hash' => $blocked === null ? $deviceHash : null,
            'joined_on' => $today->toDateString(),
            'expires_on' => $terms->withinDays === null ? null : $today->addDays($terms->withinDays)->toDateString(),
        ]);
    }

    /**
     * Counts an invite the Member sent from Refer a Friend.
     */
    public function recordInvite(Member $member, ?string $channel): ReferralInvite
    {
        return ReferralInvite::query()->create([
            'member_id' => $member->id,
            'channel' => $channel,
            'sent_on' => BusinessDay::today()->toDateString(),
            'sent_at' => now(),
        ]);
    }

    /**
     * Brings one referral in line with the friend's orders as they stand: a qualifying first order rewards it, a void
     * or refund below the minimum takes the rewards back, and rewards not given yet are tried again within RETRY_DAYS.
     * Safe to run again: the referral's row is locked, and each side is given once.
     *
     * @throws TenantDirectoryUnavailable
     */
    public function settle(int $referralId): void
    {
        if (! $this->giving()) {
            return;
        }

        CustomerDatabase::transaction(function () use ($referralId): void {
            $referral = Referral::query()->lockForUpdate()->find($referralId);

            if ($referral === null) {
                return;
            }

            if ($referral->status === ReferralStatus::Pending) {
                $this->qualify($referral);
            } elseif ($referral->status === ReferralStatus::Rewarded) {
                $order = PosOrder::query()->where('pos_order_id', $referral->pos_order_id)->first();

                if ($order === null || ! self::counts($order, $referral->rules['min_order'])) {
                    $this->takeBack($referral);
                } else {
                    $this->giveSides($referral);
                }
            }
        });
    }

    /**
     * The daily run, for the current Tenant: referrals with a first order that a job missed, and rewards still to try.
     * Returns how many referrals it looked at.
     *
     * @throws TenantDirectoryUnavailable
     */
    public function run(): int
    {
        if (! $this->giving()) {
            return 0;
        }

        $ids = Referral::query()
            ->where(fn ($query) => $query
                ->where(fn ($pending) => $pending->where('status', ReferralStatus::Pending)
                    ->where(fn ($open) => $open->whereNull('expires_on')->orWhere('expires_on', '>=', BusinessDay::today()->subDays(self::RETRY_DAYS)->toDateString()))
                    ->whereExists(fn ($orders) => $orders->from('pos_orders')
                        ->whereColumn('pos_orders.tenant_id', 'referrals.tenant_id')
                        ->whereColumn('pos_orders.member_id', 'referrals.member_id')
                        ->whereNull('pos_orders.voided_at')))
                ->orWhere(fn ($retry) => $retry->where('status', ReferralStatus::Rewarded)
                    ->where('qualified_at', '>=', now()->subDays(self::RETRY_DAYS + 1))
                    ->where(fn ($sides) => $sides->whereNull('referrer_outcome')->orWhereNull('member_outcome'))))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $this->settle($id);
        }

        return $ids->count();
    }

    /**
     * The friend's first order that qualifies, if one has: it rewards the referral.
     */
    private function qualify(Referral $referral): void
    {
        $rules = $referral->rules;
        $order = PosOrder::query()
            ->where('member_id', $referral->member_id)
            ->whereNull('voided_at')
            ->where('business_date', '>=', $referral->joined_on->toDateString())
            ->when($referral->expires_on !== null, fn ($query) => $query->where('business_date', '<=', $referral->expires_on?->toDateString()))
            ->orderBy('completed_at')
            ->orderBy('pos_order_id')
            ->get()
            ->first(fn (PosOrder $order): bool => self::counts($order, $rules['min_order']));

        if ($order === null) {
            return;
        }

        $referral->forceFill([
            'status' => ReferralStatus::Rewarded,
            'pos_order_id' => $order->pos_order_id,
            'first_order_amount' => max(0, $order->collected - $order->refunded),
            'qualified_on' => $order->business_date,
            'qualified_at' => now(),
        ])->save();

        $this->giveSides($referral);
    }

    /**
     * Gives each side its reward if it has not had it yet. A side that can't be given is left to try again, until
     * RETRY_DAYS from qualifying, when it is recorded as not given.
     */
    private function giveSides(Referral $referral): void
    {
        $rules = $referral->rules;
        $lastTry = $referral->qualified_at !== null && $referral->qualified_at->lt(now()->subDays(self::RETRY_DAYS));

        // The yearly cap counts the referrer's other referrals: two of their friends' orders settled at once must be
        // counted one after the other, or both pass it. Taken before any other lock here, so a Voucher both sides
        // give is never locked in the other order by another settle.
        if ($referral->referrer_outcome === null && $rules['referrer_reward'] !== null) {
            CustomerDatabase::lockFor("referrals:cap:{$referral->tenant_id}:{$referral->referrer_id}");
        }

        $this->lockPoints($referral);

        if ($referral->member_outcome === null) {
            [$outcome, $copy, $points, $note] = $this->give($referral, 'member', $referral->member_id, ReferralReward::from($rules['member_reward']));

            if ($outcome !== RewardOutcome::NotGiven || $lastTry) {
                $referral->forceFill(['member_outcome' => $outcome, 'member_member_voucher_id' => $copy, 'member_points' => $points, 'member_note' => $note]);
            }
        }

        if ($referral->referrer_outcome === null) {
            [$outcome, $copy, $points, $note] = $this->capped($referral)
                ? [RewardOutcome::Capped, null, null, null]
                : $this->give($referral, 'referrer', $referral->referrer_id, ReferralReward::from($rules['referrer_reward']));

            if ($outcome !== RewardOutcome::NotGiven || $lastTry) {
                $referral->forceFill(['referrer_outcome' => $outcome, 'referrer_member_voucher_id' => $copy, 'referrer_points' => $points, 'referrer_note' => $note]);
            }
        }

        $referral->save();
    }

    /**
     * How many of the referrer's referrals rewarded them in the calendar year, less those taken back: what the yearly
     * cap counts.
     */
    public function rewardedIn(string $referrerId, int $year, ?int $except = null): int
    {
        return Referral::query()
            ->where('referrer_id', $referrerId)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->where('referrer_outcome', RewardOutcome::Given)
            ->whereNull('taken_back_at')
            ->whereBetween('qualified_on', ["{$year}-01-01", "{$year}-12-31"])
            ->count();
    }

    /**
     * Whether the referrer has had their rewarded referrals in the calendar year this one qualified in.
     */
    private function capped(Referral $referral): bool
    {
        if ($referral->rules['referrer_reward'] === null || $referral->qualified_on === null) {
            return false;
        }

        return $this->rewardedIn($referral->referrer_id, $referral->qualified_on->year, $referral->id) >= $referral->rules['yearly_cap'];
    }

    /**
     * One side's reward to one Member.
     *
     * @param  'referrer'|'member'  $side
     * @return array{0: RewardOutcome, 1: string|null, 2: int|null, 3: string|null} the outcome, the copy, the points, and why it was not given
     */
    private function give(Referral $referral, string $side, string $memberId, ?ReferralReward $reward): array
    {
        if ($reward === null) {
            return [RewardOutcome::None, null, null, null];
        }

        // An anonymised Member is soft deleted, so not found.
        if (! Member::query()->whereKey($memberId)->exists()) {
            return [RewardOutcome::NotGiven, null, null, __('The Member was anonymised.')];
        }

        if ($reward->kind === 'points') {
            // Points are credited only while the programme is on; off, they wait like any reward that can't be given.
            if (! ProgrammeVersion::current()->enabled) {
                return [RewardOutcome::NotGiven, null, null, __('Loyalty is off.')];
            }

            $this->ledger->referral(MemberPoints::lockFor($memberId), (int) $reward->points, $referral->id);

            return [RewardOutcome::Given, null, $reward->points, null];
        }

        // The Voucher is locked first, as every copy added under its caps is.
        $voucher = Voucher::query()->live()->lockForUpdate()->find($reward->voucherId);

        if ($voucher === null || ! $voucher->isOpen()) {
            return [RewardOutcome::NotGiven, null, null, $voucher?->notIssuableReason() ?? __('That Voucher can\'t be given now.')];
        }

        try {
            $copy = $this->wallets->addCopy($voucher, $memberId, IssueSource::referral($side, $voucher->id));
        } catch (CannotIssueVoucher $exception) {
            return [RewardOutcome::NotGiven, null, null, $exception->getMessage()];
        }

        return [RewardOutcome::Given, $copy->id, null, null];
    }

    /**
     * The qualifying order was voided, or refunded below the minimum: both rewards are taken back. An unused copy
     * leaves the Wallet (its last day becomes yesterday, so it reads as expired); one used already stays used. Points
     * are debited. A side not given yet is given no more.
     */
    private function takeBack(Referral $referral): void
    {
        $this->lockPoints($referral);

        foreach (['referrer' => $referral->referrer_id, 'member' => $referral->member_id] as $side => $memberId) {
            $copyId = $referral->{"{$side}_member_voucher_id"};
            $points = $referral->{"{$side}_points"};

            if ($referral->{"{$side}_outcome"} !== RewardOutcome::Given) {
                $referral->{"{$side}_outcome"} ??= RewardOutcome::NotGiven;

                continue;
            }

            if ($copyId !== null) {
                $copy = MemberVoucher::query()->lockForUpdate()->find($copyId);

                if ($copy !== null && $copy->status === MemberVoucherStatus::Unused) {
                    $yesterday = BusinessDay::today()->subDay()->toDateString();
                    $copy->forceFill(['expires_on' => $yesterday, 'valid_from' => min($copy->valid_from->toDateString(), $yesterday)])->save();
                }
            }

            if ($points !== null && $points > 0 && Member::withTrashed()->whereKey($memberId)->exists()) {
                $this->ledger->takeBackReferral(MemberPoints::lockFor($memberId), $points, $referral->id);
            }
        }

        $referral->forceFill(['status' => ReferralStatus::TakenBack, 'taken_back_at' => now()])->save();
    }

    /**
     * Locks both Members' points, in the order of their IDs, before any copy or Voucher is locked: everything that
     * holds or confirms for an order locks the Member's points, then their copies, then the Voucher (VoucherHolds,
     * ExchangeReward), so giving or taking back a reward in that order never waits on a hold that waits on it.
     */
    private function lockPoints(Referral $referral): void
    {
        $members = Member::withTrashed()->whereKey([$referral->referrer_id, $referral->member_id])->orderBy('id')->pluck('id');

        foreach ($members as $memberId) {
            MemberPoints::lockFor($memberId);
        }
    }

    /**
     * Whether the order counts as a qualifying first order: not voided, not refunded in full, and at least the minimum
     * after refunds.
     */
    private static function counts(PosOrder $order, int $minOrder): bool
    {
        $net = $order->collected - $order->refunded;

        return $order->voided_at === null && ! ($order->collected > 0 && $order->refunded >= $order->collected) && $net >= $minOrder;
    }

    /**
     * The number was a Member's before, one who was anonymised.
     */
    private function numberUsedBefore(string $phone): bool
    {
        return $phone !== '' && CustomerDatabase::connection()->table('anonymised_members')
            ->where('tenant_id', $this->tenant->id())
            ->where('phone', $phone)
            ->exists();
    }

    /**
     * The phone is one the referrer uses the app on, or one another referral joined on.
     */
    private function deviceUsedBefore(Member $referrer, string $deviceId, string $deviceHash): bool
    {
        return PushDevice::query()->where('member_id', $referrer->id)->where('device_id', $deviceId)->exists()
            || Referral::query()->where('device_hash', $deviceHash)->exists();
    }

    private static function newCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * Codes are typed in capitals, without spaces or dashes.
     */
    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }
}

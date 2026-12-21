<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Http\Api\ApiProblem;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;

/**
 * A signed-in Member enters a promo code in the Mobile App (CDP prototype v1.1 `voucher-builder.html` How Promo Codes
 * Work; ADR-050): the CDP finds its Voucher and puts a copy in their Wallet, under its batch's running Offer Issue, to
 * hold on an order as any copy. The Member Token proves the phone (ADR-030), so v1.1's "verified phone" is met.
 *
 * Its checks, in order: the Member's wrong-code lock (five unknown codes in a row lock code entry for 15 minutes, from
 * the fifth; only an unknown code counts, a run is counted for an hour from its first, and a collect clears it); the code; its Voucher open (not ended or past its last day,
 * not paused, its first day come); a unique code not collected by another Member; once per Member (a copy of the
 * Voucher by any of its codes); who can collect it (new or existing Members, by when they joined against when the code
 * went live) and who can use it (VoucherEligibility); its caps.
 *
 * The Voucher is locked before the checks, so two collects of one Voucher run one at a time: two Members on its last
 * unique code, a shared code at its total cap, or one Member's two taps. The second sees the first's copy. A unique code
 * is then taken only if no copy has it (a conditional update), so it is never collected twice. Each attempt is counted
 * before its code is looked up, and given back once the code turns out real, so a burst of guesses at once cannot all
 * pass the lock: at most five are looked up before it.
 */
final readonly class CollectPromoCode
{
    /** Wrong codes in a row that lock code entry (v1.1). */
    public const int WRONG_CODES = 5;

    /** How long the lock lasts, from the last wrong code (v1.1: 15 minutes). */
    public const int LOCK_SECONDS = 900;

    /** How long a run of wrong codes is counted, from its first: a wrong code an hour old no longer counts. */
    public const int WRONG_CODES_KEPT_SECONDS = 3600;

    public function __construct(private CurrentTenant $tenant, private VoucherWallets $wallets, private VoucherEligibility $eligibility, private Wallet $wallet) {}

    /**
     * @throws ApiProblem when the code collects nothing now
     */
    public function handle(Member $member, string $typed): PromoCodeCollection
    {
        $lock = "promo-lock:{$this->tenant->id()}:{$member->id}";
        $wrong = "promo:{$this->tenant->id()}:{$member->id}";

        if (RateLimiter::tooManyAttempts($lock, 1)) {
            throw self::locked($lock);
        }

        // The attempt is counted before its code is looked up (an atomic increment), so of a burst of attempts at once
        // no more go on than the wrong codes left before the lock; the lock is checked again, as the fifth wrong code
        // may have set it, and started a new count, meanwhile. A refused attempt looked nothing up: it is given back.
        $count = RateLimiter::increment($wrong, self::WRONG_CODES_KEPT_SECONDS);

        if ($count > self::WRONG_CODES || RateLimiter::tooManyAttempts($lock, 1)) {
            self::giveBack($wrong);

            throw self::locked($lock);
        }

        $code = VoucherCodes::normalise($typed);
        // A draft's code, or one of a Voucher not collected by code, is not a code a Member could know. Neither changes
        // once the Voucher is created.
        $found = $code === '' ? null : VoucherCode::query()->where('code', $code)
            ->whereHas('voucher', fn (Builder $voucher) => $voucher->where('distribution', Distribution::PromoCode)->where('status', '<>', VoucherStatus::Draft))
            ->first();

        if ($found === null) {
            throw self::wrong($wrong, $lock, $count);
        }

        // A real code is not a guess, whatever comes of it.
        self::giveBack($wrong);

        $copy = CustomerDatabase::transaction(function () use ($member, $code, $found, $wrong): MemberVoucher {
            // Locked first, so the collects of one Voucher run one at a time and each sees the copies before it.
            $voucher = Voucher::query()->lockForUpdate()->findOrFail($found->voucher_id);
            // Read again under the lock: another Member may have collected it while this one waited, or staff's Edit
            // Terms (which locks the Voucher too) made its first batch again, and the code is gone. It was real, so the
            // Member is not charged a wrong code for it.
            $code = VoucherCode::query()->with('batch')->where('voucher_id', $voucher->id)->where('code', $code)->first()
                ?? throw new ApiProblem(404, 'promo_code_unknown', 'No Voucher has this code.', ['attempts_left' => self::WRONG_CODES - max(0, (int) RateLimiter::attempts($wrong))]);

            $this->checkOpen($voucher);

            if ($code->member_voucher_id !== null && MemberVoucher::query()->whereKey($code->member_voucher_id)->value('member_id') !== $member->id) {
                throw new ApiProblem(409, 'promo_code_used', 'This single-use code was collected by another Member.');
            }

            if ($this->collected($voucher, $member)) {
                throw new ApiProblem(409, 'promo_code_already_collected', 'The Member has collected this Voucher with a code already: each Member collects it once.');
            }

            $this->checkWho($voucher, $code->batch, $member);

            if ($voucher->copiesLeft() === 0) {
                throw new ApiProblem(409, 'promo_code_limit_reached', 'The Voucher has given as many copies as its total cap allows.', ['limit' => 'total']);
            }

            if ($this->wallets->atMemberLimit($voucher, $member->id)) {
                throw new ApiProblem(409, 'promo_code_limit_reached', "The Member has {$voucher->cap_per_member} copies of the Voucher, as many as one Member can.", ['limit' => 'per_member']);
            }

            try {
                $copy = $this->wallets->addCopy($voucher, $member->id, IssueSource::promoCode($code->batch->id, $code->batch->name($code->code)));
            } catch (CannotIssueVoucher) {
                // Each case addCopy refuses was checked above, under the same lock.
                throw new LogicException('A promo code passed its checks, and its copy was refused.');
            }

            if ($code->batch->kind === PromoKind::Unique) {
                $taken = VoucherCode::query()->whereKey($code->id)->whereNull('member_voucher_id')
                    ->update(['member_voucher_id' => $copy->id, 'collected_at' => $copy->issued_at]);

                // Never, while the Voucher's lock holds; if it did not, the copy is rolled back.
                if ($taken === 0) {
                    throw new ApiProblem(409, 'promo_code_used', 'This single-use code was collected by another Member.');
                }
            }

            return $copy;
        });

        RateLimiter::clear($wrong);
        $copy->load('voucher');
        $entry = $this->wallet->list($member, new Order, now())->first(fn (WalletEntry $entry): bool => $entry->voucher->id === $copy->voucher_id)
            ?? throw new LogicException('A copy just collected is not in the Wallet.');

        return new PromoCodeCollection($copy, $entry);
    }

    /**
     * A wrong code, counted already (`$count`, the run's count with it): the fifth in a row locks code entry for 15
     * minutes from now, and starts a new run.
     */
    private static function wrong(string $wrong, string $lock, int $count): ApiProblem
    {
        $left = self::WRONG_CODES - $count;

        if ($left <= 0) {
            // The lock first, then the count cleared: an attempt counted in between sees the lock.
            RateLimiter::hit($lock, self::LOCK_SECONDS);
            RateLimiter::clear($wrong);

            return self::locked($lock);
        }

        return new ApiProblem(404, 'promo_code_unknown', 'No Voucher has this code.', ['attempts_left' => $left]);
    }

    /**
     * An attempt counted before its code was looked up, given back. Should a collect or a lock have started a new count
     * meanwhile, it would fall below nothing: it starts again from nothing instead.
     */
    private static function giveBack(string $wrong): void
    {
        if (RateLimiter::decrement($wrong, self::WRONG_CODES_KEPT_SECONDS) < 0) {
            RateLimiter::clear($wrong);
        }
    }

    /**
     * Code entry locked: for what is left of the lock, or while five attempts are still being checked, for as long as a
     * lock would last.
     */
    private static function locked(string $lock): ApiProblem
    {
        $wait = RateLimiter::tooManyAttempts($lock, 1) ? RateLimiter::availableIn($lock) : self::LOCK_SECONDS;

        return new ApiProblem(429, 'promo_code_locked', "Too many wrong codes in a row. Retry after {$wait} seconds.", headers: ['Retry-After' => (string) $wait]);
    }

    /**
     * The Voucher can be collected now: not ended or past its last day, not paused, and its first day come.
     */
    private function checkOpen(Voucher $voucher): void
    {
        if ($voucher->isEnded() || $voucher->terms()->expiredAt(now())) {
            throw new ApiProblem(409, 'promo_code_expired', 'The code\'s Voucher has ended, or its last day has passed.');
        }

        if ($voucher->status === VoucherStatus::Paused) {
            throw new ApiProblem(409, 'promo_code_paused', 'The Tenant paused the code\'s Voucher: the code works again once it is resumed.');
        }

        if ($voucher->valid_from !== null && $voucher->valid_from->toDateString() > BusinessDay::today()->toDateString()) {
            throw new ApiProblem(409, 'promo_code_not_started', "The code's Voucher starts on {$voucher->valid_from->toDateString()}.", ['starts_on' => $voucher->valid_from->toDateString()]);
        }
    }

    /**
     * Whether the Member holds a copy of the Voucher got by any of its codes, used or not.
     */
    private function collected(Voucher $voucher, Member $member): bool
    {
        return MemberVoucher::query()
            ->where('voucher_id', $voucher->id)
            ->where('member_id', $member->id)
            ->whereIn('offer_issue_id', OfferIssue::query()->select('id')->where('voucher_id', $voucher->id)->where('source', 'promo_code'))
            ->exists();
    }

    /**
     * Who can collect the code (v1.1's Who Can Collect the Code): a new Member joined once the code went live, an
     * existing one before; then who can use the Voucher.
     */
    private function checkWho(Voucher $voucher, VoucherCodeBatch $batch, Member $member): void
    {
        $who = $voucher->promo_who ?? PromoWho::Any;

        if ($who !== PromoWho::Any) {
            $new = $member->created_at->greaterThanOrEqualTo(self::liveAt($voucher, $batch));

            if ($who === PromoWho::New && ! $new) {
                throw new ApiProblem(409, 'promo_code_not_eligible', 'The code is for Members who joined after it went live.', ['reason' => 'new_members_only']);
            }

            if ($who === PromoWho::Existing && $new) {
                throw new ApiProblem(409, 'promo_code_not_eligible', 'The code is for Members who joined before it went live.', ['reason' => 'existing_members_only']);
            }
        }

        if (! $this->eligibility->allows($voucher, $member->id)) {
            throw new ApiProblem(409, 'promo_code_not_eligible', 'The Voucher is for some tiers\' or Segments\' Members, and the Member is not among them.', ['reason' => 'member_not_eligible']);
        }
    }

    /**
     * When a batch's codes went live: the later of the batch made and the Voucher's first day, from 00:00 in Malaysia,
     * so a batch added later for Instagram counts as new the Members who joined since.
     */
    private static function liveAt(Voucher $voucher, VoucherCodeBatch $batch): CarbonImmutable
    {
        $made = CarbonImmutable::parse($batch->created_at);
        $firstDay = CarbonImmutable::parse((string) $voucher->valid_from?->toDateString(), BusinessDay::TIMEZONE);

        return $made->greaterThan($firstDay) ? $made : $firstDay;
    }
}

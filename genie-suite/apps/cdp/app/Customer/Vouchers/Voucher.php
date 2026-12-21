<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\CustomerModel;
use App\Customer\Offers\OfferIssue;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A Voucher (slice 7; ADR-041): a discount voucher, off the bill or some menu items before tax, a cash voucher, a
 * payment method after tax, a bonus points voucher, extra points on the order (HITL 27), or a line-level one (Buy 1
 * Free 1, Buy X Get Y, Free item, Member price, Bundle), units of its items off the order's lines (LineDeals), that Campaigns,
 * Automations and Rewards issue and the customer uses once in the mobile app (D1), or that goes Direct to Wallet: every
 * eligible Member has it while it is active, a copy made when the app holds it on an order (ADR-049). Its terms are
 * fixed once it is first issued (D9), or a direct one's once it is in Wallets (`termsFixed`); staff copy it to change
 * them. Create Voucher makes it active; a draft is an unfinished save (ADR-041 §3),
 * which may lack its name, days and offer, and is never issued, tested or offered. Staff pause and resume an active one,
 * and end it: only an active one is issued, and an ended one's unused copies can no longer be held. Caps limit its copies in total and per Member, and its uses at an outlet in a day; its terms can limit a
 * Member's uses of it in a period, and let it be used with other Vouchers on an order (HITL 31), and say who can use
 * it: all Members, some tiers' or some Segments' (VoucherEligibility).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name '' on a draft not named yet
 * @property string|null $description
 * @property VoucherKind $kind
 * @property VoucherStatus $status
 * @property DiscountType|null $discount_type null for a cash or a bonus points voucher
 * @property int|null $amount in sen: a discount's amount off, or a cash voucher's value
 * @property int|null $percent
 * @property int|null $max_discount in sen
 * @property int $min_spend in sen
 * @property Carbon|null $valid_from null only on a draft
 * @property Carbon|null $valid_until null on a draft not given one yet, and for Validity::UntilPaused
 * @property list<string>|null $outlet_ids
 * @property list<string>|null $order_types
 * @property list<int>|null $days
 * @property list<array{starts_at: string, ends_at: string}>|null $times up to three times in the day (Terms); null for all day
 * @property bool $not_on_public_holidays
 * @property list<string>|null $menu_item_ids a discount's or bonus points' menu items; null for the whole bill
 * @property int|null $cap_total the most copies ever issued; null for no cap
 * @property int|null $cap_per_member the most copies one Member is given; null for no cap
 * @property int|null $uses_per_member the most times one Member uses it in `uses_period` (HITL 31); null for no limit
 * @property UsesPeriod $uses_period
 * @property int|null $daily_cap_per_outlet the most times it is used at one outlet in a day; null for no cap
 * @property bool $stackable whether it can be used with other Vouchers on the same order
 * @property int|null $points_multiplier a bonus points Voucher's multiplier in percent, 200 for ×2 points (HITL 27)
 * @property list<string>|null $deal_item_ids a line-level Voucher's items (Terms): one, or a Bundle's 2 to 20
 * @property string|null $get_item_id Buy X Get Y's item got
 * @property int|null $buy_qty Buy X Get Y's units bought
 * @property int|null $get_qty Buy X Get Y's units got
 * @property int|null $get_percent Buy X Get Y's discount on the units got; null when they are free
 * @property int|null $deal_price in sen, a Member price's or a Bundle's price
 * @property WhoCanUse $who_can_use
 * @property list<string>|null $tier_codes the programme's tiers whose Members can use it, for WhoCanUse::Tiers
 * @property list<int>|null $segment_ids the CDP's Segments whose Members can use it, for WhoCanUse::Segments
 * @property Distribution $distribution how Members get it (ADR-049, ADR-050)
 * @property PromoKind|null $promo_kind a promo Voucher's codes: one shared code, or unique ones (ADR-050); null for any other
 * @property string|null $promo_code the shared code, in capitals; null until set, and on a copy (staff choose a new one)
 * @property int|null $promo_count how many unique codes the builder's first batch has
 * @property string|null $promo_prefix the letters before each unique code's six
 * @property string|null $promo_suffix the letters after them
 * @property PromoWho|null $promo_who who can collect a code, for a Voucher collected with one
 * @property Validity $validity
 * @property int|null $validity_days
 * @property Carbon|null $ended_at
 * @property Carbon|null $first_issued_at
 * @property array<string, mixed>|null $draft a draft's builder choices that have no column (VoucherDraft); null once created
 * @property int|null $draft_step the builder's step a draft was saved on, from 0
 * @property int $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Voucher extends CustomerModel
{
    use BelongsToTenant;

    /**
     * The terms (D9): the columns fixed once the Voucher is first issued, or a direct one is in Wallets. How Members get
     * it is one, with a promo Voucher's Promo Code (ADR-050).
     */
    public const array TERMS = ['distribution', 'promo_kind', 'promo_code', 'promo_count', 'promo_prefix', 'promo_suffix', 'promo_who', 'kind', 'discount_type', 'amount', 'percent', 'max_discount', 'min_spend', 'valid_from', 'valid_until', 'outlet_ids', 'order_types', 'days', 'times', 'not_on_public_holidays', 'menu_item_ids', 'validity', 'validity_days', 'uses_per_member', 'uses_period', 'stackable', 'points_multiplier', 'who_can_use', 'tier_codes', 'segment_ids', 'deal_item_ids', 'get_item_id', 'buy_qty', 'get_qty', 'get_percent', 'deal_price'];

    /**
     * Not terms: staff can change the caps of an issued Voucher, but the total not below the copies issued. The daily
     * cap per outlet (HITL 31) limits its uses, not its copies.
     */
    public const array CAPS = ['cap_total', 'cap_per_member', 'daily_cap_per_outlet'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => VoucherKind::class,
            'status' => VoucherStatus::class,
            'discount_type' => DiscountType::class,
            'cap_total' => 'integer',
            'cap_per_member' => 'integer',
            'uses_per_member' => 'integer',
            'uses_period' => UsesPeriod::class,
            'daily_cap_per_outlet' => 'integer',
            'stackable' => 'boolean',
            'points_multiplier' => 'integer',
            'deal_item_ids' => 'array',
            'buy_qty' => 'integer',
            'get_qty' => 'integer',
            'get_percent' => 'integer',
            'deal_price' => 'integer',
            'who_can_use' => WhoCanUse::class,
            'distribution' => Distribution::class,
            'promo_kind' => PromoKind::class,
            'promo_count' => 'integer',
            'promo_who' => PromoWho::class,
            'tier_codes' => 'array',
            'segment_ids' => 'array',
            'validity' => Validity::class,
            'validity_days' => 'integer',
            'menu_item_ids' => 'array',
            'amount' => 'integer',
            'percent' => 'integer',
            'max_discount' => 'integer',
            'min_spend' => 'integer',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'outlet_ids' => 'array',
            'order_types' => 'array',
            'days' => 'array',
            'times' => TimeWindows::class,
            'not_on_public_holidays' => 'boolean',
            'ended_at' => 'datetime',
            'first_issued_at' => 'datetime',
            'draft' => 'array',
            'draft_step' => 'integer',
        ];
    }

    /**
     * The Voucher's terms, with its own first and last days (none for Until Paused). A draft may not have them yet: read
     * it with `termsSoFar`.
     */
    public function terms(): Terms
    {
        if (! $this->hasDays()) {
            throw new LogicException('A draft Voucher without its days has no terms yet.');
        }

        return new Terms(
            kind: $this->kind ?? VoucherKind::Discount,
            discountType: $this->discount_type,
            amount: $this->amount,
            percent: $this->percent,
            maxDiscount: $this->max_discount,
            minSpend: $this->min_spend,
            validFrom: CarbonImmutable::parse($this->valid_from->toDateString()),
            validUntil: $this->valid_until === null ? null : CarbonImmutable::parse($this->valid_until->toDateString()),
            outletIds: $this->outlet_ids,
            orderTypes: $this->order_types === null ? null : array_map(OrderType::from(...), $this->order_types),
            days: $this->days,
            times: $this->times,
            menuItemIds: $this->menu_item_ids,
            usesPerMember: $this->uses_per_member,
            usesPeriod: $this->uses_period ?? UsesPeriod::Total,
            stackable: (bool) $this->stackable,
            pointsMultiplier: $this->points_multiplier,
            whoCanUse: $this->who_can_use ?? WhoCanUse::All,
            tierCodes: $this->tier_codes,
            segmentIds: $this->segment_ids,
            notOnPublicHolidays: (bool) $this->not_on_public_holidays,
            dealItemIds: $this->deal_item_ids,
            getItemId: $this->get_item_id,
            buyQty: $this->buy_qty,
            getQty: $this->get_qty,
            getPercent: $this->get_percent,
            dealPrice: $this->deal_price,
        );
    }

    /**
     * The terms as pages show them (Terms::toArray): a complete Voucher's, or what a draft has so far, null where it has
     * nothing yet.
     *
     * @return array<string, mixed>
     */
    public function termsSoFar(): array
    {
        if ($this->hasDays()) {
            return $this->terms()->toArray();
        }

        return [
            'kind' => ($this->kind ?? VoucherKind::Discount)->value,
            'discount_type' => $this->discount_type?->value,
            'amount' => $this->amount,
            'percent' => $this->percent,
            'max_discount' => $this->max_discount,
            'min_spend' => $this->min_spend ?? 0,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'outlet_ids' => $this->outlet_ids,
            'order_types' => $this->order_types,
            'days' => $this->days,
            'times' => $this->times,
            'not_on_public_holidays' => (bool) $this->not_on_public_holidays,
            'menu_item_ids' => $this->menu_item_ids,
            'uses_per_member' => $this->uses_per_member,
            'uses_period' => ($this->uses_period ?? UsesPeriod::Total)->value,
            'stackable' => (bool) $this->stackable,
            'points_multiplier' => $this->points_multiplier,
            'who_can_use' => ($this->who_can_use ?? WhoCanUse::All)->value,
            'tier_codes' => $this->tier_codes,
            'segment_ids' => $this->segment_ids,
            'deal_item_ids' => $this->deal_item_ids,
            'get_item_id' => $this->get_item_id,
            'buy_qty' => $this->buy_qty,
            'get_qty' => $this->get_qty,
            'get_percent' => $this->get_percent,
            'deal_price' => $this->deal_price,
        ];
    }

    /**
     * Whether it has its first day, and its last unless it lasts until paused: a draft may not have them yet.
     */
    private function hasDays(): bool
    {
        return $this->valid_from !== null && ($this->valid_until !== null || $this->validity === Validity::UntilPaused);
    }

    /**
     * Whether it is a draft: an unfinished save, never issued, tested or offered (ADR-041 §3).
     */
    public function isDraft(): bool
    {
        return $this->status === VoucherStatus::Draft;
    }

    /**
     * The terms of one copy: the Voucher's, and with a validity counted from the issue, or for a test copy (HITL 105),
     * the copy's own first and last days (none for Until Paused).
     */
    public function termsOf(MemberVoucher $copy): Terms
    {
        if (in_array($this->validity ?? Validity::Fixed, [Validity::Fixed, Validity::UntilPaused], true) && ! $copy->test) {
            return $this->terms();
        }

        return $this->terms()->withDays(
            CarbonImmutable::parse($copy->valid_from->toDateString()),
            $copy->expires_on === null ? null : CarbonImmutable::parse($copy->expires_on->toDateString()),
        );
    }

    /**
     * A new copy's first and last days, issued now; `$occasion` is the day the copy is for, if any (Validity). No last
     * day for Until Paused.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    public function copyDays(?CarbonInterface $at = null, ?CarbonImmutable $occasion = null): array
    {
        $terms = $this->terms();

        return ($this->validity ?? Validity::Fixed)->copyDays($terms->validFrom, $terms->validUntil, $this->validity_days, BusinessDay::on($at ?? now()), $occasion);
    }

    /**
     * A new test copy's first and last days, sent now (HITL 105): a real copy's, moved to start today when they start
     * later, so staff can try a Voucher before its first day for as many days as it runs (with no last day, until paused).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    public function testCopyDays(?CarbonInterface $at = null): array
    {
        [$from, $until] = $this->copyDays($at);
        $today = BusinessDay::on($at ?? now());

        if (! $from->greaterThan($today)) {
            return [$from, $until];
        }

        return [$today, $until === null ? null : $today->addDays((int) $from->diffInDays($until))];
    }

    /**
     * What kind of Voucher it is, as staff name it (`vouchers.ts` `voucherTypeOf`): amount, amount_items, percent,
     * percent_items, cash, bonus_points or bonus_points_items, or a line-level kind as it is (buy_1_free_1, buy_x_get_y,
     * free_item, member_price, bundle). The builders' Voucher choices and a Campaign's or an Automation's Voucher name
     * it under the Voucher (v1.1's `kind`, W12).
     */
    public function type(): string
    {
        if ($this->kind === VoucherKind::Cash) {
            return 'cash';
        }

        if ($this->kind?->takesOffLines()) {
            return $this->kind->value;
        }

        $items = $this->menu_item_ids !== null ? '_items' : '';

        if ($this->kind === VoucherKind::BonusPoints) {
            return 'bonus_points'.$items;
        }

        return ($this->discount_type === DiscountType::Percent ? 'percent' : 'amount').$items;
    }

    public function isCash(): bool
    {
        return $this->kind === VoucherKind::Cash;
    }

    public function isBonusPoints(): bool
    {
        return $this->kind === VoucherKind::BonusPoints;
    }

    public function isEnded(): bool
    {
        return $this->status === VoucherStatus::Ended || $this->ended_at !== null;
    }

    /**
     * Whether it goes Direct to Wallet (ADR-049): in every eligible Member's Wallet while it is active, given out by
     * nothing.
     */
    public function isDirect(): bool
    {
        return $this->distribution === Distribution::Wallet;
    }

    /**
     * Whether a Member may use it more than once on one order, each use its own copy (V14): a stackable line-level
     * Voucher. A whole-bill discount, cash and bonus points are used once per order, as before.
     */
    public function repeatsOnOrder(): bool
    {
        return $this->stackable && $this->kind->takesOffLines();
    }

    /**
     * Whether Members collect it by typing one of its codes in the app (ADR-050): given out by nothing else.
     */
    public function isPromo(): bool
    {
        return $this->distribution === Distribution::PromoCode;
    }

    /**
     * Whether Campaigns, Automations, Rewards, tiers and referrals may give it out: neither Direct to Wallet nor
     * collected by promo code, which nothing gives out (ADR-049, ADR-050).
     */
    public function isGivenOut(): bool
    {
        return ! $this->isDirect() && ! $this->isPromo();
    }

    /**
     * Whether the copies Members hold can still be held on an order: active or paused; a direct one's only while it is
     * active, as pausing takes it out of Wallets (ADR-049).
     */
    public function copiesUsable(): bool
    {
        return ! $this->isEnded() && ($this->isDirect() ? $this->status === VoucherStatus::Active : $this->status->copiesUsable());
    }

    /**
     * Whether this copy can still be held on an order: while the Voucher's copies can (`copiesUsable`), as every copy. A
     * draft's test copy (sent before a draft became an unfinished save, ADR-041 §3) no longer can.
     */
    public function copyUsable(MemberVoucher $copy): bool
    {
        return $this->copiesUsable();
    }

    /**
     * Whether Send to Test Members can put a test copy in Wallets now (HITL 105): an active Voucher, Ready, Scheduled or
     * Running, not ended or past its last day. A paused one is resumed first; a draft is not finished, so there is
     * nothing to test yet.
     */
    public function isTestable(?CarbonInterface $at = null): bool
    {
        return $this->status === VoucherStatus::Active && ! $this->isEnded() && ! $this->terms()->expiredAt($at ?? now());
    }

    /**
     * Whether staff can pause or resume it: active or paused, and not ended. A draft goes live once created.
     */
    public function isPausable(): bool
    {
        return ! $this->isEnded() && in_array($this->status, [VoucherStatus::Active, VoucherStatus::Paused], true);
    }

    public function isIssued(): bool
    {
        return $this->first_issued_at !== null;
    }

    /**
     * Whether its terms are fixed (D9), so only its name and caps change: once it is first issued, or for a Direct to
     * Wallet Voucher once it is in Wallets, created and its first day come (unless it ended before), so a Member never
     * sees the terms of one they have change (ADR-049).
     */
    public function termsFixed(?CarbonInterface $at = null): bool
    {
        if ($this->isIssued()) {
            return true;
        }

        return $this->isDirect() && ! $this->isDraft() && $this->valid_from !== null
            && $this->valid_from->toDateString() <= BusinessDay::on($this->ended_at ?? $at ?? now())->toDateString();
    }

    /**
     * Whether it is open to be issued: active, and its last day (to issue) not passed. Its cap may have run out.
     */
    public function isOpen(?CarbonInterface $at = null): bool
    {
        return $this->status === VoucherStatus::Active && ! $this->isEnded() && ! $this->terms()->expiredAt($at ?? now());
    }

    /**
     * Whether it may still be issued: open, with copies left under its cap, and neither Direct to Wallet nor collected by
     * promo code, which nothing gives out (ADR-049, ADR-050).
     */
    public function isIssuable(?CarbonInterface $at = null): bool
    {
        return $this->isGivenOut() && $this->isOnOffer($at);
    }

    /**
     * Whether a banner or a pop-up may open it (Content): open, with copies left under its cap. One Campaigns,
     * Automations and Rewards give out (`isIssuable`), or a direct one, in Wallets from its first day (`isInWallets`).
     */
    public function isOnOffer(?CarbonInterface $at = null): bool
    {
        return $this->isOpen($at) && $this->copiesLeft() !== 0;
    }

    /**
     * Whether a Direct to Wallet Voucher is in Wallets now (ADR-049): on offer, and its first day come.
     */
    public function isInWallets(?CarbonInterface $at = null): bool
    {
        return $this->isDirect() && $this->isOnOffer($at) && $this->valid_from !== null
            && $this->valid_from->toDateString() <= BusinessDay::on($at ?? now())->toDateString();
    }

    /**
     * Why it cannot be issued now, in staff's words, or null when it can.
     */
    public function notIssuableReason(?CarbonInterface $at = null): ?string
    {
        return $this->notOnOfferReason($at) ?? match (true) {
            $this->isDirect() => __('That Voucher goes straight to Wallets: nothing gives it out.'),
            $this->isPromo() => __('Members collect that Voucher with a promo code: nothing gives it out.'),
            default => null,
        };
    }

    /**
     * Why it is not on offer now (`isOnOffer`), in staff's words, or null when it is: what a banner's button may open.
     */
    public function notOnOfferReason(?CarbonInterface $at = null): ?string
    {
        return match (true) {
            $this->isEnded() => __('That Voucher has ended.'),
            $this->status === VoucherStatus::Draft => __('That Voucher is still a draft.'),
            $this->status === VoucherStatus::Paused => __('That Voucher is paused.'),
            $this->terms()->expiredAt($at ?? now()) => __('That Voucher has expired.'),
            $this->copiesLeft() === 0 => __('That Voucher has no copies left under its cap.'),
            default => null,
        };
    }

    /**
     * How many more copies can be issued under the total cap, or null for no cap.
     */
    public function copiesLeft(): ?int
    {
        return $this->cap_total === null ? null : max(0, $this->cap_total - $this->copies()->count());
    }

    /**
     * Not ended.
     *
     * @param  Builder<Voucher>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('ended_at')->where('status', '<>', VoucherStatus::Ended);
    }

    /**
     * The copies given to Members, which its figures and caps count: not the test copies Send to Test Members puts in
     * test Members' Wallets (HITL 63).
     *
     * @return HasMany<MemberVoucher, $this>
     */
    public function copies(): HasMany
    {
        return $this->hasMany(MemberVoucher::class)->where('test', false);
    }

    /**
     * @return HasMany<OfferIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(OfferIssue::class);
    }

    /**
     * A promo Voucher's code batches (ADR-050).
     *
     * @return HasMany<VoucherCodeBatch, $this>
     */
    public function codeBatches(): HasMany
    {
        return $this->hasMany(VoucherCodeBatch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

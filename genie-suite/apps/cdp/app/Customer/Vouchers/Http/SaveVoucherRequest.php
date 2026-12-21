<?php

namespace App\Customer\Vouchers\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Customer\Rewards\Http\SaveRewardRequest;
use App\Customer\Vouchers\DiscountType;
use App\Customer\Vouchers\Distribution;
use App\Customer\Vouchers\OrderType;
use App\Customer\Vouchers\PromoKind;
use App\Customer\Vouchers\PromoWho;
use App\Customer\Vouchers\UsesPeriod;
use App\Customer\Vouchers\Validity;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCodes;
use App\Customer\Vouchers\VoucherKind;
use App\Customer\Vouchers\VoucherReferences;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\WhoCanUse;
use App\Segments\SegmentMembers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A Voucher as staff save it (slice 7; ADR-041): a discount, an amount or a percentage off the bill or some menu
 * items, a cash voucher, an amount that pays the bill, bonus points, a multiplier of the points the order or some
 * menu items earn (HITL 27), or a line-level deal (Buy 1 Free 1, Buy X Get Y, Free item, Member price, Bundle;
 * `dealRules`), which names its own items and has no Eligible Items, and no minimum spend but a Free item's. Once it has been issued, or a Direct to Wallet one is in Wallets (Voucher::termsFixed),
 * only its name and caps change: its terms are fixed (D9), and its total cap cannot go below the copies issued. Its limits on use (HITL 31) are terms, but the daily cap per outlet,
 * which is a cap. Amounts are in sen. An empty list of outlets, order types, days or menu items means any. When it can
 * be used (v1.1's When It Can Be Used) is its days, with up to three times in the day that neither overlap nor end
 * before they start (none, or one from 00:00 to 24:00, for all day), and whether not on public holidays. Who can
 * use it (v1.1's Who Can Use It) is all Members, or at least one of the programme's tiers or of the Tenant's Segments.
 * Staff no longer write a description (v1.1's builder has none): a Voucher keeps the one it has, and a new one has
 * none.
 *
 * Create Voucher (a new Voucher, or a draft's PUT) takes every term, and how Members get it (v1.1's Distribution): Save
 * to Catalogue, Redeem with Points, a Reward in Points-to-voucher at a price, with an optional limit per Member and
 * last day to redeem, or Direct to Wallet (ADR-049): every eligible Member has it while it is active, on fixed dates or
 * until paused, with no copies per Member, and only while nothing that gives Vouchers out names it; or Promo Code
 * (ADR-050): one Shared code, 4 to 16 letters or numbers no other Voucher has, or a number of Unique codes, 1 to
 * 100,000, with an optional prefix and suffix of up to 6, and who can collect a code. Codes are typed loosely, in any
 * case with spaces or dashes, and kept in capitals. Before the first copy, Edit Terms changes a promo Voucher's Promo
 * Code too. Save as Draft (`vouchers.drafts.*`, ADR-041 §3) takes what is set so far: each term may be
 * missing, the name too ('' then), but what is set is checked as Create checks it, but for a day already gone by, and a
 * Promo Code, which it keeps as typed (`draftState`).
 */
final class SaveVoucherRequest extends FormRequest
{
    /**
     * Outlets and items a Voucher may name: enough for any Tenant's whole list, so Select All in the builder's pickers
     * always saves (v1.1's sample has 78 outlets); the cap only stops a runaway request.
     */
    public const int MAX_OUTLETS = 500;

    public const int MAX_MENU_ITEMS = 2000;

    /** The most items a Bundle takes. */
    public const int MAX_BUNDLE_ITEMS = 20;

    /** v1.1's Add Time: up to three times in the day. */
    public const int MAX_TIMES = 3;

    /** v1.1's Distribution: how Members get it. */
    public const array DISTRIBUTIONS = ['catalogue', 'points', 'promo_code', 'wallet'];

    /** The builder's steps, from 0: Offer, Eligibility, Schedule, Limits, Distribution and Review. */
    private const int LAST_STEP = 5;

    protected function prepareForValidation(): void
    {
        $trimmed = fn (mixed $value): mixed => is_string($value) ? trim($value) : $value;
        $ids = fn (string $key): mixed => is_array($this->input($key))
            ? array_values(array_filter(array_map($trimmed, $this->input($key)), fn (mixed $id): bool => $id !== null && $id !== ''))
            : $this->input($key);

        $this->merge([
            'name' => $trimmed($this->input('name')),
            'outlet_ids' => $ids('outlet_ids'),
            'menu_item_ids' => $ids('menu_item_ids'),
            'deal_item_ids' => $ids('deal_item_ids'),
            'get_item_id' => $trimmed($this->input('get_item_id')),
            // A discount valid on fixed days, unless said otherwise.
            'kind' => $this->input('kind') ?? VoucherKind::Discount->value,
            'validity' => $this->input('validity') ?? Validity::Fixed->value,
            'uses_period' => $this->input('uses_period') ?? UsesPeriod::Total->value,
            'stackable' => $this->input('stackable') ?? false,
            'who_can_use' => $this->input('who_can_use') ?? WhoCanUse::All->value,
            // Codes are kept in capitals, typed loosely; a Shared code unless said otherwise.
            'promo_kind' => $this->input('promo_kind') ?? PromoKind::Shared->value,
            'promo_who' => $this->input('promo_who') ?? PromoWho::Any->value,
            ...collect(['promo_code', 'promo_prefix', 'promo_suffix'])
                ->mapWithKeys(fn (string $key): array => [$key => is_string($this->input($key)) ? VoucherCodes::normalise($this->input($key)) : $this->input($key)])
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => [$this->drafting() ? 'nullable' : 'required', 'string', 'max:100'],
            'cap_total' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            // A direct Voucher's copies are made as orders hold it, so only its uses per Member limit a Member.
            'cap_per_member' => [Rule::prohibitedIf(fn (): bool => $this->direct()), 'nullable', 'integer', 'min:1', 'max:1000'],
            'daily_cap_per_outlet' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            // Edit Terms' Availability (CDP hi-fi v1.0 `voucher-terms.html`, HITL 32): only a live Voucher pauses.
            'paused' => [Rule::prohibitedIf(fn (): bool => ! ($this->voucher()?->isPausable() ?? false)), 'boolean'],
        ];

        if ($this->voucher()?->termsFixed()) {
            return $rules;
        }

        // A draft may lack any term; Create needs each.
        $need = $this->drafting() ? 'nullable' : 'required';
        $both = ! $this->drafting() || ($this->filled('valid_from') && $this->filled('valid_until'));

        return [
            ...$rules,
            'kind' => ['required', Rule::enum(VoucherKind::class)],
            'discount_type' => ['exclude_unless:kind,discount', 'required', Rule::enum(DiscountType::class)],
            // A discount's amount off, or a cash voucher's value.
            'amount' => ['exclude_unless:kind,discount,cash', 'exclude_if:discount_type,percent', $need, 'integer', 'min:1', 'max:100000000'],
            'percent' => ['exclude_unless:kind,discount', 'exclude_unless:discount_type,percent', $need, 'integer', 'min:1', 'max:100'],
            'max_discount' => ['exclude_unless:kind,discount', 'exclude_unless:discount_type,percent', 'nullable', 'integer', 'min:1', 'max:100000000'],
            // Bonus points' multiplier in percent: ×1.5 to ×10, in halves (HITL 27).
            'points_multiplier' => ['exclude_unless:kind,bonus_points', $need, 'integer', 'min:150', 'max:1000', 'multiple_of:50'],
            // A Free item's Minimum Subtotal is optional (v1.1's "None"); the other line-level kinds have none.
            'min_spend' => ['exclude_unless:kind,discount,bonus_points,free_item', Rule::requiredIf(fn (): bool => ! $this->drafting() && $this->input('kind') !== VoucherKind::FreeItem->value), 'nullable', 'integer', 'min:0', 'max:100000000'],
            'menu_item_ids' => ['exclude_unless:kind,discount,bonus_points', 'nullable', 'array', 'max:'.self::MAX_MENU_ITEMS],
            'menu_item_ids.*' => ['string', 'max:100', 'distinct'],
            ...$this->dealRules($need),
            // Direct to Wallet's Valid For: until paused, or on fixed dates; a copy given out lasts its own days.
            'validity' => ['required', Rule::enum(Validity::class)->only($this->direct() ? [Validity::UntilPaused, Validity::Fixed] : [Validity::Fixed, Validity::Days, Validity::MonthEnd])],
            'validity_days' => ['exclude_unless:validity,days', $need, 'integer', 'min:1', 'max:366'],
            'valid_from' => [$need, 'date_format:Y-m-d'],
            // A draft may keep a day gone by: Create says so. Until paused has no last day.
            'valid_until' => ['exclude_if:validity,until_paused', $need, 'date_format:Y-m-d', ...($both ? ['after_or_equal:valid_from'] : []), ...($this->drafting() ? [] : ['after_or_equal:'.BusinessDay::today()->toDateString()])],
            'outlet_ids' => ['nullable', 'array', 'max:'.self::MAX_OUTLETS],
            'outlet_ids.*' => ['string', 'max:100', 'distinct'],
            // v1.1: at least one order type. A draft may have none yet.
            'order_types' => [$need, 'array'],
            'order_types.*' => [Rule::enum(OrderType::class), 'distinct'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'times' => ['nullable', 'array', 'max:'.self::MAX_TIMES],
            'times.*' => ['required', 'array:starts_at,ends_at'],
            'times.*.starts_at' => ['required', 'date_format:H:i'],
            // Until midnight is 24:00.
            'times.*.ends_at' => ['required', 'regex:/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/'],
            'not_on_public_holidays' => ['boolean'],
            // Its limits on use (HITL 31): none, but each copy used once, unless said otherwise.
            'uses_per_member' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'uses_period' => ['required', Rule::enum(UsesPeriod::class)],
            'stackable' => ['required', 'boolean'],
            'who_can_use' => ['required', Rule::enum(WhoCanUse::class)],
            'tier_codes' => ['exclude_unless:who_can_use,tiers', $need, 'array'],
            'tier_codes.*' => ['required', 'string', 'distinct', Rule::in(array_column(app(ProgrammeTiers::class)->current(), 'code'))],
            'segment_ids' => ['exclude_unless:who_can_use,segments', $need, 'array'],
            'segment_ids.*' => ['required', 'integer', 'distinct'],
            ...($this->voucher() === null || $this->voucher()->isDraft() ? $this->distributionRules($need) : []),
            ...$this->promoRules(),
        ];
    }

    /**
     * A line-level Voucher's deal (v1.1's Offer step): its items, one, or a Bundle's 2 to 20 (a draft's may have one
     * yet); Buy X Get Y's item got, its quantities, 1 to 99, and its percent off the items got, 1 to 99, or none when
     * free; a Member price's or a Bundle's price, above RM 0. There are no menu prices, so no check that a price is
     * below the menu's: the hold answers `nothing_off` (slice V13).
     *
     * @return array<string, mixed>
     */
    private function dealRules(string $need): array
    {
        $bundle = $this->input('kind') === VoucherKind::Bundle->value;
        $lineKinds = implode(',', array_map(fn (VoucherKind $kind): string => $kind->value, array_filter(VoucherKind::cases(), fn (VoucherKind $kind): bool => $kind->takesOffLines())));

        return [
            'deal_item_ids' => ["exclude_unless:kind,{$lineKinds}", $need, 'array', ...($bundle ? ['min:'.($this->drafting() ? 1 : 2), 'max:'.self::MAX_BUNDLE_ITEMS] : ['size:1'])],
            'deal_item_ids.*' => ['required', 'string', 'max:100', 'distinct'],
            'get_item_id' => ['exclude_unless:kind,buy_x_get_y', $need, 'string', 'max:100'],
            'buy_qty' => ['exclude_unless:kind,buy_x_get_y', $need, 'integer', 'min:1', 'max:99'],
            'get_qty' => ['exclude_unless:kind,buy_x_get_y', $need, 'integer', 'min:1', 'max:99'],
            'get_percent' => ['exclude_unless:kind,buy_x_get_y', 'nullable', 'integer', 'min:1', 'max:99'],
            'deal_price' => ['exclude_unless:kind,member_price,bundle', $need, 'integer', 'min:1', 'max:100000000'],
        ];
    }

    /**
     * Promo Code (v1.1 `codeForm`), for a promo Voucher: a Shared code or a number of Unique codes, and who can collect
     * one. A draft keeps them as typed (`draftState`), so only their type is checked; the columns take only what Create
     * would.
     *
     * @return array<string, mixed>
     */
    private function promoRules(): array
    {
        if (! $this->promo()) {
            return [];
        }

        if ($this->drafting()) {
            return [
                'promo_kind' => ['required', Rule::enum(PromoKind::class)],
                'promo_code' => ['nullable', 'string', 'max:40'],
                'promo_count' => ['nullable', 'integer', 'min:0', 'max:10000000'],
                'promo_prefix' => ['nullable', 'string', 'max:40'],
                'promo_suffix' => ['nullable', 'string', 'max:40'],
                'promo_who' => ['required', Rule::enum(PromoWho::class)],
            ];
        }

        return [
            'promo_kind' => ['required', Rule::enum(PromoKind::class)],
            'promo_code' => ['exclude_unless:promo_kind,shared', 'required', 'string', 'regex:'.VoucherCodes::SHARED_CODE],
            'promo_count' => ['exclude_unless:promo_kind,unique', 'required', 'integer', 'min:1', 'max:'.VoucherCodes::MAX_CODES],
            'promo_prefix' => ['exclude_unless:promo_kind,unique', 'nullable', 'string', 'regex:'.VoucherCodes::AFFIX],
            'promo_suffix' => ['exclude_unless:promo_kind,unique', 'nullable', 'string', 'regex:'.VoucherCodes::AFFIX],
            'promo_who' => ['required', Rule::enum(PromoWho::class)],
        ];
    }

    /**
     * How Members get a new Voucher (v1.1's step 5): Save to Catalogue, Redeem with Points with its Reward's price,
     * redemptions per Member (none for Unlimited) and last day to redeem, as Points-to-voucher limits a Reward
     * (SaveRewardRequest), or Direct to Wallet. Edit of a created Voucher shows it, read only.
     *
     * @return array<string, mixed>
     */
    private function distributionRules(string $need): array
    {
        return [
            'distribution' => [$need, Rule::in(self::DISTRIBUTIONS)],
            'points' => ['exclude_unless:distribution,points', $need, 'integer', 'min:1', 'max:'.SaveRewardRequest::MAX_POINTS],
            'redemptions_per_member' => ['exclude_unless:distribution,points', 'nullable', 'integer', 'min:1', 'max:'.SaveRewardRequest::MAX_REDEMPTIONS_PER_MEMBER],
            'redeem_until' => ['exclude_unless:distribution,points', 'nullable', 'date_format:Y-m-d', ...($this->drafting() ? [] : ['after_or_equal:'.BusinessDay::today()->toDateString()])],
            'step' => ['nullable', 'integer', 'between:0,'.self::LAST_STEP],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $voucher = $this->voucher();

            // A cap below the copies already issued would leave it over its cap.
            if ($voucher !== null && $this->filled('cap_total') && $this->integer('cap_total') < ($issued = $voucher->copies()->count())) {
                $validator->errors()->add('cap_total', __('The cap cannot be below the :count copies already issued.', ['count' => $issued]));
            }

            // A Reward's last day to redeem is in its Voucher's days, as Points-to-voucher's is.
            if ($this->input('distribution') === 'points' && $this->filled('redeem_until') && $this->filled('valid_until') && ! $validator->errors()->has('redeem_until') && ! $validator->errors()->has('valid_until')
                && $this->input('redeem_until') > $this->input('valid_until')) {
                $validator->errors()->add('redeem_until', __('Choose a day no later than the Voucher\'s last day, :day.', ['day' => CarbonImmutable::parse($this->input('valid_until'))->format('j M Y')]));
            }

            // Nothing gives a direct or a promo Voucher out (ADR-049, ADR-050): a draft a Campaign, an Automation or a
            // Reward names stays as it is given.
            if ($voucher !== null && $voucher->isDraft() && in_array($this->input('distribution'), ['wallet', 'promo_code'], true) && $voucher->isGivenOut() && app(VoucherReferences::class)->givers($voucher->id)) {
                $validator->errors()->add('distribution', $this->input('distribution') === 'wallet'
                    ? __('A campaign, automation or reward gives this voucher out, so it cannot go Direct to Wallet.')
                    : __('A campaign, automation or reward gives this voucher out, so it cannot be collected by promo code.'));
            }

            // A shared code is the Tenant's forever (ADR-050): no other Voucher's, ended ones too.
            if (! $this->drafting() && $this->promo() && ! ($voucher?->termsFixed() ?? false) && $this->input('promo_kind') === PromoKind::Shared->value && ! $validator->errors()->has('promo_code')
                && ($owner = app(VoucherCodes::class)->takenBy((string) $this->input('promo_code'), $voucher?->id)) !== null) {
                $validator->errors()->add('promo_code', __('This code is already used by :name.', ['name' => $owner]));
            }

            // v1.1's rule for the times in the day: each ends after it starts, and none overlaps another. A draft keeps
            // them as they are (v1.1 `saveAsDraft`): Create says so.
            if (! $this->drafting() && ! ($voucher?->termsFixed() ?? false) && ($times = $this->times()) !== null && ! $validator->errors()->has('times*') && ! self::timesInOrder($times)) {
                $validator->errors()->add('times', __('End time must be after start time, and times can\'t overlap.'));
            }

            // The Tenant's own Segments, archived or not: one a stored Voucher names may have been archived since.
            if (! ($voucher?->termsFixed() ?? false) && $this->input('who_can_use') === WhoCanUse::Segments->value && is_array($ids = $this->input('segment_ids')) && $ids !== [] && ! $validator->errors()->has('segment_ids*')) {
                $ids = array_map(intval(...), $ids);

                if (count(app(SegmentMembers::class)->names($ids)) !== count(array_unique($ids))) {
                    $validator->errors()->add('segment_ids', __('One of the chosen segments no longer exists.'));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'valid_until.after_or_equal' => __('The last day must be on or after the first day, and not in the past.'),
            'times.max' => __('Add up to :max times.', ['max' => self::MAX_TIMES]),
            'order_types.required' => __('Choose at least one order type.'),
            'tier_codes.required' => __('Choose at least one tier.'),
            'tier_codes.*.in' => __('One of the chosen tiers is no longer in the loyalty programme.'),
            'segment_ids.required' => __('Choose at least one segment.'),
            'distribution.required' => __('Choose how members get this voucher.'),
            'points.required' => __('Enter points to redeem.'),
            'redemptions_per_member.min' => __('Enter at least 1 redemption per member.'),
            'redemptions_per_member.integer' => __('Enter at least 1 redemption per member.'),
            'redeem_until.after_or_equal' => __('Choose today or a later day.'),
            'validity.enum' => $this->direct()
                ? __('Direct to Wallet lasts until paused or between fixed dates.')
                : __('Choose how long the voucher is valid for.'),
            'cap_per_member.prohibited' => __('A Direct to Wallet voucher has no copies per member: limit its uses per member instead.'),
            'promo_code.required' => __('Use 4 to 16 letters or numbers, no spaces.'),
            'promo_code.regex' => __('Use 4 to 16 letters or numbers, no spaces.'),
            'promo_count.*' => __('Enter between 1 and 100,000 codes.'),
            'promo_prefix.regex' => __('Use letters or numbers only, up to 6.'),
            'promo_suffix.regex' => __('Use letters or numbers only, up to 6.'),
            // v1.1's Offer step (`errList` step 0) for the line-level kinds.
            'deal_item_ids.*' => match ($this->input('kind')) {
                VoucherKind::FreeItem->value => __('Choose the free item.'),
                VoucherKind::MemberPrice->value => __('Choose an item.'),
                VoucherKind::Bundle->value => __('Choose at least 2 items for a bundle.'),
                default => __('Choose the item to buy.'),
            },
            'get_item_id.*' => __('Choose the item they get.'),
            'buy_qty.*' => __('Enter a quantity of 1 or more.'),
            'get_qty.*' => __('Enter a quantity of 1 or more.'),
            'get_percent.*' => __('Enter a discount between 1% and 99%.'),
            'deal_price.*' => $this->input('kind') === VoucherKind::Bundle->value
                ? __('Enter a bundle price above RM 0.')
                : __('Enter a member price above RM 0.'),
            ...($this->input('kind') === VoucherKind::FreeItem->value ? ['min_spend.*' => __('Enter an amount of RM 0 or more.')] : []),
        ];
    }

    /**
     * What to save: the name and caps, whether a live Voucher is paused, and the terms while they are not fixed
     * (Voucher::termsFixed), with how Members get a new Voucher or a draft: Direct to Wallet, or the catalogue (Redeem
     * with Points too, whose Reward is its own record). `$saved` is the Voucher's row as it is saved, locked: its terms
     * may have become fixed since the request was checked (a Member collected its promo code meanwhile).
     *
     * @return array<string, mixed>
     */
    public function voucherAttributes(?Voucher $saved = null): array
    {
        $saved ??= $this->voucher();

        $attributes = [
            'name' => $this->string('name')->toString(),
            'cap_total' => $this->filled('cap_total') ? $this->integer('cap_total') : null,
            'cap_per_member' => $this->filled('cap_per_member') ? $this->integer('cap_per_member') : null,
            'daily_cap_per_outlet' => $this->filled('daily_cap_per_outlet') ? $this->integer('daily_cap_per_outlet') : null,
            ...($this->has('paused') ? ['status' => $this->boolean('paused') ? VoucherStatus::Paused : VoucherStatus::Active] : []),
        ];

        if ($saved?->termsFixed()) {
            return $attributes;
        }

        $kind = VoucherKind::from($this->string('kind')->toString());
        $cash = $kind === VoucherKind::Cash;
        $bonus = $kind === VoucherKind::BonusPoints;
        $lines = $kind->takesOffLines();
        $bxgy = $kind === VoucherKind::BuyXGetY;
        $percent = $kind === VoucherKind::Discount && $this->input('discount_type') === DiscountType::Percent->value;
        // An empty list is any: `filled()` counts an empty array as filled.
        $list = fn (string $key): ?array => is_array($this->input($key)) && $this->input($key) !== [] ? array_values($this->input($key)) : null;
        // A draft may not have it yet.
        $number = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;
        $validity = $this->string('validity')->toString();
        $who = WhoCanUse::from($this->string('who_can_use')->toString());

        return [
            ...$attributes,
            // Edit of a created Voucher keeps how it is given.
            ...($saved === null || $saved->isDraft() ? ['distribution' => match (true) {
                $this->direct() => Distribution::Wallet->value,
                $this->promo() => Distribution::PromoCode->value,
                default => Distribution::Catalogue->value,
            }] : []),
            ...$this->promoAttributes(),
            'kind' => $kind->value,
            'discount_type' => $kind === VoucherKind::Discount ? $this->input('discount_type') : null,
            'amount' => $percent || $bonus || $lines ? null : $number('amount'),
            'percent' => $percent ? $number('percent') : null,
            'max_discount' => $percent ? $number('max_discount') : null,
            // Of the line-level kinds, only a Free item has a minimum spend (its Minimum Subtotal).
            'min_spend' => $cash || ($lines && $kind !== VoucherKind::FreeItem) ? 0 : ($number('min_spend') ?? 0),
            'menu_item_ids' => $cash || $lines ? null : $list('menu_item_ids'),
            'deal_item_ids' => $lines ? $list('deal_item_ids') : null,
            'get_item_id' => $bxgy && $this->filled('get_item_id') ? $this->string('get_item_id')->toString() : null,
            'buy_qty' => $bxgy ? $number('buy_qty') : null,
            'get_qty' => $bxgy ? $number('get_qty') : null,
            'get_percent' => $bxgy ? $number('get_percent') : null,
            'deal_price' => in_array($kind, [VoucherKind::MemberPrice, VoucherKind::Bundle], true) ? $number('deal_price') : null,
            'validity' => $validity,
            'validity_days' => $validity === Validity::Days->value ? $number('validity_days') : null,
            'valid_from' => $this->filled('valid_from') ? $this->input('valid_from') : null,
            'valid_until' => $validity !== Validity::UntilPaused->value && $this->filled('valid_until') ? $this->input('valid_until') : null,
            'outlet_ids' => $list('outlet_ids'),
            // Every type is any (null), as a Voucher saved before v1.1's rule keeps it: one "any" for the engine.
            'order_types' => ($types = $list('order_types')) === null || array_diff(array_column(OrderType::cases(), 'value'), $types) === [] ? null : $types,
            // A draft's unfinished When stays in its builder state (draftState), and it has none here until finished.
            'days' => ($days = $list('days')) === null || $this->unfinishedWhen() !== null ? null : collect($days)->map(intval(...))->sort()->values()->all(),
            'times' => $this->unfinishedWhen() !== null ? null : $this->times(),
            'not_on_public_holidays' => $this->boolean('not_on_public_holidays'),
            'uses_per_member' => $number('uses_per_member'),
            // Without a limit, the period means nothing: kept in total.
            'uses_period' => $this->filled('uses_per_member') ? $this->input('uses_period') : UsesPeriod::Total->value,
            'stackable' => ! $cash && $this->boolean('stackable'),
            'points_multiplier' => $bonus ? $number('points_multiplier') : null,
            'who_can_use' => $who->value,
            // A draft may have none picked yet.
            'tier_codes' => $who === WhoCanUse::Tiers ? array_values($this->input('tier_codes') ?? []) : null,
            'segment_ids' => $who === WhoCanUse::Segments ? array_map(intval(...), array_values($this->input('segment_ids') ?? [])) : null,
        ];
    }

    /**
     * A promo Voucher's Promo Code columns, none for any other. A draft's that Create would not take are left out (its
     * builder state keeps them as typed): a shared code that is not one, or another Voucher's, and a count out of range.
     *
     * @return array{promo_kind: string|null, promo_code: string|null, promo_count: int|null, promo_prefix: string|null, promo_suffix: string|null, promo_who: string|null}
     */
    private function promoAttributes(): array
    {
        if (! $this->promo()) {
            return ['promo_kind' => null, 'promo_code' => null, 'promo_count' => null, 'promo_prefix' => null, 'promo_suffix' => null, 'promo_who' => null];
        }

        $kind = PromoKind::from($this->string('promo_kind')->toString());
        $text = fn (string $key): ?string => is_string($this->input($key)) && $this->input($key) !== '' ? $this->input($key) : null;
        $code = $kind === PromoKind::Shared ? $text('promo_code') : null;
        $count = $kind === PromoKind::Unique && $this->filled('promo_count') ? $this->integer('promo_count') : null;
        $affix = fn (string $key): ?string => $kind === PromoKind::Unique && ($value = $text($key)) !== null && preg_match(VoucherCodes::AFFIX, $value) === 1 ? $value : null;

        if ($this->drafting()) {
            $code = $code !== null && preg_match(VoucherCodes::SHARED_CODE, $code) === 1 && app(VoucherCodes::class)->takenBy($code, $this->voucher()?->id) === null ? $code : null;
            $count = $count !== null && $count >= 1 && $count <= VoucherCodes::MAX_CODES ? $count : null;
        }

        return [
            'promo_kind' => $kind->value,
            'promo_code' => $code,
            'promo_count' => $count,
            'promo_prefix' => $affix('promo_prefix'),
            'promo_suffix' => $affix('promo_suffix'),
            'promo_who' => $this->string('promo_who')->toString(),
        ];
    }

    /**
     * The times in the day as saved: by start, and null for none or one from 00:00 to 24:00 (all day).
     *
     * @return list<array{starts_at: string, ends_at: string}>|null
     */
    private function times(): ?array
    {
        $times = $this->windows();

        return $times === [] || $times === [['starts_at' => '00:00', 'ends_at' => '24:00']] ? null : $times;
    }

    /**
     * The times in the day as sent, by start.
     *
     * @return list<array{starts_at: string, ends_at: string}>
     */
    private function windows(): array
    {
        return collect(is_array($this->input('times')) ? $this->input('times') : [])
            ->map(fn (mixed $window): array => ['starts_at' => (string) data_get($window, 'starts_at'), 'ends_at' => (string) data_get($window, 'ends_at')])
            ->sortBy('starts_at')
            ->values()
            ->all();
    }

    /**
     * A draft's When It Can Be Used as staff left it unfinished, which v1.1's Save as Draft keeps: times that overlap
     * or end before they start, with the days chosen. A Voucher's `days` and `times` hold only a When it could be used
     * by, so the draft keeps this in its builder state (Voucher::$draft) and has no days or times until it is finished;
     * the builder brings it back, with what it needs. Null for a When a Voucher could have (no days is every day, here
     * as at Create), and for any save but Save as Draft.
     *
     * @return array{days: list<int>, times: list<array{starts_at: string, ends_at: string}>}|null
     */
    private function unfinishedWhen(): ?array
    {
        $times = $this->windows();

        if (! $this->drafting() || self::timesInOrder($times)) {
            return null;
        }

        return ['days' => collect(is_array($this->input('days')) ? $this->input('days') : [])->map(intval(...))->sort()->values()->all(), 'times' => $times];
    }

    /**
     * Whether each time ends after it starts, and each starts at or after the one before ends.
     *
     * @param  list<array{starts_at: string, ends_at: string}>  $times  by start
     */
    private static function timesInOrder(array $times): bool
    {
        foreach ($times as $i => $window) {
            if ($window['ends_at'] <= $window['starts_at'] || ($i > 0 && $window['starts_at'] < $times[$i - 1]['ends_at'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Save as Draft (ADR-041 §3), rather than Create Voucher or Save Changes.
     */
    public function drafting(): bool
    {
        return $this->routeIs('vouchers.drafts.store', 'vouchers.drafts.update');
    }

    /**
     * The builder's choices a draft keeps that have no column (Voucher::$draft): how Members get it, with Redeem with
     * Points' price, redemptions per Member and last day to redeem, an unfinished When It Can Be Used (unfinishedWhen),
     * Choose Outlets with none ticked yet (sent as no outlet IDs, where All Outlets sends none at all; the column keeps
     * null, every outlet), Order Types with none ticked yet (the column's null is every type), Promo Code as typed (v1.1 `saveAsDraft` keeps it: its columns take only what Create would),
     * a Buy X Get Y left At a Discount with no percent yet (its column's null is Free), and the step staff left it on.
     *
     * @return array{state: array{distribution: string|null, points: int|null, redemptions_per_member: int|null, redeem_until: string|null, when: array{days: list<int>, times: list<array{starts_at: string, ends_at: string}>}|null, choose_outlets: bool, no_order_types: bool, promo: array{kind: string, code: string|null, count: int|null, prefix: string|null, suffix: string|null, who: string}|null, get_kind: 'percent'|null}, step: int|null}
     */
    public function draftState(): array
    {
        $points = $this->input('distribution') === 'points';

        return [
            'state' => [
                'distribution' => $this->filled('distribution') ? $this->string('distribution')->toString() : null,
                'points' => $points && $this->filled('points') ? $this->integer('points') : null,
                'redemptions_per_member' => $points && $this->filled('redemptions_per_member') ? $this->integer('redemptions_per_member') : null,
                'redeem_until' => $points && $this->filled('redeem_until') ? $this->string('redeem_until')->toString() : null,
                'when' => $this->unfinishedWhen(),
                'choose_outlets' => $this->input('outlet_ids') === [],
                'no_order_types' => $this->input('order_types') === [],
                'promo' => $this->promo() ? [
                    'kind' => $this->string('promo_kind')->toString(),
                    'code' => $this->filled('promo_code') ? $this->string('promo_code')->toString() : null,
                    'count' => $this->filled('promo_count') ? $this->integer('promo_count') : null,
                    'prefix' => $this->filled('promo_prefix') ? $this->string('promo_prefix')->toString() : null,
                    'suffix' => $this->filled('promo_suffix') ? $this->string('promo_suffix')->toString() : null,
                    'who' => $this->string('promo_who')->toString(),
                ] : null,
                // Buy X Get Y left At a Discount with no percent yet: its terms keep no percent, which reads as Free.
                'get_kind' => $this->input('kind') === VoucherKind::BuyXGetY->value && $this->input('get_kind') === 'percent' && ! $this->filled('get_percent') ? 'percent' : null,
            ],
            'step' => $this->filled('step') ? $this->integer('step') : null,
        ];
    }

    /**
     * Redeem with Points' Reward (v1.1 `voucher-builder.html` step 5) for the Voucher just created: on sale in
     * Points-to-voucher by the Voucher's name, to every Member its Who Can Use It lets (so no Tiers of its own). Null
     * for Save to Catalogue.
     *
     * @return array{voucher_id: int, name: string, description: string|null, points: int, active: true, tiers: null, redemptions_per_member: int|null, redeem_until: string|null}|null
     */
    public function rewardAttributes(Voucher $voucher): ?array
    {
        if ($this->input('distribution') !== 'points') {
            return null;
        }

        return [
            'voucher_id' => $voucher->id,
            'name' => $voucher->name,
            'description' => $voucher->description,
            'points' => $this->integer('points'),
            'active' => true,
            'tiers' => null,
            'redemptions_per_member' => $this->filled('redemptions_per_member') ? $this->integer('redemptions_per_member') : null,
            'redeem_until' => $this->filled('redeem_until') ? $this->string('redeem_until')->toString() : null,
        ];
    }

    /**
     * Whether the Voucher goes Direct to Wallet: as chosen, for a new one or a draft; as created, for one saved before.
     */
    private function direct(): bool
    {
        $voucher = $this->voucher();

        return $voucher === null || $voucher->isDraft() ? $this->input('distribution') === 'wallet' : $voucher->isDirect();
    }

    /**
     * Whether Members collect the Voucher by promo code (ADR-050): as chosen, for a new one or a draft; as created, for
     * one saved before.
     */
    private function promo(): bool
    {
        $voucher = $this->voucher();

        return $voucher === null || $voucher->isDraft() ? $this->input('distribution') === 'promo_code' : $voucher->isPromo();
    }

    private function voucher(): ?Voucher
    {
        $voucher = $this->route('voucher');

        return $voucher instanceof Voucher ? $voucher : null;
    }
}

<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\PublicHolidays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A Voucher's value and its conditions (slice 7, D3, D6; ADR-041), fixed once it is first issued (D9). Days and times
 * are Malaysian, as the Tenants' are (BusinessDay).
 *
 * A discount takes an amount or a percentage off the bill, or off its lines for some menu items, before service charge
 * and tax. A cash voucher pays the bill after tax, like cash: its value pays what is left, and the rest is forfeited.
 * A bonus points Voucher takes nothing off: the order, or its lines for some menu items, earns extra points (HITL 27,
 * BonusPoints). A line-level Voucher (Buy 1 Free 1, Buy X Get Y, Free item, Member price, Bundle) takes units of its
 * items off their lines, worked out on the lines' quantities and unit prices (LineDeals).
 */
final readonly class Terms
{
    /**
     * @param  DiscountType|null  $discountType  null for a cash or a bonus points voucher
     * @param  int|null  $amount  in sen: a discount's amount off (DiscountType::Amount), or a cash voucher's value
     * @param  int|null  $percent  1 to 100, for DiscountType::Percent
     * @param  int|null  $maxDiscount  in sen, the most a percentage takes off; null for no cap
     * @param  int  $minSpend  in sen, the least amount due for a discount or bonus points; 0 for none
     * @param  CarbonImmutable|null  $validUntil  null for no last day: a Direct to Wallet Voucher's until paused (ADR-049)
     * @param  list<string>|null  $outletIds  null for any outlet
     * @param  list<OrderType>|null  $orderTypes  null for any type
     * @param  list<int>|null  $days  ISO days of the week, 1 for Monday; null for every day
     * @param  list<array{starts_at: string, ends_at: string}>|null  $times  up to three times in the day (HH:MM, by start,
     *                                                                       `ends_at` not included, 24:00 for midnight) on
     *                                                                       each of `$days`; null for all day
     * @param  list<string>|null  $menuItemIds  a discount's or bonus points' menu items; null for the whole bill
     * @param  int|null  $usesPerMember  the most times one Member uses it in `$usesPeriod` (HITL 31); null for no limit
     *                                   but the copies they hold
     * @param  bool  $stackable  whether it can be used with other Vouchers on the same order
     * @param  int|null  $pointsMultiplier  a bonus points voucher's multiplier in percent, 200 for ×2 points (HITL 27)
     * @param  WhoCanUse  $whoCanUse  all Members, or some tiers' or Segments' (VoucherEligibility checks it, as it reads
     *                                the Members' tiers and Segments)
     * @param  list<string>|null  $tierCodes  for WhoCanUse::Tiers
     * @param  list<int>|null  $segmentIds  for WhoCanUse::Segments
     * @param  bool  $notOnPublicHolidays  not on the public holidays most states keep (PublicHolidays::isVoucherHoliday)
     * @param  list<string>|null  $dealItemIds  a line-level Voucher's items: Buy 1 Free 1's, Free item's and Member
     *                                          price's one item, Buy X Get Y's item bought, a Bundle's 2 to 20 items
     * @param  string|null  $getItemId  Buy X Get Y's item got
     * @param  int|null  $buyQty  Buy X Get Y's units bought, 1 to 99
     * @param  int|null  $getQty  Buy X Get Y's units got, 1 to 99
     * @param  int|null  $getPercent  Buy X Get Y's discount on the units got, 1 to 99; null when they are free
     * @param  int|null  $dealPrice  in sen, Member price's price for one unit, or a Bundle's for one unit of each item
     */
    public function __construct(
        public ?DiscountType $discountType,
        public ?int $amount,
        public ?int $percent,
        public ?int $maxDiscount,
        public int $minSpend,
        public CarbonImmutable $validFrom,
        public ?CarbonImmutable $validUntil,
        public ?array $outletIds = null,
        public ?array $orderTypes = null,
        public ?array $days = null,
        public ?array $times = null,
        public VoucherKind $kind = VoucherKind::Discount,
        public ?array $menuItemIds = null,
        public ?int $usesPerMember = null,
        public UsesPeriod $usesPeriod = UsesPeriod::Total,
        public bool $stackable = false,
        public ?int $pointsMultiplier = null,
        public WhoCanUse $whoCanUse = WhoCanUse::All,
        public ?array $tierCodes = null,
        public ?array $segmentIds = null,
        public bool $notOnPublicHolidays = false,
        public ?array $dealItemIds = null,
        public ?string $getItemId = null,
        public ?int $buyQty = null,
        public ?int $getQty = null,
        public ?int $getPercent = null,
        public ?int $dealPrice = null,
    ) {}

    /**
     * The same terms, for other first and last days: a copy's (ADR-041).
     */
    public function withDays(CarbonImmutable $validFrom, ?CarbonImmutable $validUntil): self
    {
        return new self(
            $this->discountType, $this->amount, $this->percent, $this->maxDiscount, $this->minSpend,
            $validFrom, $validUntil,
            $this->outletIds, $this->orderTypes, $this->days, $this->times,
            $this->kind, $this->menuItemIds, $this->usesPerMember, $this->usesPeriod, $this->stackable,
            $this->pointsMultiplier, $this->whoCanUse, $this->tierCodes, $this->segmentIds, $this->notOnPublicHolidays,
            $this->dealItemIds, $this->getItemId, $this->buyQty, $this->getQty, $this->getPercent, $this->dealPrice,
        );
    }

    public function isCash(): bool
    {
        return $this->kind === VoucherKind::Cash;
    }

    public function isBonusPoints(): bool
    {
        return $this->kind === VoucherKind::BonusPoints;
    }

    /**
     * In sen, what comes off the amount due (`off`'s total).
     */
    public function discount(int|Order $order): int
    {
        return $this->off($order)->total;
    }

    /**
     * What comes off the order, in total and per line: a discount never more than the amount due (or than the lines for
     * its menu items), rounded down to the sen, and spread over those lines by their nets; a line-level Voucher what
     * LineDeals works out on the lines, at most the amount due, and nothing without the lines' quantities and unit
     * prices; a cash voucher its value, at most what is left to pay; bonus points nothing. A smaller total, cut by the
     * cap, is spread again over the lines by what each had, by the largest remainder (OffTheOrder::spread), so the
     * lines always add up to the total.
     */
    public function off(int|Order $order): OffTheOrder
    {
        $order = is_int($order) ? new Order(amountDue: $order) : $order;
        $amountDue = (int) $order->amountDue;

        if ($this->isBonusPoints()) {
            return OffTheOrder::nothing();
        }

        if ($this->isCash()) {
            return new OffTheOrder(max(0, min((int) $this->amount, $amountDue)));
        }

        if ($this->kind->takesOffLines()) {
            $worked = $order->hasQuantities() ? LineDeals::work($this, $order) : null;

            return $worked instanceof OffTheOrder ? $worked->atMost($order->amountDue) : new OffTheOrder(0, $order->lines === null ? null : []);
        }

        // A discount on menu items is worked out on their lines alone; without the lines, on the whole bill.
        $items = $this->menuItemIds !== null && $order->lines !== null;
        $base = $items ? (int) $order->netOf($this->menuItemIds) : $amountDue;
        $discount = match ($this->discountType) {
            DiscountType::Percent => min(intdiv($base * (int) $this->percent, 100), $this->maxDiscount ?? PHP_INT_MAX),
            default => min((int) $this->amount, $base),
        };
        $total = max(0, min($discount, $amountDue));

        if (! $items) {
            return new OffTheOrder($total);
        }

        $nets = [];

        foreach ($order->lines as $line) {
            if (in_array($line->itemId, $this->menuItemIds, true)) {
                $nets[$line->lineId] = $line->net;
            }
        }

        return OffTheOrder::spread($total, $nets);
    }

    /**
     * Why the terms do not let the Voucher be used on the order at the time, or null when they do. The dates come
     * first, then the public holidays, the days and times, the outlet, the order type, the minimum spend, the menu items
     * (a line-level Voucher's units, when the lines have their quantities and unit prices) and the promotions, so the
     * customer hears of the first thing to change. Bonus points have a minimum spend and menu items as a discount does,
     * but take nothing off the bill, so a promotion does not stop them; a line-level Voucher counts as a discount. A
     * Free item's minimum subtotal leaves out the unit it makes free.
     *
     * @param  PublicHolidays  $holidays  for Not on Public Holidays: every caller passes it, so none skips the check
     * @param  bool  $withPromotions  whether the Tenant lets a discount be used on an order with a POS promotion
     */
    public function notApplicable(Order $order, CarbonInterface $at, PublicHolidays $holidays, bool $withPromotions = true): ?NotApplicable
    {
        $local = CarbonImmutable::instance($at)->setTimezone(BusinessDay::TIMEZONE);
        $today = $local->toDateString();
        $onTheBill = ! $this->isCash();
        $discount = $this->kind->offTheBill();

        return match (true) {
            $today < $this->validFrom->toDateString() => NotApplicable::NotYetValid,
            $this->validUntil !== null && $today > $this->validUntil->toDateString() => NotApplicable::Expired,
            $this->notOnPublicHolidays && $holidays->isVoucherHoliday($local) => NotApplicable::PublicHoliday,
            ! $this->inHours($local) => NotApplicable::OutsideHours,
            $order->outletId !== null && $this->outletIds !== null && ! in_array($order->outletId, $this->outletIds, true) => NotApplicable::OutletNotEligible,
            $order->orderType !== null && $this->orderTypes !== null && ! in_array($order->orderType, $this->orderTypes, true) => NotApplicable::OrderTypeNotEligible,
            $onTheBill && $order->amountDue !== null && $order->amountDue - LineDeals::freeUnitValue($this, $order) < $this->minSpend => NotApplicable::MinSpendNotMet,
            ($onLines = $this->notApplicableOnLines($order)) !== null => $onLines,
            $discount && ! $withPromotions && (int) $order->promotionDiscount > 0 => NotApplicable::NotWithPromotions,
            default => null,
        };
    }

    /**
     * Why the order's lines do not let the Voucher apply, or null when they do or are not given: a discount on menu items
     * none of whose lines is worth anything (NoEligibleItems); a line-level Voucher's LineDeals reasons, once the lines
     * have their quantities and unit prices. A hold asks again of the lines the stacked discounts leave (B1).
     */
    public function notApplicableOnLines(Order $order): ?NotApplicable
    {
        if ($this->kind->takesOffLines()) {
            return $order->hasQuantities() ? LineDeals::notApplicable($this, $order) : null;
        }

        return ! $this->isCash() && $this->menuItemIds !== null && $order->lines !== null && $order->netOf($this->menuItemIds) === 0
            ? NotApplicable::NoEligibleItems
            : null;
    }

    /**
     * What a hold takes off the order, or why its lines do not let it (B1, V14): worked on `$left`, what the discounts
     * held on the order before it leave, and for another use of a line-level Voucher, without the units its earlier uses
     * took (Order::taking), so it takes the next whole set. The `$use`-th use of a Free item needs the minimum spend
     * `$use` times over, of the order's amount due as given, the units every use makes free not counted (`$freeBefore`
     * in sen, the earlier uses'); the first use's is `notApplicable`'s.
     */
    public function offLeft(Order $order, Order $left, int $use = 1, int $freeBefore = 0): NotApplicable|OffTheOrder
    {
        $reason = $this->notApplicableOnLines($left);

        if ($reason === null && $use > 1 && ! $this->minSpendMetFor($use, $order->amountDue, $freeBefore + LineDeals::freeUnitValue($this, $left))) {
            $reason = NotApplicable::MinSpendNotMet;
        }

        return $reason ?? $this->off($left);
    }

    /**
     * Whether the amount due meets the minimum spend for `$uses` uses of the Voucher on the order (V14): a Free item's
     * once per use, the units the uses make free (`$freeWorth`, in sen) not counted. Any other kind's minimum spend is
     * met once, as `notApplicable` checks it; so is any without the amount due.
     */
    public function minSpendMetFor(int $uses, ?int $amountDue, int $freeWorth): bool
    {
        return $this->kind !== VoucherKind::FreeItem || $amountDue === null || $amountDue - $freeWorth >= $uses * $this->minSpend;
    }

    /**
     * Whether the last valid day has passed, as of the time: never, with no last day.
     */
    public function expiredAt(CarbonInterface $at): bool
    {
        return $this->validUntil !== null && CarbonImmutable::instance($at)->setTimezone(BusinessDay::TIMEZONE)->toDateString() > $this->validUntil->toDateString();
    }

    /**
     * @return array{kind: string, discount_type: string|null, amount: int|null, percent: int|null, max_discount: int|null, min_spend: int, valid_from: string, valid_until: string|null, outlet_ids: list<string>|null, order_types: list<string>|null, days: list<int>|null, times: list<array{starts_at: string, ends_at: string}>|null, not_on_public_holidays: bool, menu_item_ids: list<string>|null, uses_per_member: int|null, uses_period: string, stackable: bool, points_multiplier: int|null, who_can_use: string, tier_codes: list<string>|null, segment_ids: list<int>|null, deal_item_ids: list<string>|null, get_item_id: string|null, buy_qty: int|null, get_qty: int|null, get_percent: int|null, deal_price: int|null}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'discount_type' => $this->discountType?->value,
            'amount' => $this->amount,
            'percent' => $this->percent,
            'max_discount' => $this->maxDiscount,
            'min_spend' => $this->minSpend,
            'valid_from' => $this->validFrom->toDateString(),
            'valid_until' => $this->validUntil?->toDateString(),
            'outlet_ids' => $this->outletIds,
            'order_types' => $this->orderTypes === null ? null : array_map(fn (OrderType $type): string => $type->value, $this->orderTypes),
            'days' => $this->days,
            'times' => $this->times,
            'not_on_public_holidays' => $this->notOnPublicHolidays,
            'menu_item_ids' => $this->menuItemIds,
            'uses_per_member' => $this->usesPerMember,
            'uses_period' => $this->usesPeriod->value,
            'stackable' => $this->stackable,
            'points_multiplier' => $this->pointsMultiplier,
            'who_can_use' => $this->whoCanUse->value,
            'tier_codes' => $this->tierCodes,
            'segment_ids' => $this->segmentIds,
            'deal_item_ids' => $this->dealItemIds,
            'get_item_id' => $this->getItemId,
            'buy_qty' => $this->buyQty,
            'get_qty' => $this->getQty,
            'get_percent' => $this->getPercent,
            'deal_price' => $this->dealPrice,
        ];
    }

    /**
     * On one of its days, and in one of its times: from `starts_at` until `ends_at`, not included.
     */
    private function inHours(CarbonImmutable $local): bool
    {
        if ($this->days !== null && ! in_array($local->dayOfWeekIso, $this->days, true)) {
            return false;
        }

        $time = $local->format('H:i');

        return $this->times === null
            || array_any($this->times, fn (array $window): bool => $time >= $window['starts_at'] && $time < $window['ends_at']);
    }
}

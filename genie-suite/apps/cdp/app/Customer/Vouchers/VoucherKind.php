<?php

namespace App\Customer\Vouchers;

/**
 * What a Voucher is worth to the customer (ADR-041). The line-level kinds (v1.1's Buy 1 Free 1, Buy X Get Y, Free item,
 * Member price and Bundle) are worked out from the app's order lines, their quantities and unit prices, and answer what
 * comes off each line (LineDeals). A unit's value is its unit price, or less when promotions or stacked discounts took
 * some of its line already. Each applies once per use.
 */
enum VoucherKind: string
{
    /** An amount or a percentage off the bill, or off some menu items, before service charge and tax. */
    case Discount = 'discount';

    /** A fixed amount that pays the bill after tax, like cash: one of the order's payment methods. A value larger than what is left to pay is forfeited. */
    case Cash = 'cash';

    /**
     * Nothing off the bill: the Member earns extra points on the order, or on some menu items of it (HITL 27), at the
     * programme's base rate times its multiplier less one, whatever their tier. Only an order that earns points has it.
     */
    case BonusPoints = 'bonus_points';

    /** Two units of one item on the order, and the cheaper one is free: the same item only (v1.1's "The free one is the same item."). */
    case BuyOneFreeOne = 'buy_1_free_1';

    /**
     * `buy_qty` units of one item and `get_qty` of another (or the same), and the cheapest `get_qty` of the item got are
     * free, or `get_percent` off. Both must be on the order: the CDP adds no line.
     */
    case BuyXGetY = 'buy_x_get_y';

    /** One unit of the item free, its cheapest on the order, with a minimum subtotal that leaves that unit out. The item must be on the order. */
    case FreeItem = 'free_item';

    /** One unit of the item, its dearest on the order, for the member price: what comes off is its value less that price. */
    case MemberPrice = 'member_price';

    /** One unit of each of the items, the cheapest of each, for the bundle price: what comes off is their values less that price. */
    case Bundle = 'bundle';

    /**
     * Whether it is worked out from the order's lines, with their quantities and unit prices, and answers per line.
     */
    public function takesOffLines(): bool
    {
        return in_array($this, [self::BuyOneFreeOne, self::BuyXGetY, self::FreeItem, self::MemberPrice, self::Bundle], true);
    }

    /**
     * Whether it comes off the bill before tax: a discount, or a line-level kind. These count as discounts for the
     * Tenant's promotions setting (ADR-041 §8) and are one per order unless stackable. Not cash, a payment after tax, nor
     * bonus points, which take nothing off.
     */
    public function offTheBill(): bool
    {
        return $this !== self::Cash && $this !== self::BonusPoints;
    }
}

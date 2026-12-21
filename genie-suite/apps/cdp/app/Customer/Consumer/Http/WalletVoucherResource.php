<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\WalletEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Voucher in a Member's Wallet, once however many copies the Member holds (slice 13f), or with none, for a Direct to
 * Wallet Voucher (ADR-049): whether it applies to the order now, and what it takes off.
 *
 * @mixin WalletEntry
 */
final class WalletVoucherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** Hold the Voucher with this: the CDP picks which copy. */
            'voucher_id' => $this->voucher->id,
            /**
             * The Member's unused copies of it, held ones included: each is used on one order. May be 0 when `direct`.
             */
            'copies' => $this->copies,
            /**
             * Direct to Wallet: every Member it is for has it while the Tenant runs it, with nothing to claim. Holding
             * it on an order makes the Member's copy then, if they have no free one. It leaves the Wallet once the
             * Tenant pauses or ends it, or its total cap runs out (but for the copies the Member holds).
             */
            'direct' => $this->direct,
            'name' => $this->voucher->name,
            /** Written by the Tenant's staff for the customer. */
            'description' => $this->voucher->description,
            /**
             * `discount`: off the bill (or `menu_item_ids`) before tax. `cash`: pays the bill after tax, like cash,
             * with the order's other payments; a value larger than what is left is forfeited. `bonus_points`: nothing
             * off the bill; the order earns `points_multiplier` times the points at the programme's base rate, on the
             * whole order or on `menu_item_ids`, once completed (HITL 27). Line-level, worked out on the order's lines,
             * each with its `qty` and `unit_price`, once per use: `buy_1_free_1` (2 units of `deal_item_ids`' item,
             * the cheaper free), `buy_x_get_y` (`buy_qty` of `deal_item_ids`' item and `get_qty` of `get_item_id`, the
             * cheapest of those free or `get_percent` off), `free_item` (one unit of the item free, which must be on
             * the order; `min_spend` leaves it out), `member_price` (the item's dearest unit for `deal_price`),
             * `bundle` (one unit of each of `deal_item_ids` for `deal_price`). New kinds may be added: show one you
             * don't know by its `name` and `description`.
             */
            'kind' => $this->terms->kind,
            /** For a discount: `amount` off, or `percent` off with at most `max_discount` off. Null for cash. */
            'discount_type' => $this->terms->discountType,
            /** In sen: a discount's amount off, or a cash voucher's value. */
            'amount' => $this->terms->amount,
            /** 1 to 100, for `percent`. */
            'percent' => $this->terms->percent,
            /** In sen; null for no cap. */
            'max_discount' => $this->terms->maxDiscount,
            /** In sen, on the amount due; 0 for none. A `free_item`'s leaves out the unit it makes free. */
            'min_spend' => $this->terms->minSpend,
            /**
             * A discount's menu items: it comes off their lines only. Bonus points' menu items: the order earns them
             * on those lines' share of the bill. Null for the whole bill.
             */
            'menu_item_ids' => $this->terms->menuItemIds,
            /**
             * For `bonus_points`, the multiplier in percent: 200 is ×2 points, one more point at the base rate for each
             * point the order earns at it, whatever the Member's tier. Null for the other kinds.
             */
            'points_multiplier' => $this->terms->pointsMultiplier,
            /**
             * A line-level Voucher's menu items: the one item of `buy_1_free_1`, `free_item` and `member_price`, the
             * item bought of `buy_x_get_y`, a `bundle`'s 2 to 20 items. Null for the other kinds.
             */
            'deal_item_ids' => $this->terms->dealItemIds,
            /** `buy_x_get_y`'s item got; null for the other kinds. */
            'get_item_id' => $this->terms->getItemId,
            /** `buy_x_get_y`'s units bought, 1 to 99; null for the other kinds. */
            'buy_qty' => $this->terms->buyQty,
            /** `buy_x_get_y`'s units got, 1 to 99; null for the other kinds. */
            'get_qty' => $this->terms->getQty,
            /** `buy_x_get_y`'s percent off each unit got, 1 to 99; null when they are free, and for the other kinds. */
            'get_percent' => $this->terms->getPercent,
            /** In sen: `member_price`'s price for one unit, a `bundle`'s for one unit of each item. Null for the other kinds. */
            'deal_price' => $this->terms->dealPrice,
            /**
             * The first day it can be used, in Malaysian time.
             *
             * @format date
             */
            'valid_from' => $this->terms->validFrom->toDateString(),
            /**
             * The last day it can be used, in Malaysian time. Null for a `direct` Voucher that runs until the Tenant
             * pauses or ends it.
             *
             * @format date
             */
            'valid_until' => $this->terms->validUntil?->toDateString(),
            /** Genie POS outlet IDs; null for any outlet. */
            'outlet_ids' => $this->terms->outletIds,
            /** Null for any order type. */
            'order_types' => $this->terms->orderTypes,
            /** ISO days of the week, 1 for Monday; null for every day. */
            'days' => $this->terms->days,
            /**
             * Up to three times in the day, on each of `days`, by start: from `starts_at` until `ends_at`, not
             * included, each `HH:MM` in Malaysian time, `ends_at` `24:00` for midnight. Null for all day.
             */
            'times' => $this->terms->times,
            /**
             * Not on the public holidays most of Malaysia's states keep, national ones and Deepavali among them: on
             * one it does not apply (`public_holiday`).
             */
            'not_on_public_holidays' => $this->terms->notOnPublicHolidays,
            /**
             * The most times the Member can use it in `uses_period`, counted from their completed orders; null for no
             * limit but the copies they hold.
             */
            'uses_per_member' => $this->terms->usesPerMember,
            /** `total`, or a Malaysian `day`, `week` (Monday to Sunday) or calendar `month`. */
            'uses_period' => $this->terms->usesPeriod,
            /**
             * Whether it can be used with other Vouchers on the same order: a discount that is stays held when another
             * stackable one is held on the order. Holding one that is not lets the order's other discount go. A
             * stackable line-level Voucher can also be used more than once on the order, each use on its own copy
             * (hold it with `another_use`).
             */
            'stackable' => $this->terms->stackable,
            /** Whether it can be held on the order now, as far as the query describes the order. */
            'applicable' => $this->notApplicable === null,
            /** Why not, when it cannot: show it to the customer. */
            'not_applicable_reason' => $this->notApplicable,
            /**
             * In sen, what it would take off the `amount_due` (a discount) or pay of it (cash), 0 for bonus points;
             * only when that is given and the Voucher applies. A line-level one's only when `lines` are given with
             * their `qty` and `unit_price` too.
             */
            'discount' => $this->discount,
            /**
             * The orders it is held on now, a copy each, oldest hold first. Holding it on another order takes a free
             * copy, or when there is none, lets one of these go.
             */
            'holds' => $this->holds->map(fn (Reservation $hold): array => [
                'reservation_id' => $hold->id,
                'order_id' => $hold->pos_order_id,
                'discount' => $hold->discount,
                'kind' => $this->terms->kind,
                'held_until' => $hold->expires_at->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}

<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Rewards\ShopReward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Reward in a Member's shop: its price in points and the terms of the Voucher it buys, as the Wallet gives them.
 *
 * @mixin ShopReward
 */
final class ShopRewardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $terms = $this->reward->voucher->terms();

        return [
            /** Exchange points for it with this. */
            'reward_id' => $this->reward->id,
            /** The Voucher a copy of which goes in the Wallet. */
            'voucher_id' => $this->reward->voucher_id,
            'name' => $this->reward->name,
            /** Written by the Tenant's staff for the customer. */
            'description' => $this->reward->description,
            /** Its price, spent at once. */
            'points' => $this->reward->points,
            /** Whether the Member can spend that many points now. */
            'affordable' => $this->affordable,
            /** How many unused copies of its Voucher the Member holds, however they got them. They may exchange for more. */
            'unused_copies' => $this->unusedCopies,
            /** Its Voucher has no copies left: show it, but it cannot be exchanged. */
            'sold_out' => $this->soldOut,
            /**
             * Its Voucher is for some tiers' or Segments' Members, and the Member is not among them now: show it, but
             * it cannot be exchanged.
             */
            'member_not_eligible' => $this->memberNotEligible,
            /** How many times one Member can exchange it; null for no limit. */
            'redemptions_per_member' => $this->reward->redemptions_per_member,
            /** How many more times this Member can exchange it; null for no limit. At 0, show it, but it cannot be exchanged. */
            'redemptions_left' => $this->redemptionsLeft,
            /**
             * The last day it can be exchanged, in Malaysian time; null for as long as its Voucher can be given. A copy
             * bought on it is used by the Voucher's own days.
             *
             * @format date
             */
            'redeem_until' => $this->reward->redeem_until?->toDateString(),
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
            'kind' => $terms->kind,
            /** For a discount: `amount` off, or `percent` off with at most `max_discount` off. Null for cash. */
            'discount_type' => $terms->discountType,
            /** In sen: a discount's amount off, or a cash voucher's value. */
            'amount' => $terms->amount,
            /** 1 to 100, for `percent`. */
            'percent' => $terms->percent,
            /** In sen; null for no cap. */
            'max_discount' => $terms->maxDiscount,
            /** In sen, on the amount due; 0 for none. A `free_item`'s leaves out the unit it makes free. */
            'min_spend' => $terms->minSpend,
            /**
             * A discount's menu items: it comes off their lines only. Bonus points' menu items: the order earns them
             * on those lines' share of the bill. Null for the whole bill.
             */
            'menu_item_ids' => $terms->menuItemIds,
            /**
             * For `bonus_points`, the multiplier in percent: 200 is ×2 points, one more point at the base rate for each
             * point the order earns at it, whatever the Member's tier. Null for the other kinds.
             */
            'points_multiplier' => $terms->pointsMultiplier,
            /**
             * A line-level Voucher's menu items: the one item of `buy_1_free_1`, `free_item` and `member_price`, the
             * item bought of `buy_x_get_y`, a `bundle`'s 2 to 20 items. Null for the other kinds.
             */
            'deal_item_ids' => $terms->dealItemIds,
            /** `buy_x_get_y`'s item got; null for the other kinds. */
            'get_item_id' => $terms->getItemId,
            /** `buy_x_get_y`'s units bought, 1 to 99; null for the other kinds. */
            'buy_qty' => $terms->buyQty,
            /** `buy_x_get_y`'s units got, 1 to 99; null for the other kinds. */
            'get_qty' => $terms->getQty,
            /** `buy_x_get_y`'s percent off each unit got, 1 to 99; null when they are free, and for the other kinds. */
            'get_percent' => $terms->getPercent,
            /** In sen: `member_price`'s price for one unit, a `bundle`'s for one unit of each item. Null for the other kinds. */
            'deal_price' => $terms->dealPrice,
            /**
             * The first day the Voucher can be used, in Malaysian time.
             *
             * @format date
             */
            'valid_from' => $terms->validFrom->toDateString(),
            /**
             * The last day the Voucher can be used, in Malaysian time: a copy not used by then is gone, and its points
             * are not given back.
             *
             * @format date
             */
            // A Reward never offers a Direct to Wallet Voucher, the only kind with no last day (ADR-049).
            'valid_until' => (string) $terms->validUntil?->toDateString(),
            /** Genie POS outlet IDs; null for any outlet. */
            'outlet_ids' => $terms->outletIds,
            /** Null for any order type. */
            'order_types' => $terms->orderTypes,
            /** ISO days of the week, 1 for Monday; null for every day. */
            'days' => $terms->days,
            /**
             * Up to three times in the day, on each of `days`, by start: from `starts_at` until `ends_at`, not
             * included, each `HH:MM` in Malaysian time, `ends_at` `24:00` for midnight. Null for all day.
             */
            'times' => $terms->times,
            /**
             * Not on the public holidays most of Malaysia's states keep, national ones and Deepavali among them: on
             * one it does not apply (`public_holiday`).
             */
            'not_on_public_holidays' => $terms->notOnPublicHolidays,
        ];
    }
}

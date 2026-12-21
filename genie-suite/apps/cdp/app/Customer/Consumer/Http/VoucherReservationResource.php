<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Reservations\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Voucher held on a mobile app order: list its `reservation_id` on the order's `OrderCompleted` to use it.
 *
 * @mixin Reservation
 */
final class VoucherReservationResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reservation_id' => $this->id,
            'member_id' => $this->member_id,
            'voucher_id' => $this->memberVoucher->voucher_id,
            /** The copy the CDP picked (slice 13f): the order uses it. */
            'member_voucher_id' => $this->member_voucher_id,
            'order_id' => $this->pos_order_id,
            /**
             * `discount`: take `discount` off the bill before tax. `cash`: record `discount` as a payment after tax.
             * `bonus_points`: nothing off the bill (`discount` is 0); the order earns the extra points once completed.
             * `buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price`, `bundle` (line-level): take each of `lines`'
             * `discount` off its line before tax.
             */
            'kind' => $this->memberVoucher->voucher->kind,
            /** In sen: a discount's amount off the bill before tax, or what the cash voucher pays; 0 for bonus points. */
            'discount' => $this->discount,
            /**
             * What comes off each of the order's lines, in sen, by the `line_id` sent, in line order: only the lines
             * something comes off, adding up to `discount`. For a discount on menu items and a line-level Voucher; null
             * for one off the bill as a whole, cash and bonus points. A discount stacked after it comes off what it
             * leaves of each line.
             */
            'lines' => $this->discountLines(),
            'currency' => $this->currency,
            /**
             * `held` until the order is completed (`confirmed`: the Voucher is used), or until it is `released` or
             * `expired`.
             */
            'status' => $this->status,
            'held_until' => $this->expires_at->toIso8601ZuluString(),
        ];
    }
}

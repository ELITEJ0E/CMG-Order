<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Reservations\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Points held on a mini program order: list its `reservation_id` on the order's `OrderCompleted` to spend them.
 *
 * @mixin Reservation
 */
final class PointsReservationResource extends JsonResource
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
            'order_id' => $this->pos_order_id,
            'points' => (int) $this->points,
            /** In sen: what to take off the order's bill before tax. */
            'discount' => $this->discount,
            'currency' => $this->currency,
            /**
             * `held` until the order is completed (`confirmed`: the points are spent), or until it is `released`
             * or `expired`.
             */
            'status' => $this->status,
            'held_until' => $this->expires_at->toIso8601ZuluString(),
        ];
    }
}

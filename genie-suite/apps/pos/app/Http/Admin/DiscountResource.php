<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Discount
 */
final class DiscountResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            /** @example SENIOR-10 */
            'code' => $this->code,
            /** @example Senior Citizen 10% */
            'name' => $this->name,
            /**
             * What the cashier checks.
             *
             * @example For guests aged 60+, check ID at counter
             */
            'description' => $this->description,
            /** Off the whole bill, or off one item of `category_id`. */
            'level' => $this->level,
            /**
             * A percentage in basis points (1000 = 10 %), or null for a flat `amount`.
             *
             * @example 1000
             */
            'percent_bp' => $this->percent_bp,
            /** A flat amount in sen, or null for a percentage. */
            'amount' => $this->amount,
            /**
             * The most a percentage takes, in sen; null for no cap.
             *
             * @example 2000
             */
            'cap' => $this->cap,
            /**
             * An item discount's category; null on a bill discount.
             *
             * @format uuid
             */
            'category_id' => $this->category_id,
            /** What a cashier needs a manager's PIN for to apply it; null for anyone. */
            'requires_permission' => $this->requires_permission,
            /**
             * ISO days of the week it is offered on, in the outlet's time (1 = Monday); null for every day.
             *
             * @example [2]
             */
            'days' => $this->days,
            'sort' => $this->sort,
            /** False once deactivated: it is offered no more. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

<?php

namespace App\Http\Terminal\Catalog;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A discount as B2's App\Domain\Order\Discount takes it, with when it is offered and who may apply it.
 *
 * @mixin Discount
 */
final class CatalogDiscountResource extends JsonResource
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
             * A percentage in basis points; null for a flat `amount`.
             *
             * @example 1000
             */
            'percent_bp' => $this->percent_bp,
            /** A flat amount in sen; null for a percentage. */
            'amount' => $this->amount,
            /**
             * The most a percentage takes, in sen; null for no cap.
             *
             * @example 2000
             */
            'cap' => $this->cap,
            /**
             * An item discount's category.
             *
             * @format uuid
             */
            'category_id' => $this->category_id,
            /** Applying it needs this permission, or a manager's PIN; null for anyone. */
            'requires_permission' => $this->requires_permission,
            /** ISO days of the week it is offered on, in the outlet's time (1 = Monday); null for every day. */
            'days' => $this->days,
        ];
    }
}

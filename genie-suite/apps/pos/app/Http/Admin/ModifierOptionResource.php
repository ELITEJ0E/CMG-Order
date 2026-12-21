<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\ModifierOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ModifierOption
 */
final class ModifierOptionResource extends JsonResource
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
            /** @format uuid */
            'modifier_group_id' => $this->modifier_group_id,
            /** @example MOD-003-02 */
            'code' => $this->code,
            /** @example Upgrade to Large Fries */
            'name' => $this->name,
            /**
             * Sen, on top of the item's.
             *
             * @example 350
             */
            'price' => $this->price,
            /** Chosen when the popup opens, unless the item names its own defaults. */
            'is_default' => $this->is_default,
            /** Can be chosen more than once (2× Truffle Mayo). */
            'takes_quantity' => $this->takes_quantity,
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

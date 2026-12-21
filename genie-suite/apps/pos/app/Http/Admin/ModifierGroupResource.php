<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ModifierGroup
 */
final class ModifierGroupResource extends JsonResource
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
            /** @example MOD-003 */
            'code' => $this->code,
            /**
             * The popup's group heading.
             *
             * @example Side
             */
            'name' => $this->name,
            /** @example Side Upgrade */
            'full_name' => $this->full_name,
            /** The fewest choices, counting quantities. */
            'min' => $this->min,
            /** The most choices, counting quantities. */
            'max' => $this->max,
            /** The popup's column, 1 to 4, left to right. */
            'slot' => $this->slot,
            /** Offered on takeaway only (Packaging): hidden on dine-in. */
            'takeaway_only' => $this->takeaway_only,
            /** Its options, deactivated ones too, in order. */
            'options' => ModifierOptionResource::collection($this->options),
            /** False once deactivated: no item offers it. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

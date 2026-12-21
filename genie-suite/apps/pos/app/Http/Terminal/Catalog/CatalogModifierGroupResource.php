<?php

namespace App\Http\Terminal\Catalog;

use App\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A modifier group as B2's App\Domain\Menu\ModifierGroup takes it: min and max count quantities.
 *
 * @mixin ModifierGroup
 */
final class CatalogModifierGroupResource extends JsonResource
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
            /** Offered on takeaway only: hidden on dine-in. */
            'takeaway_only' => $this->takeaway_only,
            /** Its active options, in order. */
            'options' => CatalogModifierOptionResource::collection($this->options),
        ];
    }
}

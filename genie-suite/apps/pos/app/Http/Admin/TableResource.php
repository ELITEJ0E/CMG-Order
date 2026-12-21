<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Table
 */
final class TableResource extends JsonResource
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
            'outlet_id' => $this->outlet_id,
            /** @format uuid */
            'area_id' => $this->area_id,
            /** @example T3 */
            'name' => $this->name,
            /** @example 4 */
            'seats' => $this->seats,
            /** Its size on the board: square 104, circle 136, long 176 × 104. */
            'shape' => $this->shape,
            /**
             * Its top left corner on the 1600 × 1100 board, in px, on the 24 px grid.
             *
             * @example 336
             */
            'x' => $this->x,
            /** @example 48 */
            'y' => $this->y,
            /** 0, or 90 for a long table stood up. */
            'rotation' => $this->rotation,
            'sort' => $this->sort,
            /** False once deactivated: it is off the devices. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

<?php

namespace App\Http\Terminal\Catalog;

use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Table
 */
final class CatalogTableResource extends JsonResource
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
            /** @example T3 */
            'name' => $this->name,
            /** @example 4 */
            'seats' => $this->seats,
            /** Its size on the board: square 104, circle 136, long 176 × 104 px. */
            'shape' => $this->shape,
            /**
             * Its top left corner from the board's left, in px.
             *
             * @example 336
             */
            'x' => $this->x,
            /** @example 48 */
            'y' => $this->y,
            /** 0, or 90 for a long table stood up (104 × 176). */
            'rotation' => $this->rotation,
        ];
    }
}

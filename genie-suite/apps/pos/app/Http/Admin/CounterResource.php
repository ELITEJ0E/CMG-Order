<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Counter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Counter
 */
final class CounterResource extends JsonResource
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
            /** @example Counter 1 */
            'name' => $this->name,
            /**
             * Unique in the outlet; order numbers are made per counter from it.
             *
             * @example 1
             */
            'number' => $this->number,
            /** False once deactivated: its devices were revoked, and none can pair to it. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

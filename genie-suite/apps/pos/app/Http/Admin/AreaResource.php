<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Area
 */
final class AreaResource extends JsonResource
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
            /** @example Main Hall */
            'name' => $this->name,
            'sort' => $this->sort,
            /** False once deactivated: its tables are off the devices. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

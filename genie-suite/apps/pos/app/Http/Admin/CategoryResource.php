<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
final class CategoryResource extends JsonResource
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
            /** @example BURGERS */
            'code' => $this->code,
            /** @example Burgers */
            'name' => $this->name,
            /**
             * The heading it sits under on the menu rail.
             *
             * @example Core menu
             */
            'group' => $this->group,
            /** Lower first. */
            'sort' => $this->sort,
            /** False once deactivated: its items are off every device. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

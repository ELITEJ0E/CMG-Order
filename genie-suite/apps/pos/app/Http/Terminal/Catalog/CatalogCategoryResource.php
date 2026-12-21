<?php

namespace App\Http\Terminal\Catalog;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
final class CatalogCategoryResource extends JsonResource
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
        ];
    }
}

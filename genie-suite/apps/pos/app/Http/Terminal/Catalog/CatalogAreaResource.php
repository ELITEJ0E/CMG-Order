<?php

namespace App\Http\Terminal\Catalog;

use App\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One board of the floor plan, 1600 × 1100 px, with its tables.
 *
 * @mixin Area
 */
final class CatalogAreaResource extends JsonResource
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
            /** @example Main Hall */
            'name' => $this->name,
            /** Its active tables, in order. */
            'tables' => CatalogTableResource::collection($this->tables),
        ];
    }
}

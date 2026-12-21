<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryValueTrendResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, list<float>|list<string>|array<string, float>>
     */
    public function toArray(Request $request): array
    {
        return [
            'labels' => $this->resource['labels'],
            'value' => $this->resource['value'],
        ];
    }
}

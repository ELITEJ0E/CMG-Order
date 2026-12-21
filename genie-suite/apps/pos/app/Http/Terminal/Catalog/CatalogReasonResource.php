<?php

namespace App\Http\Terminal\Catalog;

use App\Models\Reason;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reason
 */
final class CatalogReasonResource extends JsonResource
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
            /** The action it is a reason for. */
            'kind' => $this->kind,
            /**
             * What the device records with the action.
             *
             * @example Customer changed mind
             */
            'text' => $this->text,
        ];
    }
}

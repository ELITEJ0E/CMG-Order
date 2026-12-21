<?php

namespace App\Http\Admin;

use App\Models\TenderOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the Tenant's tender options as an outlet has it.
 *
 * @property array{option: TenderOption, offered: bool} $resource
 */
final class OutletTenderOptionResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $option = $this->resource['option'];

        return [
            'option' => [
                /** @format uuid */
                'id' => $option->id,
                /** @example visa */
                'code' => $option->code,
                /** @var 'card'|'ewallet' */
                'tender' => $option->tender->value,
                /** @example Visa */
                'name' => $option->name,
            ],
            /**
             * Whether the outlet's till offers it.
             *
             * @var bool
             */
            'offered' => (bool) $this->resource['offered'],
        ];
    }
}

<?php

namespace App\Http\Terminal\Catalog;

use App\Models\TenderOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TenderOption
 */
final class CatalogTenderOptionResource extends JsonResource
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
            /**
             * What a payment stores as its `provider`: lowercase snake case, fixed once made.
             *
             * @example tng_ewallet
             */
            'code' => $this->code,
            /**
             * The tender whose record form offers it: `card` (a card type) or `ewallet` (an e-wallet).
             *
             * @var 'card'|'ewallet'
             */
            'tender' => $this->tender->value,
            /**
             * The tile's label, and what a payment keeps as its `provider_name`: a brand name, not translated.
             *
             * @example Touch 'n Go eWallet
             */
            'name' => $this->name,
        ];
    }
}

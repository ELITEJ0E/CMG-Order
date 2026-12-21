<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\TenderOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TenderOption
 */
final class TenderOptionResource extends JsonResource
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
             * What a payment stores as its `provider`; fixed once made.
             *
             * @example tng_ewallet
             */
            'code' => $this->code,
            /**
             * `card` (a card type) or `ewallet` (an e-wallet); fixed once made.
             *
             * @var 'card'|'ewallet'
             */
            'tender' => $this->tender->value,
            /** @example Touch 'n Go eWallet */
            'name' => $this->name,
            /** Lower first, in its tender. */
            'sort' => $this->sort,
            /** False once deactivated: the till offers it no more. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

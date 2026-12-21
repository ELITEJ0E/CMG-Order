<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Supplier
 */
final class SupplierResource extends JsonResource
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
             * Its registered name, as on its tax invoices.
             *
             * @example Hungry House Sdn. Bhd.
             */
            'name' => $this->name,
            /** @example C21638015020 */
            'tin' => $this->tin,
            'id_type' => $this->id_type->value,
            /** @example 201901234567 */
            'id_value' => $this->id_value,
            'sst_no' => $this->sst_no,
            'tourism_tax_no' => $this->tourism_tax_no,
            /** @example 56101 */
            'msic_code' => $this->msic_code,
            /** @example Restaurants */
            'business_activity' => $this->business_activity,
            /** @var array{line1: string, line2: string|null, line3: string|null, postcode: string, city: string, state_code: string, country_code: string} */
            'address' => $this->address,
            /** @example +60312345678 */
            'phone' => $this->phone,
            'email' => $this->email,
            /** Whether its outlets offer full tax invoices. */
            'einvoicing' => $this->einvoicing,
            /**
             * The first business date (Malaysian) its outlets' sales are e-invoiced, or null if never on.
             *
             * @format date
             */
            'einvoicing_from' => $this->einvoicing_from,
            /** Its own MyInvois client ID, or null: Genie submits as its intermediary. The secret is never answered. */
            'client_id' => $this->client_id,
            /** Whether its own client secret is set. */
            'has_client_secret' => $this->client_secret !== null && $this->client_secret !== '',
            /**
             * The outlets that sell as it.
             *
             * @var list<string>
             */
            'outlet_ids' => $this->outlets()->orderBy('code')->pluck('id')->all(),
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

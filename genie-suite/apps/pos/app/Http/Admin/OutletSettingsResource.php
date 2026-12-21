<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\OutletSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OutletSettings
 */
final class OutletSettingsResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'outlet_id' => $this->outlet_id,
            /**
             * Service charge in basis points (1000 = 10 %), on dine-in lines.
             *
             * @example 1000
             */
            'service_charge_bp' => $this->service_charge_bp,
            /** Whether takeaway lines pay the service charge too. */
            'service_charge_on_takeaway' => $this->service_charge_on_takeaway,
            /**
             * SST in basis points (600 = 6 %), on the net and the service charge.
             *
             * @example 600
             */
            'tax_bp' => $this->tax_bp,
            /** Whether takeaway lines pay SST. */
            'tax_on_takeaway' => $this->tax_on_takeaway,
            /** Whether cash is rounded to 5 sen. Card and QR always pay the exact total. */
            'cash_rounding' => $this->cash_rounding,
            /** As receipts and invoices print it. */
            'company_name' => $this->company_name,
            'sst_registration_no' => $this->sst_registration_no,
            'receipt_header' => $this->receipt_header,
            'receipt_footer' => $this->receipt_footer,
            /** The customer screen's look. */
            'customer_display_theme' => $this->customer_display_theme,
            /**
             * Before an order's number: "T" of T-0421.
             *
             * @example T
             */
            'order_number_prefix' => $this->order_number_prefix,
            /**
             * Null while the outlet has every default.
             *
             * @format date-time
             */
            'updated_at' => Timestamp::nullable($this->updated_at),
        ];
    }
}

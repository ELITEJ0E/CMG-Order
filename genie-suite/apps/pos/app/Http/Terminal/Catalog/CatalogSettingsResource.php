<?php

namespace App\Http\Terminal\Catalog;

use App\Models\OutletSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The outlet's settings as its devices apply them. The charges are B2's Charges.
 *
 * @mixin OutletSettings
 */
final class CatalogSettingsResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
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
            /** Whether cash is rounded to 5 sen. */
            'cash_rounding' => $this->cash_rounding,
            'company_name' => $this->company_name,
            'sst_registration_no' => $this->sst_registration_no,
            'receipt_header' => $this->receipt_header,
            'receipt_footer' => $this->receipt_footer,
            'customer_display_theme' => $this->customer_display_theme,
            /** @example T */
            'order_number_prefix' => $this->order_number_prefix,
        ];
    }
}

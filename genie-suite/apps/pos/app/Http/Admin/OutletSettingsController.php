<?php

namespace App\Http\Admin;

use App\Domain\Outlet\CustomerDisplayTheme;
use App\Models\Outlet;
use App\Models\OutletSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OutletSettingsController
{
    /**
     * An outlet's settings.
     *
     * Its charges, cash rounding, receipts, customer screen and order numbers; the defaults until first changed.
     */
    public function show(Outlet $outlet): OutletSettingsResource
    {
        return new OutletSettingsResource(OutletSettings::of($outlet));
    }

    /**
     * Change an outlet's settings.
     *
     * Only the fields sent change. A bill already open keeps the charges it was started with.
     */
    public function update(Request $request, Outlet $outlet): JsonResponse
    {
        $data = $request->validate([
            /**
             * Service charge in basis points (1000 = 10 %).
             *
             * @example 1000
             */
            'service_charge_bp' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'service_charge_on_takeaway' => ['sometimes', 'boolean'],
            /**
             * SST in basis points (600 = 6 %).
             *
             * @example 600
             */
            'tax_bp' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'tax_on_takeaway' => ['sometimes', 'boolean'],
            /** Cash rounded to 5 sen. */
            'cash_rounding' => ['sometimes', 'boolean'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sst_registration_no' => ['sometimes', 'nullable', 'string', 'max:30'],
            /** Printed above the items, a line each. */
            'receipt_header' => ['sometimes', 'nullable', 'string', 'max:500'],
            /** Printed under the totals, a line each. */
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'customer_display_theme' => ['sometimes', Rule::enum(CustomerDisplayTheme::class)],
            /**
             * Capital letters, 1 to 4.
             *
             * @example T
             */
            'order_number_prefix' => ['sometimes', 'string', 'regex:/^[A-Z]{1,4}$/D'],
        ]);

        $settings = OutletSettings::of($outlet);
        $settings->fill($data)->save();

        // 200 even on the first change, which makes the row: the settings were there, as defaults.
        return (new OutletSettingsResource($settings))->response()->setStatusCode(200);
    }
}

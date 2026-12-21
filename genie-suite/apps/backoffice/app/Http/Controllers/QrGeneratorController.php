<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use Genie\Shared\Enums\ServiceType;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Settings → QR Generator.
 *
 * Builds printable QR codes that open the mini program for one store:
 *   - Table QR   → dine-in menu for that table   ({mini}/{slug}/{v}/q?s=STORE&m=t&t=TABLE)
 *   - General QR → pick up / takeaway / delivery ({mini}/{slug}/{v}/q?s=STORE&m=g)
 * Optional &st=SERVICE_TYPE fixes the service type (e.g. only Takeaway); without
 * it the customer picks from the types that match the QR kind.
 * The mini program's `q` route validates the parameters, remembers the context in
 * the customer's session and redirects to the menu.
 *
 * QR images and the PDF are generated in the browser (vendored qrcode-generator +
 * jsPDF under public/vendor); the uploaded centre logo never leaves the browser.
 */
class QrGeneratorController extends Controller
{
    public function show(Request $request): View
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        $dineIn = [ServiceType::DineIn->value, ServiceType::EatIn->value];

        $stores = $business->stores()
            ->with(['serviceTypes' => fn ($q) => $q->where('enabled', true)])
            ->orderBy('name')
            ->get()
            ->map(function ($store) use ($dineIn) {
                $types = $store->serviceTypes->pluck('service_type')->all();

                return [
                    'store_id' => (string) $store->store_id,
                    'name' => (string) $store->name,
                    'active' => (bool) $store->status,
                    'types' => array_map(
                        fn ($t) => ServiceType::tryFrom($t)?->label() ?? ucfirst(str_replace('_', ' ', (string) $t)),
                        $types,
                    ),
                    // [{value, label, dine_in}] for the QR's service type choice.
                    'service_types' => array_map(fn ($t) => [
                        'value' => (string) $t,
                        'label' => ServiceType::tryFrom($t)?->label() ?? ucfirst(str_replace('_', ' ', (string) $t)),
                        'dine_in' => in_array($t, $dineIn, true),
                    ], $types),
                    'has_dine_in' => (bool) array_intersect($types, $dineIn),
                    'has_general' => (bool) array_diff($types, $dineIn),
                ];
            })
            ->values()
            ->all();

        $base = rtrim((string) config('services.genie_mini.url'), '/');
        $version = (string) config('services.genie_mini.version', 'v1');

        return view('settings.qr-generator', [
            'business' => $business,
            'stores' => $stores,
            // QR target: {base}/{slug}/{version}/q  (query added in the browser)
            'qrBase' => "{$base}/{$business->slug}/{$version}/q",
        ]);
    }
}

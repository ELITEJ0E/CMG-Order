<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use Genie\Shared\Enums\ServiceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Edit the CURRENT business's profile (name, contact, email, address, ...) and
 * the service types the business supports. The current business comes from the
 * header switcher (ShareCurrentBusiness middleware), so there is no slug in the
 * URL. The slug itself is read-only because changing it would break existing
 * mini program URLs.
 *
 * Business-level service types define the allowed set a store can choose from.
 */
class BusinessSettingsController extends Controller
{
    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');

        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    public function edit(Request $request): View
    {
        $business = $this->current($request);

        $selectedServiceTypes = $business->serviceTypes()->pluck('service_type')->all();

        return view('settings.edit', [
            'business' => $business,
            'selectedServiceTypes' => $selectedServiceTypes,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = $this->current($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:active,suspended'],
            'currency' => ['required', 'string', 'size:3'],
            'service_types' => ['sometimes', 'array'],
            'service_types.*' => [Rule::in(ServiceType::values())],
        ]);

        $validated['currency'] = strtoupper($validated['currency']);

        $business->update(collect($validated)->except('service_types')->all());

        // Stores inherit the business currency — keep their column in sync.
        $business->stores()->update(['currency' => $business->currency]);

        $this->syncServiceTypes($business, (array) ($validated['service_types'] ?? []));

        return redirect()
            ->route('portal.settings')
            ->with('status', 'Business settings saved.');
    }

    /**
     * Replace the business's service-type set. Removing a type that stores still
     * use is allowed here; store forms simply won't offer it going forward, and
     * existing store rows for the removed type are left intact (owner can clean
     * them up per store).
     *
     * @param  array<int, string>  $types
     */
    private function syncServiceTypes(Business $business, array $types): void
    {
        $types = array_values(array_unique(array_intersect($types, ServiceType::values())));

        $existing = $business->serviceTypes()->pluck('service_type')->all();

        $toAdd = array_diff($types, $existing);
        $toRemove = array_diff($existing, $types);

        foreach ($toAdd as $type) {
            // Restore a soft-deleted row if one exists (the unique index counts
            // trashed rows); otherwise create. Avoids duplicate-key collisions.
            $trashed = $business->serviceTypes()->onlyTrashed()->where('service_type', $type)->first();
            if ($trashed) {
                $trashed->restore();
            } else {
                $business->serviceTypes()->create(['service_type' => $type]);
            }
        }

        if ($toRemove !== []) {
            $business->serviceTypes()->whereIn('service_type', $toRemove)->delete(); // soft delete
        }
    }
}

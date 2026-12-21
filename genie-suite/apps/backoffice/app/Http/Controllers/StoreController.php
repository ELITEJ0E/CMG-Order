<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Store;
use Genie\Shared\Enums\DayOfWeek;
use Genie\Shared\Enums\PaymentChannel;
use Genie\Shared\Enums\ServiceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Manage a business's stores. Everything is scoped to the CURRENT business
 * (from the header switcher, via ShareCurrentBusiness middleware), so an owner
 * only ever sees/edits stores of a business they own.
 */
class StoreController extends Controller
{
    private function business(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    public function index(Request $request): View
    {
        $stores = $this->business($request)->stores()->latest()->get();

        return view('stores.index', ['stores' => $stores]);
    }

    public function create(Request $request): View
    {
        $business = $this->business($request);

        return view('stores.form', [
            'store' => new Store(['status' => true, 'receive_order' => true]),
            'enabledServiceTypes' => [],
            'hours' => [],
            'businessServiceTypes' => $this->businessServiceTypes($business),
        ] + $this->paymentChannelOptions($business, null));
    }

    public function edit(Request $request, int $store): View
    {
        $business = $this->business($request);
        $model = $business->stores()
            ->with(['serviceTypes', 'serviceHours'])
            ->findOrFail($store);

        $enabledServiceTypes = $model->serviceTypes
            ->where('enabled', true)
            ->pluck('service_type')
            ->all();

        // Index hours as hours[service_type][day] = ['start'=>,'end'=>,'closed'=>]
        $hours = [];
        foreach ($model->serviceHours as $h) {
            $hours[$h->service_type][$h->day_of_week] = [
                'start' => $h->start_time ? substr((string) $h->start_time, 0, 5) : '',
                'end' => $h->end_time ? substr((string) $h->end_time, 0, 5) : '',
                'closed' => (bool) $h->closed,
            ];
        }

        return view('stores.form', [
            'store' => $model,
            'enabledServiceTypes' => $enabledServiceTypes,
            'hours' => $hours,
            'businessServiceTypes' => $this->businessServiceTypes($business),
        ] + $this->paymentChannelOptions($business, $model));
    }

    /**
     * Payment channels for the store form: only those switched on for the business
     * (a store can narrow that list, not add to it). New stores start with all on.
     * Same rule as Settings → Payment Channels → store.
     *
     * @return array{paymentChannels: array<int, array{channel: PaymentChannel, enabled: bool}>, businessOffChannels: array<int, PaymentChannel>}
     */
    private function paymentChannelOptions(Business $business, ?Store $store): array
    {
        $allowed = PaymentChannel::enabled($this->businessChannelSettings($business));
        $storeSaved = $store ? $store->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all() : [];

        return [
            'paymentChannels' => array_map(fn (PaymentChannel $c) => [
                'channel' => $c,
                'enabled' => (bool) old("payment_channels.{$c->value}", $storeSaved[$c->value] ?? true),
            ], $allowed),
            'businessOffChannels' => array_values(array_filter(PaymentChannel::cases(), fn ($c) => ! in_array($c, $allowed, true))),
        ];
    }

    /** @return array<string, bool> */
    private function businessChannelSettings(Business $business): array
    {
        return $business->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();
    }

    /**
     * Channel on/off choices from the form (business-enabled channels only).
     * Null when the form didn't send the section. At least one must stay on.
     *
     * @return array<string, bool>|null
     */
    private function validatePaymentChannels(Request $request, Business $business): ?array
    {
        if (! $request->has('payment_channels')) {
            return null;
        }
        $allowed = PaymentChannel::enabled($this->businessChannelSettings($business));
        $chosen = [];
        foreach ($allowed as $c) {
            $chosen[$c->value] = $request->boolean("payment_channels.{$c->value}");
        }
        if ($allowed !== [] && ! in_array(true, $chosen, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_channels' => 'Keep at least one payment channel on, otherwise customers can\'t pay at this store.',
            ]);
        }

        return $chosen;
    }

    /** @param  array<string, bool>|null  $chosen */
    private function syncPaymentChannels(Request $request, Business $business, Store $store, ?array $chosen): void
    {
        foreach ($chosen ?? [] as $value => $enabled) {
            $store->paymentChannels()->updateOrCreate(
                ['channel' => $value],
                ['business_id' => $business->id, 'enabled' => $enabled, 'updated_by' => $request->user()->id],
            );
        }
    }

    /**
     * The service types the business supports — the allowed set for its stores.
     *
     * @return array<int, string>
     */
    private function businessServiceTypes(Business $business): array
    {
        return $business->serviceTypes()->pluck('service_type')->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $this->business($request);
        $data = $this->validateStore($request, $business, null);
        $channels = $this->validatePaymentChannels($request, $business);

        DB::transaction(function () use ($business, $request, $data, $channels) {
            $store = $business->stores()->create($data + ['created_by' => $request->user()->id]);
            $this->syncServiceTypesAndHours($request, $store);
            $this->syncPaymentChannels($request, $business, $store, $channels);
        });

        return redirect()->route('portal.stores.index')->with('status', 'Store created.');
    }

    public function update(Request $request, int $store): RedirectResponse
    {
        $business = $this->business($request);
        $model = $business->stores()->findOrFail($store);
        $data = $this->validateStore($request, $business, $model->id);
        $channels = $this->validatePaymentChannels($request, $business);

        DB::transaction(function () use ($business, $model, $request, $data, $channels) {
            $model->update($data);
            $this->syncServiceTypesAndHours($request, $model);
            $this->syncPaymentChannels($request, $business, $model, $channels);
        });

        return redirect()->route('portal.stores.edit', $model->id)->with('status', 'Store updated.');
    }

    public function destroy(Request $request, int $store): RedirectResponse
    {
        $model = $this->business($request)->stores()->findOrFail($store);
        $model->delete(); // soft delete

        return redirect()->route('portal.stores.index')->with('status', 'Store deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateStore(Request $request, Business $business, ?int $ignoreId): array
    {
        $validated = $request->validate([
            'store_id' => [
                'required', 'string', 'max:50',
                Rule::unique('stores', 'store_id')
                    ->where('business_id', $business->id)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('stores', 'code')
                    ->where('business_id', $business->id)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone_no' => ['nullable', 'string', 'max:50'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'tier' => ['nullable', 'integer', 'min:0'],
            'status' => ['sometimes', 'boolean'],
            'receive_order' => ['sometimes', 'boolean'],
            'tax_1_applicable' => ['sometimes', 'boolean'],
            'tax_2_applicable' => ['sometimes', 'boolean'],
            'tax_3_applicable' => ['sometimes', 'boolean'],
            'tax_1' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_3' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'image' => ['nullable', 'image', 'max:4096'],
        ], [], [
            // Friendly names in validation messages (Tax 1 = SST, Tax 2 = Service Charge).
            'tax_1' => 'SST rate',
            'tax_2' => 'Service Charge rate',
            'tax_3' => 'Tax 3 rate',
        ]);

        // Normalize checkboxes (absent = false) and tax rates.
        foreach (['status', 'receive_order', 'tax_1_applicable', 'tax_2_applicable', 'tax_3_applicable'] as $flag) {
            $validated[$flag] = $request->boolean($flag);
        }
        foreach (['tax_1', 'tax_2', 'tax_3'] as $t) {
            $validated[$t] = $validated[$t] ?? 0;
        }
        // Currency is inherited from the business — keep the store column in sync.
        $validated['currency'] = $business->currency ?: 'MYR';

        // Image upload (stored on the public disk).
        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('stores', 'public');
        } else {
            unset($validated['image']);
        }

        return $validated;
    }

    /**
     * Replace the store's service types and per-type/per-day hours from the form.
     */
    private function syncServiceTypesAndHours(Request $request, Store $store): void
    {
        // Store service types must be a subset of the BUSINESS's allowed types.
        $allowed = $store->business
            ? $store->business->serviceTypes()->pluck('service_type')->all()
            : $this->businessServiceTypes($this->business($request));

        $selectedTypes = array_values(array_intersect(
            (array) $request->input('service_types', []),
            ServiceType::values(),
            $allowed,
        ));

        // Service types are fully rebuilt on each save. Use forceDelete so the
        // (store_id, service_type) unique index isn't blocked by soft-deleted
        // rows left from a previous save.
        $store->serviceTypes()->withTrashed()->forceDelete();
        foreach ($selectedTypes as $type) {
            $store->serviceTypes()->create(['service_type' => $type, 'enabled' => true]);
        }

        // Hours: hours[service_type][day] = ['start','end','closed'].
        // Fully rebuilt each save; forceDelete to avoid the unique-index clash
        // with soft-deleted rows.
        $store->serviceHours()->withTrashed()->forceDelete();
        $hoursInput = (array) $request->input('hours', []);
        foreach ($selectedTypes as $type) {
            foreach (DayOfWeek::values() as $day) {
                $row = $hoursInput[$type][$day] ?? null;
                if ($row === null) {
                    continue;
                }
                $closed = ! empty($row['closed']);
                $start = $row['start'] ?? null;
                $end = $row['end'] ?? null;

                $store->serviceHours()->create([
                    'service_type' => $type,
                    'day_of_week' => $day,
                    'start_time' => $closed ? null : ($start ?: null),
                    'end_time' => $closed ? null : ($end ?: null),
                    'closed' => $closed,
                ]);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Menu;
use App\Models\Store;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Genie\Shared\Enums\PaymentChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Serves a business's live menu to the mini program, resolved by STORE TIER:
 * the store's numeric tier selects which menu is shown. Only published-worthy
 * data is returned — active categories/items, respecting per-store availability
 * and (optionally) the current time window.
 *
 * GET /api/v1/businesses/{business}/menu?store={store_id|code}
 */
class MenuController extends Controller
{
    // The request example in the API docs. Attributes, not @example: Scramble reads no
    // @example for a route or query parameter. The values go into the spec, so any renderer shows them.
    #[PathParameter('business', 'The business\'s public slug.', example: 'hungry-house')]
    #[QueryParameter('store', 'The store\'s `store_id` or `code`. Left out, the business\'s first active store.', type: 'string', example: 'HH-KD')]
    public function show(Request $request, string $business): JsonResponse
    {
        $model = Business::query()->where('slug', $business)->firstOrFail();

        $store = $model->storeFor($request->query('store'));
        if ($store === null) {
            return response()->json(['data' => null, 'message' => 'No store available.'], 404);
        }

        $store->load(['serviceTypes' => fn ($q) => $q->where('enabled', true), 'serviceHours', 'paymentChannels']);
        $model->loadMissing('paymentChannels');
        $store->setRelation('business', $model);

        // Menu assigned to this store's tier.
        $menu = Menu::query()
            ->servedAt($store)
            ->with([
                'categories' => fn ($q) => $q->where('status', true)->orderBy('sort_order'),
                'categories.items' => fn ($q) => $q->where('status', true)->orderBy('sort_order'),
                'categories.items.tierPrices',
                'categories.items.modifierGroups' => fn ($q) => $q->orderBy('sort_order'),
                'categories.items.modifierGroups.modifiers' => fn ($q) => $q->where('status', true)->orderBy('sort_order'),
                'categories.items.availabilities',
                'categories.items.storeOverrides' => fn ($q) => $q->where('store_id', $store->id),
            ])
            ->first();

        if ($menu === null) {
            return response()->json(['data' => ['store' => $this->storePayload($store), 'menu' => null]]);
        }

        return response()->json([
            'data' => [
                'currency' => $model->currency ?: 'MYR',
                'store' => $this->storePayload($store),
                'menu' => $this->menuPayload($menu, $store),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function storePayload(Store $store): array
    {
        // Enabled service types (e.g. dine_in, pick_up) for the header toggle.
        $serviceTypes = $store->serviceTypes
            ->pluck('service_type')
            ->map(fn ($t) => ['value' => $t, 'label' => $this->serviceTypeLabel($t)])
            ->values();

        // Today's open window for the first service type (shown as "Today, HH:MM").
        $today = strtolower(now()->format('l')); // e.g. "monday"
        $todayHours = $store->serviceHours
            ->firstWhere(fn ($h) => $h->day_of_week === $today && ! $h->closed);

        return [
            'store_id' => $store->store_id,
            'code' => $store->code,
            'name' => $store->name,
            'address' => $store->address,
            'image' => $store->image,
            'tier' => $store->tier,
            'service_types' => $serviceTypes,
            // Charges shown on checkout, as % of the subtotal (only those switched on).
            'charges' => $this->chargesPayload($store),
            // Payment channels this store offers (business list narrowed by the store).
            'payment_channels' => array_map(
                fn (PaymentChannel $c) => $c->toArray(),
                PaymentChannel::enabledForStore(
                    $store->business->paymentChannels->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all(),
                    $store->paymentChannels->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all(),
                ),
            ),
            'today_hours' => $todayHours ? [
                'start' => $todayHours->start_time ? substr((string) $todayHours->start_time, 0, 5) : null,
                'end' => $todayHours->end_time ? substr((string) $todayHours->end_time, 0, 5) : null,
            ] : null,
        ];
    }

    /**
     * The store's applicable taxes/charges for checkout (Store::charges()).
     *
     * @return array<int, array{label: string, rate: float}>
     */
    private function chargesPayload(Store $store): array
    {
        return array_map(static fn (array $c) => ['label' => $c['label'], 'rate' => $c['rate']], $store->charges());
    }

    private function serviceTypeLabel(string $value): string
    {
        return \Genie\Shared\Enums\ServiceType::tryFrom($value)?->label() ?? ucfirst(str_replace('_', ' ', $value));
    }

    /**
     * @return array<string, mixed>
     */
    private function menuPayload(Menu $menu, Store $store): array
    {
        return [
            'name' => $menu->name,
            'categories' => $menu->categories->map(fn ($category) => [
                'name' => $category->name,
                'image' => $category->image_active,
                'items' => $category->items
                    // Only items priced for THIS store's tier, and not switched off at it, are sold here.
                    ->filter(fn ($item) => $item->isSoldAt($store))
                    ->map(function ($item) use ($store) {
                        $basePrice = (float) ($item->tierPrices->firstWhere('tier', $store->tier)?->price ?? 0);

                        return [
                            // What an order's line names it by.
                            'id' => $item->id,
                            'name' => $item->name,
                            'description' => $item->description,
                            'image' => $item->image,
                            // Base price for this store's tier. Final price adds
                            // the charges of any selected modifier options.
                            'price' => $basePrice,
                            'modifier_groups' => $item->modifierGroups->map(fn ($g) => [
                                'id' => $g->id,
                                // e.g. "Size", "Toppings".
                                'name' => $g->name,
                                'required' => (bool) $g->required,
                                'min_select' => $g->min_select,
                                'max_select' => $g->max_select,
                                'options' => $g->modifiers->map(fn ($m) => [
                                    // e.g. "Regular", "Large".
                                    'name' => $m->name,
                                    // Additional charge.
                                    'price' => (float) $m->price,
                                    'image' => $m->image,
                                ])->values(),
                            ])->values(),
                            'availability' => $item->availabilities->map(fn ($a) => [
                                'day' => $a->day_of_week,
                                'start' => $a->start_time ? substr((string) $a->start_time, 0, 5) : null,
                                'end' => $a->end_time ? substr((string) $a->end_time, 0, 5) : null,
                            ])->values(),
                        ];
                    })->values(),
            ])->values(),
        ];
    }
}

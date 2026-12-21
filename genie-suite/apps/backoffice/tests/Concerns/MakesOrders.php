<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Support\Str;

/**
 * Businesses, stores, a menu and orders as the API stores them, for the portal's
 * order pages. Prices are in sen: Nasi Lemak 12.50, Teh Tarik 4.20. Orders are
 * priced as the API's OrderPricer::bill() does: points off the subtotal (1 point
 * = 1 sen), then a 10 % service charge, then 6 % SST on the subtotal after points.
 */
trait MakesOrders
{
    private const PRICES = ['Nasi Lemak' => 1250, 'Teh Tarik' => 420];

    /** Menu item IDs by business ID, then name. */
    private array $menuItems = [];

    private function owner(): User
    {
        return User::factory()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function business(User $owner, array $attributes = []): Business
    {
        static $n = 0;
        $n++;

        return Business::query()->forceCreate($attributes + [
            'owner_id' => $owner->id, 'name' => "Hungry House {$n}", 'slug' => "hungry-house-{$n}", 'currency' => 'MYR', 'tenant_id' => 3,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function store(Business $business, string $code, array $attributes = []): Store
    {
        return Store::query()->forceCreate($attributes + [
            'business_id' => $business->id, 'store_id' => $code, 'code' => $code, 'name' => "Store {$code}", 'tier' => 1,
        ]);
    }

    /**
     * The business's menu items (made once), by name.
     *
     * @return array<string, int>
     */
    private function items(Business $business): array
    {
        if (! isset($this->menuItems[$business->id])) {
            $menu = Menu::query()->forceCreate(['business_id' => $business->id, 'name' => 'Main']);
            $category = MenuCategory::query()->forceCreate(['menu_id' => $menu->id, 'name' => 'Rice']);
            foreach (array_keys(self::PRICES) as $name) {
                $this->menuItems[$business->id][$name] = MenuItem::query()->forceCreate(['menu_category_id' => $category->id, 'name' => $name])->id;
            }
        }

        return $this->menuItems[$business->id];
    }

    /**
     * A paid order with its lines, numbered next for the business.
     *
     * @param  array<string, int>  $lines  item name => qty
     * @param  array<string, mixed>  $attributes  e.g. `points_used`, `placed_at`, `status`
     */
    private function order(Business $business, Store $store, array $lines = ['Nasi Lemak' => 2, 'Teh Tarik' => 1], array $attributes = []): Order
    {
        $items = $this->items($business);
        $subtotal = 0;
        foreach ($lines as $name => $qty) {
            $subtotal += self::PRICES[$name] * $qty;
        }
        $points = $attributes['points_used'] ?? 0;
        $discount = $attributes['points_discount'] ?? $points;
        $service = (int) round(($subtotal - $discount) * 0.10);
        $tax = (int) round(($subtotal - $discount) * 0.06);
        $placedAt = $attributes['placed_at'] ?? CarbonImmutable::now();
        $status = $attributes['status'] ?? OrderStatus::Paid;

        $order = Order::query()->forceCreate($attributes + [
            'business_id' => $business->id,
            'store_id' => $store->id,
            'uuid' => strtolower((string) Str::uuid()),
            'number' => (int) Order::query()->where('business_id', $business->id)->max('number') + 1,
            'service_type' => 'pick_up',
            'payment_channel' => 'card',
            'member_id' => null,
            'status' => $status,
            'subtotal' => $subtotal,
            'points_used' => $points,
            'points_discount' => $discount,
            'service_charge' => $service,
            'tax' => $tax,
            'total' => $subtotal - $discount + $service + $tax,
            'placed_at' => $placedAt,
            'paid_at' => $status === OrderStatus::Paid ? $placedAt : null,
        ]);

        foreach ($lines as $name => $qty) {
            $order->lines()->forceCreate([
                'menu_item_id' => $items[$name], 'title' => $name, 'options' => [], 'qty' => $qty,
                'unit_price' => self::PRICES[$name], 'net' => self::PRICES[$name] * $qty,
            ]);
        }

        return $order;
    }

    /**
     * The order's OrderCompleted row, as the API records it (the event's ID from
     * Genie\Shared\Cdp\PosEvents, as App\Cdp\OrderEvents takes it), with a minimal payload.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function completion(Order $order, CdpEventStatus $status = CdpEventStatus::Sent, array $attributes = []): CdpEvent
    {
        $eventId = PosEvents::completedId($order->uuid);

        return CdpEvent::query()->forceCreate($attributes + [
            'event_id' => $eventId,
            'order_id' => $order->id,
            'tenant_id' => '3',
            'event_type' => 'OrderCompleted',
            'payload' => ['event_id' => $eventId, 'event_type' => 'OrderCompleted', 'data' => ['pos_order_id' => $order->uuid, 'order_version' => 1]],
            'status' => $status,
            'attempts' => $status === CdpEventStatus::Pending ? 0 : 1,
            'next_attempt_at' => CarbonImmutable::now(),
            'sent_at' => $status === CdpEventStatus::Sent ? CarbonImmutable::now() : null,
        ]);
    }
}

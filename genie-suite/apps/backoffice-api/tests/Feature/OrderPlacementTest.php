<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemStoreOverride;
use App\Models\MenuTier;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\TestCase;

/** Orders are stored, priced by the API from the store's menu (the business is not on the CDP here). */
class OrderPlacementTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    private Business $business;

    private Store $store;

    /** The menu items' IDs, by name. */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['cdp.url' => '', 'orders.dummy_payment' => true]);
        Http::preventStrayRequests();

        $this->business = $this->business('hungry-house');
        $this->store = $this->store($this->business, 'OUT-12');
        $this->items = $this->menu($this->business);
    }

    private function business(string $slug): Business
    {
        return Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => $slug, 'slug' => $slug]);
    }

    /** @return array<string, mixed> */
    private function order(array $overrides = []): array
    {
        return $overrides + [
            'order_id' => self::ORDER,
            'store' => 'OUT-12',
            'service_type' => 'dine_in',
            'table' => '7',
            'payment' => 'tng_ewallet',
            'lines' => [
                ['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 2, 'price' => 12.5],
                ['item_id' => $this->items['Kopi'], 'title' => 'Kopi', 'qty' => 1, 'price' => 8.25, 'options' => ['Large', 'Oat milk']],
            ],
            // 33.25: 6% SST 1.995, 10% service 3.325
            'charges' => [['label' => 'SST', 'amount' => 2], ['label' => 'Service Charge', 'amount' => 3.33]],
        ];
    }

    /** An order of these lines, its charges left out. */
    private function lines(array ...$lines): array
    {
        return $this->order(['lines' => $lines, 'charges' => []]);
    }

    private function line(string $item, array $options = [], int $qty = 1): array
    {
        return ['item_id' => $this->items[$item] ?? $item, 'title' => $item, 'qty' => $qty, 'price' => 1, 'options' => $options];
    }

    private function place(array $order): TestResponse
    {
        return $this->postJson('/api/v1/businesses/hungry-house/orders', $order);
    }

    public function test_an_order_is_stored_priced_from_the_stores_menu(): void
    {
        $this->place($this->order())
            ->assertCreated()
            ->assertExactJson(['data' => [
                'order_id' => self::ORDER, 'number' => 1, 'status' => 'paid', 'member' => false, 'paid' => true, 'reported' => false,
                'totals' => ['subtotal' => 3325, 'points_discount' => 0, 'service_charge' => 333, 'tax' => 200, 'total' => 3858],
                'points' => null,
            ]]);

        $order = Order::query()->with('lines')->sole();
        $this->assertSame(
            [$this->business->id, $this->store->id, self::ORDER, 1, 'dine_in', '7', 'tng_ewallet', null, 'paid', 3325, 333, 200, 3858, 3858],
            [$order->business_id, $order->store_id, $order->uuid, $order->number, $order->service_type, $order->table_number, $order->payment_channel,
                $order->member_id, $order->status->value, $order->subtotal, $order->service_charge, $order->tax, $order->total, $order->client_total],
        );
        $this->assertNotNull($order->placed_at);
        $this->assertEquals($order->placed_at, $order->paid_at);
        // Kopi 5.00 + Large 1.50 + Oat milk 1.75
        $this->assertSame([
            [$this->items['Nasi Lemak'], 'Nasi Lemak', [], 2, 1250, 2500],
            [$this->items['Kopi'], 'Kopi', ['Large', 'Oat milk'], 1, 825, 825],
        ], $order->lines->map(fn ($l) => [$l->menu_item_id, $l->title, $l->options, $l->qty, $l->unit_price, $l->net])->all());
    }

    public function test_the_browsers_prices_are_not_taken_but_kept_and_logged_when_its_total_differs(): void
    {
        Log::spy();

        $this->place($this->order([
            'lines' => [['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 2, 'price' => 0.5]],
            'charges' => [['label' => 'SST', 'amount' => 0]],
        ]))->assertCreated()->assertJsonPath('data.totals.total', 2500 + 250 + 150);

        $this->assertSame(100, Order::query()->sole()->client_total);
        Log::shouldHaveReceived('warning')->once()->with(
            'An order\'s total differs from what the browser showed',
            ['business' => 'hungry-house', 'order_id' => self::ORDER, 'total' => 2900, 'points_discount' => 0, 'client_total' => 100],
        );
    }

    public function test_the_price_is_the_one_for_the_stores_tier(): void
    {
        $this->store->forceFill(['tier' => 2])->save();
        MenuTier::query()->forceCreate(['menu_id' => Menu::query()->value('id'), 'tier' => 2]);

        $this->place($this->lines($this->line('Nasi Lemak'), $this->line('Roti Bakar')))
            ->assertCreated()->assertJsonPath('data.totals.subtotal', 1500 + 600);
    }

    public function test_the_charges_are_the_stores_switched_on_ones_each_rounded_to_the_sen(): void
    {
        // Kopi Regular + Oat milk 6.75: 10% service 0.675 → 0.68, 6% SST 0.405 → 0.41 (as checkout's Math.round)
        $this->place($this->lines($this->line('Kopi', ['Regular', 'Oat milk'])))
            ->assertCreated()->assertJsonPath('data.totals', ['subtotal' => 675, 'points_discount' => 0, 'service_charge' => 68, 'tax' => 41, 'total' => 784]);

        // No service charge; Tax 3 at 0.5%: 0.03375 → 0.03, with SST in the tax
        $this->store->forceFill(['tax_2_applicable' => false, 'tax_3_applicable' => true, 'tax_3' => 0.5])->save();
        $this->place(['order_id' => '6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d'] + $this->lines($this->line('Kopi', ['Regular', 'Oat milk'])))
            ->assertCreated()->assertJsonPath('data.totals', ['subtotal' => 675, 'points_discount' => 0, 'service_charge' => 0, 'tax' => 44, 'total' => 719]);
    }

    public function test_an_option_the_item_does_not_have_is_refused_on_its_line(): void
    {
        $this->place($this->lines(
            $this->line('Kopi', ['Large', 'Extra shot', 'Syrup']),      // fine: the most Add-ons it takes
            $this->line('Kopi', ['Teh-O']),                             // not an option
            $this->line('Kopi', ['Whipped cream']),                     // switched off
            $this->line('Kopi', ['Regular', 'Large']),                  // Size takes one
            $this->line('Kopi', ['Extra shot', 'Oat milk', 'Syrup']),   // Add-ons take two
            $this->line('Kopi', ['Extra shot', 'Extra shot']),          // each once
            $this->line('Teh Tarik', ['Large']),                        // another item's
        ))->assertUnprocessable()->assertOnlyJsonValidationErrors([
            'lines.1.options', 'lines.2.options', 'lines.3.options', 'lines.4.options', 'lines.5.options', 'lines.6.options',
        ]);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_an_item_the_store_does_not_sell_now_is_refused_on_its_line(): void
    {
        $theirs = $this->menu($this->business('other'))['Teh Tarik'];
        MenuItemStoreOverride::query()->forceCreate(['menu_item_id' => $this->items['Teh Tarik'], 'store_id' => $this->store->id, 'available' => false]);
        MenuItem::query()->whereKey($this->items['Air Kosong'])->update(['status' => false]);
        MenuItem::query()->findOrFail($this->items['Nasi Lemak'])->delete();

        $this->place($this->lines(
            $this->line('Kopi'),
            $this->line('Teh Tarik'),           // switched off at this store
            $this->line('Air Kosong'),          // switched off
            $this->line('Nasi Lemak'),          // deleted
            $this->line('Roti Bakar'),          // no price for this store's tier
            $this->line((string) $theirs),      // another business's
        ))->assertUnprocessable()->assertOnlyJsonValidationErrors([
            'lines.1.item_id', 'lines.2.item_id', 'lines.3.item_id', 'lines.4.item_id', 'lines.5.item_id',
        ]);
    }

    public function test_an_order_at_a_store_with_no_menu_for_its_tier_is_refused(): void
    {
        $this->store->forceFill(['tier' => 3])->save();

        $this->place($this->lines($this->line('Kopi')))->assertUnprocessable()->assertOnlyJsonValidationErrors(['lines.0.item_id']);
    }

    public function test_the_store_is_one_taking_orders_or_the_first_when_none_is_named(): void
    {
        $this->place(['store' => 'OUT-99'] + $this->lines($this->line('Kopi')))->assertUnprocessable()->assertOnlyJsonValidationErrors(['store']);

        $this->store->forceFill(['code' => 'kl-1'])->save();
        $this->place(['store' => 'kl-1'] + $this->lines($this->line('Kopi')))->assertCreated();
        $this->place(['store' => null, 'order_id' => '6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d'] + $this->lines($this->line('Kopi')))->assertCreated();

        $this->assertSame([$this->store->id, $this->store->id], Order::query()->orderBy('id')->pluck('store_id')->all());
    }

    public function test_orders_are_numbered_in_their_business(): void
    {
        $this->place($this->lines($this->line('Kopi')))->assertJsonPath('data.number', 1);
        $this->place(['order_id' => '6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d'] + $this->lines($this->line('Kopi')))->assertJsonPath('data.number', 2);

        $other = $this->business('other');
        $this->store($other, 'OUT-1');
        $kopi = $this->menu($other)['Kopi'];
        $this->postJson('/api/v1/businesses/other/orders', ['store' => 'OUT-1', 'lines' => [['item_id' => $kopi] + $this->line('Kopi')]] + $this->order(['order_id' => '7b2c3d4e-5f6a-4b7c-9d8e-0f1a2b3c4d5e']))
            ->assertCreated()->assertJsonPath('data.number', 1);
    }

    public function test_the_same_order_placed_again_is_the_stored_order_unchanged(): void
    {
        $first = $this->place($this->order())->assertCreated()->json('data');

        MenuItem::query()->findOrFail($this->items['Nasi Lemak'])->delete();
        $this->place(['payment' => 'pay_at_counter'] + $this->lines($this->line('Teh Tarik', qty: 9)))
            ->assertOk()->assertExactJson(['data' => $first]);

        $order = Order::query()->with('lines')->sole();
        $this->assertSame([3858, 2], [$order->total, $order->lines->count()]);
    }

    public function test_an_order_not_paid_yet_is_placed(): void
    {
        $this->place($this->order(['payment' => 'pay_at_counter']))
            ->assertCreated()->assertJsonPath('data.status', 'placed')->assertJsonPath('data.paid', false);

        $order = Order::query()->sole();
        $this->assertSame('placed', $order->status->value);
        $this->assertNull($order->paid_at);
    }

    public function test_the_table_is_kept_for_a_dine_in_order_only(): void
    {
        $this->place($this->order(['service_type' => 'pick_up']))->assertCreated();

        $this->assertNull(Order::query()->sole()->table_number);
    }
}

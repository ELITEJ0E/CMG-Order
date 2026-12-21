<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Operations\OutletOperationsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * One outlet trading in May 2026: 1,000 net sales over 10 orders, 60% through
 * the counter and 40% through GrabFood.
 */
function seedOutletDetailFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'region_name' => 'Central'],
    ]);

    seedDailySalesRows($tenantId, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 6, 'net_sales' => 600],
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 4, 'net_sales' => 400],
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-b', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 9, 'net_sales' => 900],
    ]);

    seedMonthlySalesRows($tenantId, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 6, 'net_sales' => 600],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 4, 'net_sales' => 400],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-b', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 9, 'net_sales' => 900],
    ]);
}

/**
 * One burger sold in May 2026: 20 units for 200, 120 at the counter in
 * Central at lunch and 80 on GrabFood in Northern at dinner.
 */
function seedMenuItemDetailFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'region_name' => 'Northern'],
    ]);
    seedDimProduct($tenantId, [
        'product_key' => 'prod-burger',
        'source_product_code' => 'item-burger',
        'product_name' => 'Feature Burger',
        'display_name' => 'Feature Burger',
        'source_product_category' => 'Burgers',
        'source_product_subcategory' => 'Beef',
    ]);
    seedDimProductListPrices($tenantId, [
        ['product_id' => 'item-burger', 'price' => 12.90],
        ['product_id' => 'item-burger', 'price' => 14.90],
    ]);

    // 20 units for 200: 120 at the counter in Central, 80 on GrabFood in Northern.
    $lines = [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_type' => 'dinein', 'quantity' => 12, 'gross_amount' => 120, 'ideal_food_cost' => 36, 'gross_profit' => 84],
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-b', 'channel' => 'grabfood', 'order_type' => 'delivery', 'quantity' => 8, 'gross_amount' => 80, 'ideal_food_cost' => 24, 'gross_profit' => 56],
    ];

    seedMonthlyMenuRows($tenantId, array_map(fn (array $line) => [
        ...$line,
        'month' => '2026-05-01',
        'product_id' => 'item-burger',
        'product_name' => 'Feature Burger',
        'category_name' => 'Burgers',
    ], $lines));

    seedHourlyMenuRows($tenantId, [
        ['business_date' => '2026-05-10', 'hour' => 12, 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_type' => 'dinein', 'product_id' => 'item-burger', 'gross_amount' => 120],
        ['business_date' => '2026-05-11', 'hour' => 19, 'outlet_id' => 'outlet-b', 'channel' => 'grabfood', 'order_type' => 'delivery', 'product_id' => 'item-burger', 'gross_amount' => 80],
    ]);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert(array_map(fn (array $line) => [
        ...$line,
        ...martDimensionColumns($line),
        'tenant_id' => $tenantId,
        'outlet_name' => $line['outlet_id'],
        'product_id' => 'item-burger',
        'product_name' => 'Feature Burger',
        'category_name' => 'Burgers',
        'gross_margin_pct' => 70,
        'ideal_cost_complete' => true,
        'refreshed_at' => now(),
    ], $lines));
}

test('outlet detail page carries the outlet\'s summary with the outlet pinned', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('outlet.show', array_merge(['id' => 'outlet-a'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/DetailView')
            ->has('outlet', fn (Assert $outlet) => $outlet
                ->where('id', 'outlet-a')
                ->where('name', 'Outlet A')
                ->where('region', 'Central')
                ->where('trading', true)
                ->where('lastReportedDay', '2026-05-11')
                ->etc())
            ->has('metrics', 4)
            ->where('metrics.netSales.value', 1000)
            ->where('metrics.orders.value', 10)
            ->has('metrics.grossProfit')
            ->has('metrics.aov')
            ->has('channelMix', 2)
            ->where('channelMix.0.netSales', 600)
            ->where('channelMix.0.sharePct', 60)
            ->missing('tab')
            ->missing('orderTypeMix')
            ->has('filters')
            ->has('filterOptions'));
});

test('outlet detail page has no tabs: an old operations link gets the summary\'s figures', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('outlet.show', array_merge(['id' => 'outlet-a', 'tab' => 'operations'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/DetailView')
            ->has('metrics', fn (Assert $metrics) => $metrics
                ->hasAll(['netSales', 'grossProfit', 'orders', 'aov']))
            ->missing('daysNotReported'));
});

test('legacy outlet path redirects to /outlet?id=', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)
        ->get(route('outlets.show', array_merge(
            ['outlet' => 'outlet-a'],
            may2026PeriodQueryParams(),
        )));

    $response->assertRedirect();
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query['id'] ?? null)->toBe('outlet-a')
        ->and($query['startDate'] ?? null)->toBe('2026-05-01');
});

test('outlet detail page returns 404 for missing id', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('outlet.show', may2026PeriodQueryParams()))
        ->assertNotFound();
});

test('outlet detail page returns 404 for unknown outlet', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('outlet.show', array_merge(
            ['id' => 'missing-outlet'],
            may2026PeriodQueryParams(),
        )))
        ->assertNotFound();
});

test('menu item details carries the item line, figures, profit per unit and its channels', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedMenuItemDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('menu.item.show', array_merge(['code' => 'item-burger'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/ItemView')
            ->where('item', [
                'code' => 'item-burger',
                'name' => 'Feature Burger',
                'category' => 'Burgers',
                'subcategory' => 'Beef',
                'itemType' => null,
                'listPrice' => 12.9,
            ])
            ->where('metrics.unitsSold.value', 20)
            ->where('metrics.netSales.value', 200)
            ->where('metrics.grossProfit.value', 140)
            ->where('metrics.grossMargin.value', 70)
            ->where('unitEconomics', [
                'price' => 10,
                'recipeCost' => 3,
                'profit' => 7,
                'foodCostPct' => 30,
            ])
            ->has('mix.channels', 2)
            ->where('mix.channels.1.label', 'GrabFood')
            ->where('mix.channels.1.netSales', 80)
            ->where('group', 'star')
            ->missing('mixes')
            ->has('filters')
            ->has('filterOptions'));
});

test('menu item details splits its net sales by outlet, region, order type, channel and daypart', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedMenuItemDetailFixture($tenant->id);
    // Fries at Outlet A: the outlet sells 420 of the menu's 500, so 84% is its size.
    seedMonthlyMenuRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'item-fries', 'product_name' => 'Fries', 'category_name' => 'Sides', 'quantity' => 30, 'gross_amount' => 300],
    ]);

    $this->actingAs($user)
        ->get(route('menu.item.show', array_merge(['code' => 'item-burger'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mix.outlets.0.key', 'outlet-a')
            ->where('mix.outlets.0.netSales', 120)
            ->where('mix.outlets.0.sharePct', 60)
            ->where('mix.outlets.0.overallSharePct', 84)
            ->where('mix.outlets.1.key', 'outlet-b')
            ->where('mix.outlets.1.overallSharePct', 16)
            ->where('mix.regions', [
                ['key' => 'Central', 'label' => 'Central', 'netSales' => 120, 'sharePct' => 60, 'overallSharePct' => 84],
                ['key' => 'Northern', 'label' => 'Northern', 'netSales' => 80, 'sharePct' => 40, 'overallSharePct' => 16],
            ])
            ->where('mix.orderTypes.0.netSales', 120)
            ->where('mix.orderTypes.1.netSales', 80)
            ->has('mix.channels', 2)
            ->where('mix.dayparts.0.label', 'Lunch')
            ->where('mix.dayparts.0.netSales', 120)
            ->where('mix.dayparts.1.label', 'Dinner')
            ->where('mix.dayparts.1.sharePct', 40));
});

test('menu item details names the item type by its item class and has no profit per unit without sales', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedDimProduct($tenant->id, [
        'source_product_code' => 'combo-a',
        'source_product_type' => 'combo',
        'item_class' => 'Food',
    ]);

    $this->actingAs($user)
        ->get(route('menu.item.show', array_merge(['code' => 'combo-a'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/ItemView')
            ->where('item.itemType', 'Food')
            ->where('item.category', 'Rice')
            ->where('item.subcategory', 'Uncategorized')
            ->where('item.listPrice', null)
            ->where('unitEconomics.price', null)
            ->where('mix.channels', [])
            ->where('mix.outlets', [])
            ->where('group', null));
});

test('menu item details returns 404 when code is missing', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('menu.item.show', may2026PeriodQueryParams()))
        ->assertNotFound();
});

test('menu item details returns 404 for unknown product', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('menu.item.show', array_merge(
            ['code' => 'missing-item'],
            may2026PeriodQueryParams(),
        )))
        ->assertNotFound();
});

test('legacy product detail path redirects to menu item page', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)
        ->get(route('products.show', array_merge(
            ['product' => 'item-a'],
            may2026PeriodQueryParams(),
        )));

    $response->assertRedirect();
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query['code'] ?? null)->toBe('item-a')
        ->and($query['startDate'] ?? null)->toBe('2026-05-01');
});

test('a page opens the outlet slide-in its URL names, with the page\'s filters', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('outlets.index', array_merge(['preview' => 'outlet:outlet-a'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/OutletsView')
            ->where('preview.kind', 'outlet')
            ->where('preview.key', 'outlet-a')
            ->where('preview.outlet.name', 'Outlet A')
            ->has('preview.metrics', 4)
            ->where('preview.metrics.netSales.value', 1000)
            ->has('preview.channelMix', 2)
            ->reloadOnly('preview', fn (Assert $reload) => $reload
                ->where('preview.outlet.id', 'outlet-a')
                ->missing('outlets')));
});

test('a page opens the item slide-in its URL names', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMenuItemDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('outlets.index', array_merge(['preview' => 'item:item-burger'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.kind', 'item')
            ->where('preview.item.name', 'Feature Burger')
            ->where('preview.metrics.netSales.value', 200)
            ->where('preview.unitEconomics.profit', 7)
            ->has('preview.mix.channels', 2));
});

test('a slide-in that names nothing that exists is left closed', function (string $preview) {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('outlets.index', array_merge(['preview' => $preview], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('preview', null));
})->with(['outlet:missing-outlet', 'item:missing-item', 'outlet:', 'region:Central', 'outlet-a']);

test('a page without a slide-in has no preview', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('outlets.index', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('preview', null));
});

/** The headers of the client's visit for the slide-in alone (`PREVIEW_VISIT`). */
function previewVisitHeaders(string $component): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => 'preview',
    ];
}

test('a visit for the slide-in alone does not run the page under it', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);
    $this->mock(OutletOperationsQuery::class)->shouldNotReceive('byOutlet');

    $this->actingAs($user)
        ->withHeaders(previewVisitHeaders('Outlets/OutletsView'))
        ->get(route('outlets.index', array_merge(['preview' => 'outlet:outlet-a'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertJsonPath('component', 'Outlets/OutletsView')
        ->assertJsonPath('props.preview.outlet.name', 'Outlet A')
        ->assertJsonMissingPath('props.sales');
});

test('a visit for the slide-in passes the checks its page does', function () {
    config(['dashboard.local_cdp' => false]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->withHeaders(previewVisitHeaders('Customers/MembersView'))
        ->get(route('members', ['preview' => 'outlet:outlet-a']))
        ->assertRedirect(route('loyalty'));
});

test('a partial visit for other props still runs the page', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedOutletDetailFixture($tenant->id);

    $this->actingAs($user)
        ->withHeaders([...previewVisitHeaders('Outlets/OutletsView'), 'X-Inertia-Partial-Data' => 'preview,sales'])
        ->get(route('outlets.index', array_merge(['preview' => 'outlet:outlet-a'], may2026PeriodQueryParams())))
        ->assertSuccessful()
        ->assertJsonPath('props.preview.outlet.name', 'Outlet A')
        ->assertJsonCount(2, 'props.sales');
});

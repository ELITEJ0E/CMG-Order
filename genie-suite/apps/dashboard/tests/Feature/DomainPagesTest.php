<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

$domainPages = [
    'sales' => 'Sales/SalesView',
    'operations' => 'Operations/OperationsView',
    'operations.fulfillment' => 'Operations/FulfillmentView',
    'outlets.growth' => 'Outlets/GrowthView',
    'outlets.index' => 'Outlets/OutletsView',
    'menu.margin' => 'Menu/MarginView',
    'menu.popularity' => 'Menu/PopularityView',
    'inventory' => 'Inventory/InventoryView',
];

foreach ($domainPages as $routeName => $component) {
    test("{$routeName} page renders with its filters", function () use ($routeName, $component) {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        seedDimOutlets($tenant->id, [
            ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ]);

        seedMonthlySalesRows($tenant->id, [
            ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'channel' => 'pos', 'total_orders' => 2, 'net_sales' => 200],
            ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'channel' => 'grabfood', 'total_orders' => 3, 'net_sales' => 300],
        ]);

        $this->actingAs($user)
            ->get(route($routeName, may2026PeriodQueryParams()))
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->has('filters')
                ->has('filterOptions'));
    });

    test("{$routeName} page requires authentication", function () use ($routeName) {
        $this->get(route($routeName))
            ->assertRedirect(route('login'));
    });
}

test('retired performance, customers and loyalty pages redirect to their successors', function (string $from, string $to) {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get("/{$from}")
        ->assertRedirect(route($to));
})->with([
    ['performance', 'outlets.index'],
    ['customers', 'members'],
    ['loyalty', 'rewards'],
]);

/**
 * May 2026 against April: Outlet A doubles from 300 to 600, through the counter
 * (dine-in) and GrabFood (delivery), paid in cash and by card. Outlet A opened
 * long before April, so it counts towards same-store growth.
 */
function seedDomainSalesFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central', 'start_operation_date' => '2025-01-01'],
    ]);

    $lines = [
        ['day' => '04-30', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 3, 'net_sales' => 300],
        ['day' => '05-10', 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 2, 'net_sales' => 240],
        ['day' => '05-31', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 4, 'net_sales' => 360],
    ];

    seedDailySalesRows($tenantId, array_map(fn (array $line) => [
        'business_date' => '2026-'.$line['day'],
        'outlet_id' => 'outlet-a',
        ...array_diff_key($line, ['day' => true]),
    ], $lines));

    seedMonthlySalesRows($tenantId, array_map(fn (array $line) => [
        'month' => '2026-'.substr($line['day'], 0, 2).'-01',
        'outlet_id' => 'outlet-a',
        ...array_diff_key($line, ['day' => true]),
    ], $lines));

    seedDailySalesByPaymentMethodRows($tenantId, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'payment_method' => 'cash', 'total_orders' => 2, 'net_sales' => 240],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'payment_method' => 'card', 'total_orders' => 4, 'net_sales' => 360],
    ]);
}

test('sales page carries its four figures and the net sales mixes', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedDomainSalesFixture($tenant->id);

    $this->actingAs($user)
        ->get(route('sales', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Sales/SalesView')
            ->has('metrics', fn (Assert $metrics) => $metrics
                ->hasAll(['netSales', 'grossProfit', 'orders', 'aov']))
            ->where('metrics.netSales.value', 600)
            ->where('metrics.netSales.previous', 300)
            ->where('metrics.orders.value', 6)
            ->where('metrics.aov.value', 100)
            ->has('mixes', fn (Assert $mixes) => $mixes
                ->hasAll(['channel', 'order-type', 'daypart', 'payment-method']))
            ->has('mixes.channel', 2)
            ->where('mixes.channel.0.netSales', 360)
            ->where('mixes.channel.0.sharePct', 60)
            ->where('mixes.channel.0.label', 'GrabFood')
            ->where('mixes.channel.1.changePct', -20)
            ->has('mixes.order-type', 2)
            ->where('mixes.order-type.0.label', 'Delivery')
            ->has('mixes.payment-method', 2)
            ->where('mixes.payment-method.0.key', 'card'));
});

test('outlets page carries same-store growth and each outlet\'s sales and operations', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedDomainSalesFixture($tenant->id);
    // May 2025, what same-store growth runs against: 300 to 600.
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-31', 'outlet_id' => 'outlet-a', 'net_sales' => 300],
    ]);

    $this->actingAs($user)
        ->get(route('outlets.index', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/OutletsView')
            ->where('sameStoreGrowth.outletCount', 1)
            ->where('sameStoreGrowth.changePct', 100)
            ->has('sales', 1)
            ->where('sales.0.id', 'outlet-a')
            ->where('sales.0.region', 'Central')
            ->where('sales.0.orders', 6)
            ->where('sales.0.netSales', 600)
            ->where('sales.0.changePct', 100)
            ->has('operations', 1)
            ->where('operations.0.id', 'outlet-a'));
});

test('operations pages split the times from the fulfilment rates', function (string $routeName, string $component, array $measures) {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedDomainSalesFixture($tenant->id);

    seedHourlyOrderLifecycleRows($tenant->id, [
        ['business_date' => '2026-05-10', 'hour' => 12, 'outlet_id' => 'outlet-a', 'prep_seconds_sum' => 600, 'prep_order_count' => 2],
    ]);

    $this->actingAs($user)
        ->get(route($routeName, may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->has('metrics', fn (Assert $metrics) => $metrics->hasAll($measures))
            ->has('outlets', 1)
            ->where('outlets.0.id', 'outlet-a')
            ->where('outlets.0.prepTime', 300));
})->with([
    'operations' => ['operations', 'Operations/OperationsView', ['prepTime', 'serveTime', 'deliveryTime']],
    'fulfillment' => ['operations.fulfillment', 'Operations/FulfillmentView', ['fulfillmentRate', 'cancellationRate', 'refundRate']],
]);

test('menu has no page of its own and opens all items with the same filters', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('menu', ['period' => '2026-05']))
        ->assertRedirect(route('menu.items.index', ['period' => '2026-05']));
});

test('inventory page includes overview, category, stock table and waste/turnover props', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedDailyInventoryItemsRows($tenant->id, [
        [
            'business_date' => '2026-05-15',
            'inventory_item_key' => 'item-a',
            'item_name' => 'Chicken Breast',
            'category_name' => 'Produce',
            'ending_quantity' => 10,
            'unit_price' => 5,
            'wastage_quantity' => 1,
            'food_cost' => 20,
        ],
        [
            'business_date' => '2026-05-15',
            'inventory_item_key' => 'item-b',
            'item_name' => 'Flour',
            'category_name' => 'Dry Goods',
            'ending_quantity' => 0,
            'unit_price' => 2,
        ],
    ]);

    $this->actingAs($user)
        ->get(route('inventory', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/InventoryView')
            ->where('inventoryOverview.totalValue', 50)
            ->where('inventoryOverview.stockOnHand', 10)
            ->where('inventoryOverview.outOfStockCount', 1)
            ->has('inventoryByCategory', 2)
            ->where('inventoryByCategory.0.dimensionKey', 'Produce')
            ->where('inventoryByCategory.0.netSales', 50)
            ->where('inventoryByCategory.0.sharePct', 100)
            ->where('inventoryByCategory.1.dimensionKey', 'Dry Goods')
            ->where('inventoryByCategory.1.sharePct', 0)
            ->has('topStockItems', 2)
            ->where('topStockItems.0.item', 'Chicken Breast')
            ->where('topStockItems.0.status', 'In stock')
            ->has('outOfStockItems', 1)
            ->where('outOfStockItems.0.item', 'Flour')
            ->where('outOfStockItems.0.status', 'Out of stock')
            ->has('allStockItems', 2)
            ->has('inventoryValueTrend.labels', 15)
            ->where('inventoryValueTrend.labels.14', '15')
            ->has('inventoryValueTrend.value', 15)
            ->where('inventoryValueTrend.value.14', 50)
            ->where('inventoryValueTrend.value.0', 0)
            ->where('inventoryWaste.wasteValue', 5)
            ->where('inventoryWaste.stockValue', 50)
            ->where('inventoryWaste.wastePct', 10)
            ->where('inventoryTurnover.cogs', 20)
            ->where('inventoryTurnover.avgStockValue', 50)
            ->where('inventoryTurnover.turnoverRatio', 0.4));
});

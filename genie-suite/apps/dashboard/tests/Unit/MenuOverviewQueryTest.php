<?php

use App\Models\Marts\DailyFoodCostByOutlet;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Marts\DailySalesByOutlet;
use App\Models\Marts\MonthlyFoodCostByOutlet;
use App\Models\Marts\MonthlyMenuPerformance;
use App\Models\Marts\MonthlyNewItemPerformance;
use App\Models\Marts\MonthlySalesByOutlet;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuOverviewQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('summary aggregates food cost and margin from inventory and sales marts', function () {
    $tenant = Tenant::factory()->create();

    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'month' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 10,
            'gross_amount' => 100,
            'ideal_food_cost' => 32,
            'gross_profit' => 68,
            'gross_margin_pct' => 0.68,
            'refreshed_at' => now(),
        ],
        [
            'month' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 5,
            'gross_amount' => 50,
            'ideal_food_cost' => 10,
            'gross_profit' => 40,
            'gross_margin_pct' => 0.80,
            'refreshed_at' => now(),
        ],
    ]);

    MonthlyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        'month' => '2026-05-01',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'food_cost' => 60,
        'ideal_food_cost' => 50,
        'refreshed_at' => now(),
    ]);

    MonthlySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        'month' => '2026-05-01',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'channel' => 'dine-in',
        'order_type' => 'regular',
        'gross_sales' => 150,
        'amount_collected' => 150,
        'total_orders' => 2,
        'net_sales' => 150,
        'avg_order_value' => 75,
        'total_discounts' => 0,
        'service_charge_amount' => 0,
        'tax_amount' => 0,
        'refreshed_at' => now(),
    ]);

    $summary = app(MenuOverviewQuery::class)->summary(may2026DashboardFilters($tenant->id));

    expect($summary['recipeFoodCost'])->toBe(42.0)
        ->and($summary['idealFoodCost'])->toBe(42.0)
        ->and($summary['grossProfit'])->toBe(108.0)
        ->and($summary['grossMarginPct'])->toBe(72.0)
        ->and($summary['recipeFoodCostPct'])->toBe(28.0)
        ->and($summary['idealFoodCostPct'])->toBe(28.0)
        ->and($summary['trends']['grossProfit']['previousValue'])->toBe(0.0)
        ->and($summary['trends']['grossSales']['previousValue'])->toBe(0.0)
        ->and($summary['trends']['recipeFoodCostPct']['previousValue'])->toBe(0.0);
});

test('summary returns zero food cost percentages when there is no gross sales', function () {
    $summary = app(MenuOverviewQuery::class)->summary(new DashboardFilters(tenantId: Tenant::factory()->create()->id));

    expect($summary['recipeFoodCost'])->toBe(0.0)
        ->and($summary['idealFoodCost'])->toBe(0.0)
        ->and($summary['grossProfit'])->toBe(0.0)
        ->and($summary['grossMarginPct'])->toBe(0.0)
        ->and($summary['recipeFoodCostPct'])->toBe(0.0)
        ->and($summary['idealFoodCostPct'])->toBe(0.0)
        ->and($summary['trends']['grossProfit']['previousValue'])->toBe(0.0)
        ->and($summary['trends']['grossSales']['previousValue'])->toBe(0.0)
        ->and($summary['trends']['recipeFoodCostPct']['previousValue'])->toBe(0.0);
});

test('dailyGrossProfit returns monthly day-keyed outlet gross profit series', function () {
    $tenant = Tenant::factory()->create();

    DailySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'channel' => 'dine-in',
            'order_type' => 'regular',
            'gross_sales' => 100,
            'amount_collected' => 100,
            'total_orders' => 1,
            'net_sales' => 100,
            'avg_order_value' => 100,
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'channel' => 'dine-in',
            'order_type' => 'regular',
            'gross_sales' => 150,
            'amount_collected' => 150,
            'total_orders' => 2,
            'net_sales' => 150,
            'avg_order_value' => 75,
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
    ]);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 10,
            'gross_amount' => 100,
            'ideal_food_cost' => 28,
            'gross_profit' => 72,
            'gross_margin_pct' => 0.72,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 5,
            'gross_amount' => 50,
            'ideal_food_cost' => 35,
            'gross_profit' => 15,
            'gross_margin_pct' => 0.30,
            'refreshed_at' => now(),
        ],
    ]);

    DailyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'food_cost' => 30,
            'ideal_food_cost' => 28,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'food_cost' => 40,
            'ideal_food_cost' => 35,
            'refreshed_at' => now(),
        ],
    ]);

    $series = app(MenuOverviewQuery::class)->dailyGrossProfit(may2026DashboardFilters($tenant->id));

    expect($series)->toBe([
        '1' => 72.0,
        '2' => 0.0,
        '3' => 115.0,
    ]);
});

test('dailyGrossProfit returns empty series when there is no data', function () {
    $series = app(MenuOverviewQuery::class)->dailyGrossProfit(new DashboardFilters(tenantId: Tenant::factory()->create()->id));

    expect($series)->toBe([]);
});

test('dailyFoodCostPct returns monthly day-keyed ideal food cost percentage series', function () {
    $tenant = Tenant::factory()->create();

    DailySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'channel' => 'dine-in',
            'order_type' => 'regular',
            'gross_sales' => 100,
            'amount_collected' => 100,
            'total_orders' => 1,
            'net_sales' => 100,
            'avg_order_value' => 100,
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'channel' => 'dine-in',
            'order_type' => 'regular',
            'gross_sales' => 150,
            'amount_collected' => 150,
            'total_orders' => 2,
            'net_sales' => 150,
            'avg_order_value' => 75,
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
    ]);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 10,
            'gross_amount' => 100,
            'ideal_food_cost' => 28,
            'gross_profit' => 72,
            'gross_margin_pct' => 0.72,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 5,
            'gross_amount' => 50,
            'ideal_food_cost' => 35,
            'gross_profit' => 15,
            'gross_margin_pct' => 0.30,
            'refreshed_at' => now(),
        ],
    ]);

    $series = app(MenuOverviewQuery::class)->dailyFoodCostPct(may2026DashboardFilters($tenant->id));

    expect($series)->toBe([
        '1' => 28.0,
        '2' => 0.0,
        '3' => 23.33,
    ]);
});

test('dailyGrossSales returns monthly day-keyed menu gross series', function () {
    $tenant = Tenant::factory()->create();

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 10,
            'gross_amount' => 100,
            'ideal_food_cost' => 0,
            'gross_profit' => 100,
            'gross_margin_pct' => 100,
            'ideal_cost_complete' => true,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-03',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 5,
            'gross_amount' => 50,
            'ideal_food_cost' => 0,
            'gross_profit' => 50,
            'gross_margin_pct' => 100,
            'ideal_cost_complete' => true,
            'refreshed_at' => now(),
        ],
    ]);

    $series = app(MenuOverviewQuery::class)->dailyGrossSales(may2026DashboardFilters($tenant->id));

    expect($series)->toBe([
        '1' => 100.0,
        '2' => 0.0,
        '3' => 50.0,
    ]);
});

test('dailyGrossSales returns empty series when there is no data', function () {
    $series = app(MenuOverviewQuery::class)->dailyGrossSales(new DashboardFilters(tenantId: Tenant::factory()->create()->id));

    expect($series)->toBe([]);
});

test('rankings order by gross, quantity and margin independently', function () {
    $tenant = Tenant::factory()->create();

    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'month' => '2026-05-01', 'tenant_id' => $tenant->id, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
            'product_id' => 'product-a', 'product_name' => 'Nasi Lemak', 'category_name' => 'Rice',
            'quantity' => 10, 'gross_amount' => 100, 'ideal_food_cost' => 20, 'gross_profit' => 80, 'gross_margin_pct' => 80,
            'ideal_cost_complete' => true, 'refreshed_at' => now(),
        ],
        [
            'month' => '2026-05-01', 'tenant_id' => $tenant->id, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
            'product_id' => 'product-b', 'product_name' => 'Teh Tarik', 'category_name' => 'Drinks',
            'quantity' => 20, 'gross_amount' => 50, 'ideal_food_cost' => 40, 'gross_profit' => 10, 'gross_margin_pct' => 20,
            'ideal_cost_complete' => true, 'refreshed_at' => now(),
        ],
    ]);

    $filters = may2026DashboardFilters($tenant->id);
    $menu = app(MenuOverviewQuery::class);

    $byGross = $menu->topItemsByGross($filters, 5);
    expect($byGross[0]['name'])->toBe('Nasi Lemak')
        ->and($byGross[0]['rank'])->toBe(1)
        ->and($byGross[0]['marginPct'])->toBe(80.0)
        ->and($byGross[1]['name'])->toBe('Teh Tarik');

    $byQuantity = $menu->topItemsByQuantity($filters, 10);
    expect($byQuantity[0]['name'])->toBe('Teh Tarik')
        ->and($byQuantity[0]['quantity'])->toBe(20)
        ->and($byQuantity[1]['name'])->toBe('Nasi Lemak');

    $lowestMargin = $menu->lowestMarginItems($filters, 5);
    expect($lowestMargin[0]['name'])->toBe('Teh Tarik')
        ->and($lowestMargin[0]['marginPct'])->toBe(20.0)
        ->and($lowestMargin[1]['name'])->toBe('Nasi Lemak');
});

test('newItemPerformance ranks by gross and carries first-sale age', function () {
    $tenant = Tenant::factory()->create();

    MonthlyNewItemPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'month' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-new-a',
            'product_name' => 'Matcha Latte',
            'category_name' => 'Drinks',
            'first_sale_date' => '2026-05-05',
            'quantity' => 30,
            'gross_amount' => 300,
            'ideal_food_cost' => 60,
            'gross_profit' => 240,
            'gross_margin_pct' => 0.8,
            'refreshed_at' => now(),
        ],
        [
            'month' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-new-b',
            'product_name' => 'Choco Muffin',
            'category_name' => 'Bakery',
            'first_sale_date' => '2026-05-10',
            'quantity' => 10,
            'gross_amount' => 80,
            'ideal_food_cost' => 20,
            'gross_profit' => 60,
            'gross_margin_pct' => 0.75,
            'refreshed_at' => now(),
        ],
    ]);

    $items = app(MenuOverviewQuery::class)->newItemPerformance(may2026DashboardFilters($tenant->id), 5);

    expect($items)->toHaveCount(2)
        ->and($items[0]['rank'])->toBe(1)
        ->and($items[0]['name'])->toBe('Matcha Latte')
        ->and($items[0]['gross'])->toBe(300.0)
        ->and($items[0]['firstSaleDate'])->toBe('2026-05-05')
        ->and($items[0]['daysSinceFirstSale'])->toBe(26)
        ->and($items[1]['name'])->toBe('Choco Muffin')
        ->and($items[1]['daysSinceFirstSale'])->toBe(21);
});

test('salesMixTrend returns empty mix when there is no daily menu data', function () {
    $mix = app(MenuOverviewQuery::class)->salesMixTrend(may2026DashboardFilters(Tenant::factory()->create()->id));

    expect($mix)->toBe(['series' => [], 'points' => []]);
});

test('salesMixTrend ignores monthly menu rows and reads daily mart only', function () {
    $tenant = Tenant::factory()->create();

    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'month' => '2026-05-01',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 10,
            'gross_amount' => 100,
            'ideal_food_cost' => 0,
            'gross_profit' => 100,
            'gross_margin_pct' => 100,
            'refreshed_at' => now(),
        ],
    ]);

    $mix = app(MenuOverviewQuery::class)->salesMixTrend(may2026DashboardFilters($tenant->id));

    expect($mix)->toBe(['series' => [], 'points' => []]);
});

test('salesMixTrend shares top categories across days without an Other series when there are four or fewer', function () {
    $tenant = Tenant::factory()->create();

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        dailyMenuRow($tenant->id, '2026-05-01', 'product-a', 'Nasi Lemak', 'Rice', 100),
        dailyMenuRow($tenant->id, '2026-05-02', 'product-b', 'Teh Tarik', 'Drinks', 50),
    ]);

    $mix = app(MenuOverviewQuery::class)->salesMixTrend(may2026DashboardFilters($tenant->id));

    expect($mix['series'])->toHaveCount(2)
        ->and($mix['series'][0]['key'])->toBe('cat-0')
        ->and($mix['series'][0]['label'])->toBe('Rice')
        ->and($mix['series'][0]['gross'])->toBe(100.0)
        ->and($mix['series'][1]['label'])->toBe('Drinks')
        ->and($mix['series'][1]['gross'])->toBe(50.0)
        ->and(collect($mix['series'])->pluck('label'))->not->toContain('Other');

    expect($mix['points'])->toHaveCount(2)
        ->and($mix['points'][0]['label'])->toBe('1 May')
        ->and($mix['points'][0]['values']['cat-0'])->toBe(1.0)
        ->and($mix['points'][0]['values']['cat-1'])->toBe(0.0)
        ->and($mix['points'][1]['label'])->toBe('2 May')
        ->and($mix['points'][1]['values']['cat-0'])->toBe(0.0)
        ->and($mix['points'][1]['values']['cat-1'])->toBe(1.0);
});

test('salesMixTrend rolls categories after the top four by gross into Other', function () {
    $tenant = Tenant::factory()->create();

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        dailyMenuRow($tenant->id, '2026-05-01', 'product-a', 'Nasi Lemak', 'Rice', 100),
        dailyMenuRow($tenant->id, '2026-05-02', 'product-b', 'Teh Tarik', 'Drinks', 80),
        dailyMenuRow($tenant->id, '2026-05-02', 'product-c', 'Fries', 'Sides', 60),
        dailyMenuRow($tenant->id, '2026-05-02', 'product-d', 'Cake', 'Dessert', 40),
        dailyMenuRow($tenant->id, '2026-05-01', 'product-e', 'Tee', 'Merch', 10),
    ]);

    $mix = app(MenuOverviewQuery::class)->salesMixTrend(may2026DashboardFilters($tenant->id));

    expect($mix['series'])->toHaveCount(5)
        ->and(collect($mix['series'])->pluck('label')->all())->toBe([
            'Rice',
            'Drinks',
            'Sides',
            'Dessert',
            'Other',
        ])
        ->and($mix['series'][4]['key'])->toBe('other')
        ->and($mix['series'][0]['gross'])->toBe(100.0)
        ->and($mix['series'][1]['gross'])->toBe(80.0)
        ->and($mix['series'][2]['gross'])->toBe(60.0)
        ->and($mix['series'][3]['gross'])->toBe(40.0)
        ->and($mix['series'][4]['gross'])->toBe(10.0);

    // Day 1: Rice 100 + Merch 10. Day 2: Drinks/Sides/Dessert only.
    expect($mix['points'][0]['values']['cat-0'])->toBe(100 / 110)
        ->and($mix['points'][0]['values']['other'])->toBe(10 / 110)
        ->and($mix['points'][1]['values']['cat-1'])->toBe(80 / 180)
        ->and($mix['points'][1]['values']['cat-2'])->toBe(60 / 180)
        ->and($mix['points'][1]['values']['cat-3'])->toBe(40 / 180)
        ->and($mix['points'][1]['values']['other'])->toBe(0.0);
});

test('salesMixTrend groups by item class instead of category when the mart has mapped classes', function () {
    $tenant = Tenant::factory()->create();

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        dailyMenuRow($tenant->id, '2026-05-01', 'bur-001', 'Classic Beef Burger', 'Burgers', 80, 'Food'),
        dailyMenuRow($tenant->id, '2026-05-01', 'drk-001', 'Americano', 'Coffee', 20, 'Beverage'),
        dailyMenuRow($tenant->id, '2026-05-02', 'des-001', 'Cheesecake', 'Cakes', 10, 'Dessert'),
        dailyMenuRow($tenant->id, '2026-05-02', 'unknown', 'Mystery Item', 'Misc', 10, null),
    ]);

    $mix = app(MenuOverviewQuery::class)->salesMixTrend(may2026DashboardFilters($tenant->id));

    expect(collect($mix['series'])->pluck('label')->all())->toBe([
        'Food',
        'Beverage',
        'Dessert',
        'Other',
    ])
        ->and($mix['series'][0]['gross'])->toBe(80.0)
        ->and($mix['series'][1]['gross'])->toBe(20.0)
        ->and($mix['series'][2]['gross'])->toBe(10.0)
        ->and($mix['series'][3]['gross'])->toBe(10.0);

    expect($mix['points'][0]['values']['food'])->toBe(0.8)
        ->and($mix['points'][0]['values']['beverage'])->toBe(0.2)
        ->and($mix['points'][0]['values']['dessert'])->toBe(0.0)
        ->and($mix['points'][0]['values']['other'])->toBe(0.0)
        ->and($mix['points'][1]['values']['dessert'])->toBe(0.5)
        ->and($mix['points'][1]['values']['other'])->toBe(0.5);
});

/**
 * @return array<string, mixed>
 */
function dailyMenuRow(
    int $tenantId,
    string $date,
    string $productId,
    string $productName,
    string $category,
    float|int $gross,
    ?string $itemClass = null,
): array {
    return [
        'business_date' => $date,
        'tenant_id' => $tenantId,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => $productId,
        'product_name' => $productName,
        'category_name' => $category,
        'item_class' => $itemClass,
        'quantity' => 1,
        'gross_amount' => $gross,
        'ideal_food_cost' => 0,
        'gross_profit' => $gross,
        'gross_margin_pct' => 100,
        'ideal_cost_complete' => true,
        'refreshed_at' => now(),
    ];
}

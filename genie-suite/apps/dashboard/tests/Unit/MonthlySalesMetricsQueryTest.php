<?php

use App\Data\Shared\TrendInterval;
use App\Models\Marts\DailyFoodCostByOutlet;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('summary aggregates monthly sales across outlets', function () {
    $tenant = Tenant::factory()->create();

    seedMonthlySalesRows($tenant->id, [
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'gross_sales' => 100,
            'amount_collected' => 100,
            'total_orders' => 1,
            'net_sales' => 100,
            'total_discounts' => 0,
        ],
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-b',
            'outlet_name' => 'Outlet B',
            'gross_sales' => 200,
            'amount_collected' => 200,
            'total_orders' => 1,
            'net_sales' => 200,
            'total_discounts' => 10,
        ],
    ]);

    $summary = app(SalesMetricsQuery::class)->summary(may2026DashboardFilters($tenant->id));

    expect($summary->gross)->toBe(300.0)
        ->and($summary->collected)->toBe(300.0)
        ->and($summary->net)->toBe(300.0)
        ->and($summary->orders)->toBe(2)
        ->and($summary->discounts)->toBe(10.0)
        ->and($summary->aov)->toBe(150.0);
});

test('summary sums a month still open, which holds a batch row and a speed row per outlet', function () {
    $tenant = Tenant::factory()->create();

    // The serving view: the batch mart's month row, built through the
    // Watermark, and the speed layer's row for the Open Days after it.
    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'gross_sales' => 900, 'amount_collected' => 900, 'total_orders' => 9, 'net_sales' => 900, 'total_discounts' => 0],
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'gross_sales' => 100, 'amount_collected' => 100, 'total_orders' => 1, 'net_sales' => 100, 'total_discounts' => 0],
    ]);

    $summary = app(SalesMetricsQuery::class)->summary(may2026DashboardFilters($tenant->id));

    expect($summary->net)->toBe(1000.0)
        ->and($summary->orders)->toBe(10)
        ->and($summary->aov)->toBe(100.0);
});

test('summary returns zero aov when there are no orders', function () {
    $summary = app(SalesMetricsQuery::class)->summary(new DashboardFilters(tenantId: Tenant::factory()->create()->id));

    expect($summary->orders)->toBe(0)
        ->and($summary->aov)->toBe(0.0)
        ->and($summary->gross)->toBe(0.0);
});

test('outletPerformance ranks outlets by year over year net sales growth', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2025-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 100],
        ['business_date' => '2026-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 150],
        ['business_date' => '2026-05-17', 'outlet_id' => 'outlet-c', 'outlet_name' => 'Outlet C', 'net_sales' => 300],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
        ['source_outlet_id' => 'outlet-c', 'outlet_name' => 'Outlet C'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026YoYDashboardFilters($tenant->id));

    expect($summary['topPerformers'][0]['name'])->toBe('Outlet A')
        ->and($summary['topPerformers'][0]['growth'])->toBe(100.0)
        ->and($summary['topPerformers'][0]['id'])->toBe('outlet-a')
        ->and($summary['lowPerformers'][0]['name'])->toBe('Outlet B')
        ->and($summary['lowPerformers'][0]['growth'])->toBe(50.0)
        ->and($summary['outlets'])->toHaveCount(3)
        ->and($summary['outlets'][0]['id'])->toBe('outlet-c')
        ->and($summary['outlets'][0]['growth'])->toBeNull()
        ->and(collect($summary['outlets'])->firstWhere('id', 'outlet-a')['growth'])->toBe(100.0)
        ->and($summary['sameStoreGrowth'])->toBe(75.0)
        // Each day against its own, where the year before sold: A on the 15th, B on the 16th.
        ->and($summary['sameStoreGrowthSparkline'])->toBe([100.0, 50.0]);
});

test('outletPerformance includes current-period outlets without prior-year sales and attaches margin', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200, 'gross_sales' => 200],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 100, 'gross_sales' => 100],
    ]);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 1,
            'gross_amount' => 200,
            'ideal_food_cost' => 40,
            'gross_profit' => 160,
            'gross_margin_pct' => 80,
            'ideal_cost_complete' => true,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-b',
            'outlet_name' => 'Outlet B',
            'product_id' => 'product-b',
            'product_name' => 'Teh Tarik',
            'category_name' => 'Drinks',
            'quantity' => 1,
            'gross_amount' => 100,
            'ideal_food_cost' => 35,
            'gross_profit' => 65,
            'gross_margin_pct' => 65,
            'ideal_cost_complete' => true,
            'refreshed_at' => now(),
        ],
    ]);

    DailyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'food_cost' => 60,
            'ideal_food_cost' => 55,
            'refreshed_at' => now(),
        ],
        [
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-b',
            'outlet_name' => 'Outlet B',
            'food_cost' => 40,
            'ideal_food_cost' => 35,
            'refreshed_at' => now(),
        ],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026DashboardFilters($tenant->id));
    $byId = collect($summary['outlets'])->keyBy('id');

    expect($summary['outlets'])->toHaveCount(2)
        ->and($summary['topPerformers'])->toBe([])
        ->and($summary['brandMarginPct'])->toEqualWithDelta(75.0, 0.0001)
        ->and($byId->get('outlet-a'))
        ->marginPct->toBe(80.0)
        ->recipeFoodCostPct->toBe(20.0)
        ->growth->toBeNull()
        ->and($byId->get('outlet-b'))
        ->marginPct->toBe(65.0)
        ->recipeFoodCostPct->toBe(35.0);
});

test('outletPerformance attaches gross margin from menu ideal food cost when inventory food cost is empty', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200, 'gross_sales' => 200],
    ]);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        [
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 1,
            'gross_amount' => 200,
            'ideal_food_cost' => 50,
            'gross_profit' => 150,
            'gross_margin_pct' => 75,
            'ideal_cost_complete' => true,
            'refreshed_at' => now(),
        ],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026DashboardFilters($tenant->id));

    expect($summary['brandMarginPct'])->toBe(75.0)
        ->and($summary['outlets'][0]['marginPct'])->toBe(75.0)
        ->and($summary['outlets'][0]['recipeFoodCostPct'])->toBe(25.0);
});

test('outletPerformance compares sameStoreGrowth using mtd when month is in progress', function () {
    $tenant = Tenant::factory()->create();

    $rows = [];
    foreach (range(1, 14) as $day) {
        $rows[] = [
            'business_date' => sprintf('2025-07-%02d', $day),
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'net_sales' => 100,
        ];
        $rows[] = [
            'business_date' => sprintf('2026-07-%02d', $day),
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'net_sales' => 100,
        ];
    }
    $rows[] = [
        'business_date' => '2025-07-31',
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'net_sales' => 1700,
    ];

    seedDailySalesRows($tenant->id, $rows);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(
        tenantId: $tenant->id,
        period: 'monthly',
        startDate: '2026-07-01',
        endDate: '2026-07-31',
        compareStartDate: '2025-07-01',
        compareEndDate: '2025-07-31',
    ));

    expect($summary['sameStoreGrowth'])->toBe(0.0)
        ->and($summary['sameStoreGrowthSparkline'][13])->toBe(0.0)
        ->and($summary['sameStoreGrowth'])->toBe($summary['sameStoreGrowthSparkline'][13]);
});

test('outletPerformance excludes immature stores from SSSG but keeps them on the card', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2025-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 100],
        ['business_date' => '2026-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 150],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'start_operation_date' => '2020-01-01'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'start_operation_date' => '2025-10-01'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026YoYDashboardFilters($tenant->id));

    expect($summary['sameStoreGrowth'])->toBe(100.0)
        ->and($summary['sameStoreEligibleOutletCount'])->toBe(1)
        ->and($summary['sameStoreComparableOutletCount'])->toBe(1)
        ->and($summary['outlets'])->toHaveCount(2)
        ->and($summary['topPerformers'])->toHaveCount(2)
        ->and($summary['topPerformers'][0]['name'])->toBe('Outlet A')
        ->and($summary['topPerformers'][1]['name'])->toBe('Outlet B');
});

test('outletPerformance has no same-store growth when eligible outlets sold nothing in the comparison', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'start_operation_date' => '2020-01-01'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026YoYDashboardFilters($tenant->id));

    expect($summary['sameStoreEligibleOutletCount'])->toBe(1)
        ->and($summary['sameStoreComparableOutletCount'])->toBe(0)
        ->and($summary['sameStoreGrowth'])->toBeNull();
});

test('outletPerformance counts null start_operation_date outlets as same-store eligible', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    warehouseConnection()
        ->table('core.dim_outlets')
        ->where('tenant_id', $tenant->id)
        ->where('source_outlet_id', 'outlet-a')
        ->update(['start_operation_date' => null]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026YoYDashboardFilters($tenant->id));

    expect($summary['sameStoreEligibleOutletCount'])->toBe(1)
        ->and($summary['sameStoreGrowth'])->toBe(100.0);
});

test('outletPerformance excludes stopped stores from SSSG but keeps them on the card', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2025-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 100],
        ['business_date' => '2026-05-16', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 150],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'start_operation_date' => '2020-01-01'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'start_operation_date' => '2020-01-01', 'stop_operation_date' => '2026-05-15'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026YoYDashboardFilters($tenant->id));

    expect($summary['sameStoreGrowth'])->toBe(100.0)
        ->and($summary['outlets'])->toHaveCount(2)
        ->and($summary['topPerformers'])->toHaveCount(2)
        ->and($summary['topPerformers'][0]['name'])->toBe('Outlet A')
        ->and($summary['topPerformers'][1]['name'])->toBe('Outlet B');
});

test('outletPerformance has no growth when no comparable outlets exist', function () {
    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(tenantId: Tenant::factory()->create()->id));

    expect($summary['sameStoreGrowth'])->toBeNull()
        ->and($summary['sameStoreComparableOutletCount'])->toBe(0)
        ->and($summary['outlets'])->toBe([])
        ->and($summary['topPerformers'])->toBe([])
        ->and($summary['lowPerformers'])->toBe([]);
});

test('outletPerformance ranks outlets by week over year net sales growth', function () {
    $tenant = Tenant::factory()->create();

    // 52 weeks back, Monday against Monday, as same-store growth's year before runs.
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-01-13', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-01-12', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2025-01-13', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 100],
        ['business_date' => '2026-01-12', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'net_sales' => 150],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(
        tenantId: $tenant->id,
        period: 'weekly',
        startDate: '2026-01-12',
        endDate: '2026-01-18',
        compareStartDate: '2025-01-13',
        compareEndDate: '2025-01-19',
    ));

    expect($summary['topPerformers'][0]['name'])->toBe('Outlet A')
        ->and($summary['topPerformers'][0]['growth'])->toBe(100.0)
        ->and($summary['lowPerformers'][0]['name'])->toBe('Outlet B')
        ->and($summary['lowPerformers'][0]['growth'])->toBe(50.0)
        ->and($summary['sameStoreGrowth'])->toBe(75.0)
        ->and($summary['sameStoreGrowthSparkline'])->toBe([75.0]);
});

test('outletPerformance builds a sameStoreGrowth sparkline for a custom range, each day against the comparison\'s', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-08-10', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 900],
        ['business_date' => '2026-08-02', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-08-03', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-08-09', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2026-08-10', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(
        tenantId: $tenant->id,
        period: 'custom',
        startDate: '2026-08-09',
        endDate: '2026-08-10',
        compareStartDate: '2026-08-02',
        compareEndDate: '2026-08-03',
    ));

    // 300 against 200, not the year before's: 200 against 100, then 100 against 100.
    expect($summary['sameStoreGrowth'])->toBe(50.0)
        ->and($summary['sameStoreGrowthSparkline'])->toBe([100.0, 0.0])
        ->and($summary['sameStoreNet']->series)->toBe([200.0, 100.0])
        ->and($summary['sameStoreNet']->previousSeries)->toBe([100.0, 100.0]);
});

test('outletPerformance draws a single day\'s sameStoreGrowth by the hour, each hour against the comparison\'s', function () {
    $tenant = Tenant::factory()->create();

    // Monday 10 Aug 2026 against Monday 3 Aug.
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-08-03', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 150],
        ['business_date' => '2026-08-10', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 150],
    ]);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-08-03', 'hour' => 10, 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2026-08-03', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
        ['business_date' => '2026-08-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2026-08-10', 'hour' => 12, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);
    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(
        tenantId: $tenant->id,
        period: 'daily',
        startDate: '2026-08-10',
        endDate: '2026-08-10',
        compareStartDate: '2026-08-03',
        compareEndDate: '2026-08-03',
    ));

    expect($summary['sameStoreGrowthInterval'])->toBe(TrendInterval::Hour)
        ->and($summary['sameStoreNet']->series)->toHaveCount(24)
        ->and($summary['sameStoreNet']->series[12])->toBe(50.0)
        // 10am 100 against 100, 11am nothing against 50; noon has nothing to go against.
        ->and($summary['sameStoreGrowthSparkline'])->toBe([0.0, -100.0])
        ->and($summary['sameStoreGrowth'])->toBe(0.0);
});

test('outletPerformance runs sameStoreGrowth against the comparison, as growth, not a year before', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-04-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 200],
        ['business_date' => '2025-05-15', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 50],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A'],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026DashboardFilters($tenant->id));

    expect($summary['sameStoreGrowth'])->toBe(100.0)
        ->and($summary['topPerformers'][0]['growth'])->toBe(100.0)
        ->and($summary['outlets'][0]['comparedNet'])->toBe(100.0);
});

test('outletPerformance attaches warehouse coordinates to map outlets', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => '110008', 'outlet_name' => 'KLCC', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => '110008', 'outlet_name' => 'KLCC', 'net_sales' => 200],
        ['business_date' => '2025-05-15', 'outlet_id' => '110009', 'outlet_name' => 'Unmapped', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => '110009', 'outlet_name' => 'Unmapped', 'net_sales' => 150],
    ]);

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => '110008', 'outlet_name' => 'KLCC', 'region_name' => 'Central'],
        ['source_outlet_id' => '110009', 'outlet_name' => 'Unmapped', 'region_name' => 'Central'],
    ]);
    seedDimOutletGeo($tenant->id, [
        [
            'source_outlet_id' => '110008',
            'latitude' => 3.158000,
            'longitude' => 101.712000,
            'geo_precision' => 'postcode',
            'map_pane' => 'peninsular',
            'state_code' => 'KUL',
        ],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026DashboardFilters($tenant->id));
    $byId = collect($summary['outlets'])->keyBy('id');

    expect($byId->get('110008'))
        ->latitude->toBe(3.158)
        ->longitude->toBe(101.712)
        ->geoPrecision->toBe('postcode')
        ->pane->toBe('peninsular')
        ->and($byId->get('110009'))
        ->latitude->toBeNull()
        ->longitude->toBeNull()
        ->geoPrecision->toBeNull()
        ->pane->toBeNull();
});

test('outletPerformance uses region_name for the region column and ignores override_region', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-05-15', 'outlet_id' => '110008', 'outlet_name' => 'KLCC', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => '110008', 'outlet_name' => 'KLCC', 'net_sales' => 200],
        ['business_date' => '2025-05-15', 'outlet_id' => '110009', 'outlet_name' => 'Unmapped', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => '110009', 'outlet_name' => 'Unmapped', 'net_sales' => 150],
        ['business_date' => '2025-05-15', 'outlet_id' => '110010', 'outlet_name' => 'No Region', 'net_sales' => 100],
        ['business_date' => '2026-05-15', 'outlet_id' => '110010', 'outlet_name' => 'No Region', 'net_sales' => 150],
    ]);

    seedDimOutlets($tenant->id, [
        [
            'source_outlet_id' => '110008',
            'outlet_name' => 'KLCC',
            'region_name' => 'Central',
            'override_region' => 'Klang Valley',
        ],
        [
            'source_outlet_id' => '110009',
            'outlet_name' => 'Unmapped',
            'region_name' => 'South',
            'override_region' => null,
        ],
        [
            'source_outlet_id' => '110010',
            'outlet_name' => 'No Region',
            'region_name' => null,
            'override_region' => 'SELANGOR',
        ],
    ]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(may2026DashboardFilters($tenant->id));
    $byId = collect($summary['outlets'])->keyBy('id');

    expect($byId->get('110008'))
        ->region->toBe('Central')
        ->and($byId->get('110009'))
        ->region->toBe('South')
        ->and($byId->get('110010'))
        ->region->toBeNull();
});

test('summary compares a month with weeks back on its compare dates, not a whole month', function () {
    $tenant = Tenant::factory()->create();

    // October by Day of Week: 27 Aug – 26 Sep, read from the daily mart.
    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-10-01', 'outlet_id' => 'outlet-a', 'net_sales' => 900, 'total_orders' => 9],
        ['month' => '2026-08-01', 'outlet_id' => 'outlet-a', 'net_sales' => 5000, 'total_orders' => 50],
    ]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-08-26', 'outlet_id' => 'outlet-a', 'net_sales' => 70],
        ['business_date' => '2026-08-27', 'outlet_id' => 'outlet-a', 'net_sales' => 200],
        ['business_date' => '2026-09-26', 'outlet_id' => 'outlet-a', 'net_sales' => 400],
        ['business_date' => '2026-09-27', 'outlet_id' => 'outlet-a', 'net_sales' => 80],
    ]);

    $summary = app(SalesMetricsQuery::class)->summary(new DashboardFilters(
        period: 'monthly',
        startDate: '2026-10-01',
        endDate: '2026-10-31',
        compareStartDate: '2026-08-27',
        compareEndDate: '2026-09-26',
        tenantId: $tenant->id,
        align: DashboardFilters::ALIGN_WEEKDAY,
    ));

    expect($summary->net)->toBe(900.0)
        ->and($summary->trends['net']['previousValue'])->toBe(600.0);
});

test('outletPerformance cuts a month with weeks back by the same number of days', function () {
    $tenant = Tenant::factory()->create();

    // October's sales run to the 30th: one day short, so 27 Aug – 26 Sep
    // stops on the 25th.
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-10-01', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-10-30', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 100],
        ['business_date' => '2026-08-27', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 50],
        ['business_date' => '2026-09-25', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 50],
        ['business_date' => '2026-09-26', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'net_sales' => 1000],
    ]);
    seedDimOutlets($tenant->id, [['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A']]);

    $summary = app(SalesMetricsQuery::class)->outletPerformance(new DashboardFilters(
        period: 'monthly',
        startDate: '2026-10-01',
        endDate: '2026-10-31',
        compareStartDate: '2026-08-27',
        compareEndDate: '2026-09-26',
        tenantId: $tenant->id,
        align: DashboardFilters::ALIGN_WEEKDAY,
    ));

    expect(collect($summary['outlets'])->firstWhere('id', 'outlet-a')['growth'])->toBe(100.0);
});

<?php

/**
 * Characterization tests for the Laravel mart-access layer, written BEFORE the
 * MartQuery/Grain/MartScope refactor (see docs plan: "Deepen the Laravel
 * mart-access layer"). These pin today's actual behaviour — including bugs —
 * so the refactor can be verified as zero-behaviour-change. Do not "fix" a
 * failing assertion here without first confirming it belongs to the deliberate
 * fix commits (commit 3: unguarded month predicate; commit 4: groupedFirst tie
 * unification / Menu food-cost channel bug).
 *
 * Tenant-isolation and DateWindow-primitive tests are added alongside the new
 * Mart enum in the refactor commit itself (they need the enum to exist).
 */

use App\Models\Marts\DailyFoodCostByOutlet;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Marts\MonthlyFoodCostByOutlet;
use App\Models\Marts\MonthlyMenuPerformance;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuOverviewQuery;
use App\Services\Sales\OrderCancellationsMetricsQuery;
use App\Services\Sales\SalesMetricsQuery;
use App\Services\Sales\SalesOutletPerformanceQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function weeklyFilters(int $tenantId): DashboardFilters
{
    return new DashboardFilters(
        period: 'weekly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        tenantId: $tenantId,
    );
}

// ---------------------------------------------------------------------------
// Item 3 (★★): daily-vs-monthly routing with contradictory data.
//
// Nothing before this test proves the hybrid query actually switches tables —
// existing tests only ever seed one mart at a time, so a router that always
// read the monthly mart would still pass every existing assertion.
// ---------------------------------------------------------------------------

test('SalesMetricsQuery::summary reads the monthly mart under a monthly period and the daily mart otherwise', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 1],
    ]);
    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 999, 'total_orders' => 1],
    ]);

    $monthly = app(SalesMetricsQuery::class)->summary(may2026DashboardFilters($tenant->id));
    $weekly = app(SalesMetricsQuery::class)->summary(weeklyFilters($tenant->id));

    expect($monthly->net)->toBe(999.0)
        ->and($weekly->net)->toBe(100.0);
});

test('MenuOverviewQuery::summary grossSales reads the monthly mart under a monthly period and the daily mart otherwise', function () {
    $tenant = Tenant::factory()->create();

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'business_date' => '2026-05-15',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => 'product-a',
        'product_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
        'quantity' => 1,
        'gross_amount' => 50,
        'ideal_food_cost' => 0,
        'gross_profit' => 50,
        'gross_margin_pct' => 100,
        'ideal_cost_complete' => true,
        'refreshed_at' => now(),
    ]);
    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'month' => '2026-05-01',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => 'product-a',
        'product_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
        'quantity' => 1,
        'gross_amount' => 950,
        'ideal_food_cost' => 0,
        'gross_profit' => 950,
        'gross_margin_pct' => 100,
        'ideal_cost_complete' => true,
        'refreshed_at' => now(),
    ]);

    $monthly = app(MenuOverviewQuery::class)->summary(may2026DashboardFilters($tenant->id));
    $weekly = app(MenuOverviewQuery::class)->summary(weeklyFilters($tenant->id));

    expect($monthly['grossSales'])->toBe(950.0)
        ->and($weekly['grossSales'])->toBe(50.0);
});

test('MenuOverviewQuery::summary food-cost branch reads the monthly food-cost/sales marts under a monthly period and the daily ones otherwise', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'gross_sales' => 100, 'total_orders' => 1],
    ]);
    seedMonthlySalesRows($tenant->id, [
        ['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1000, 'gross_sales' => 1000, 'total_orders' => 1],
    ]);
    DailyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        'business_date' => '2026-05-15',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'food_cost' => 20,
        'ideal_food_cost' => 20,
        'refreshed_at' => now(),
    ]);
    MonthlyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
        'month' => '2026-05-01',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'food_cost' => 300,
        'ideal_food_cost' => 300,
        'refreshed_at' => now(),
    ]);
    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'business_date' => '2026-05-15',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => 'product-a',
        'product_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
        'quantity' => 1,
        'gross_amount' => 100,
        'ideal_food_cost' => 20,
        'gross_profit' => 80,
        'gross_margin_pct' => 0.80,
        'refreshed_at' => now(),
    ]);
    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'month' => '2026-05-01',
        'tenant_id' => $tenant->id,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => 'product-a',
        'product_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
        'quantity' => 1,
        'gross_amount' => 1000,
        'ideal_food_cost' => 300,
        'gross_profit' => 700,
        'gross_margin_pct' => 0.70,
        'refreshed_at' => now(),
    ]);

    $monthly = app(MenuOverviewQuery::class)->summary(may2026DashboardFilters($tenant->id));
    $weekly = app(MenuOverviewQuery::class)->summary(weeklyFilters($tenant->id));

    // daily: 20 / 100 * 100 = 20%   monthly: 300 / 1000 * 100 = 30%
    expect($weekly['recipeFoodCostPct'])->toBe(20.0)
        ->and($monthly['recipeFoodCostPct'])->toBe(30.0)
        ->and($weekly['recipeFoodCost'])->toBe(20.0)
        ->and($monthly['recipeFoodCost'])->toBe(300.0);
});

// ---------------------------------------------------------------------------
// Item 4: the cancellations channel bug, now fixed. Mart::DailyCancellations
// used to be described without channel/order_type, so a rate divided every
// channel's cancellations by one channel's completed orders. The cancellation
// marts now carry channel and order_type, so both filters narrow them.
// ---------------------------------------------------------------------------

test('OrderCancellationsMetricsQuery follows the channel and order type filters', function () {
    $tenant = Tenant::factory()->create();

    seedDailyOrderCancellationsRows($tenant->id, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_type' => 'dinein', 'order_status' => 'voided', 'cancel_refund_amount' => 50, 'cancel_refund_orders' => 1],
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_type' => 'delivery', 'order_status' => 'voided', 'cancel_refund_amount' => 30, 'cancel_refund_orders' => 2],
    ]);

    $filtered = fn (array $channels, array $orderTypes) => new DashboardFilters(
        channels: $channels,
        orderTypes: $orderTypes,
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        tenantId: $tenant->id,
    );
    $query = app(OrderCancellationsMetricsQuery::class);

    expect($query->summary(may2026DashboardFilters($tenant->id), 0)['orders'])->toBe(3)
        ->and($query->summary($filtered(['grabfood'], []), 0)['orders'])->toBe(2)
        ->and($query->summary($filtered(['grabfood'], []), 0)['amount'])->toBe(30.0)
        ->and($query->summary($filtered([], ['dinein']), 0)['orders'])->toBe(1);
});

// ---------------------------------------------------------------------------
// Item 5: the Menu food-cost channel bug, now fixed. grossMarginPct /
// recipeFoodCostPct used to divide all-channel Ideal Food Cost by all-channel
// gross even under a channel filter, because the menu marts had no channel
// column. The menu marts now carry channel/order_type, so both sides follow
// the filter, matching SalesMetricsQuery's gross on the same page.
// ---------------------------------------------------------------------------

test('MenuOverviewQuery gross margin and food-cost percentages follow the channel filter', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'net_sales' => 100, 'gross_sales' => 100, 'total_orders' => 1],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'channel' => 'grab', 'net_sales' => 300, 'gross_sales' => 300, 'total_orders' => 3],
    ]);
    foreach (['store' => [100, 30], 'grab' => [300, 50]] as $channel => [$gross, $idealFoodCost]) {
        DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
            'business_date' => '2026-05-15',
            'tenant_id' => $tenant->id,
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            ...martDimensionColumns(['channel' => $channel]),
            'product_id' => 'product-a',
            'product_name' => 'Nasi Lemak',
            'category_name' => 'Rice',
            'quantity' => 1,
            'gross_amount' => $gross,
            'ideal_food_cost' => $idealFoodCost,
            'gross_profit' => $gross - $idealFoodCost,
            'gross_margin_pct' => ($gross - $idealFoodCost) / $gross,
            'refreshed_at' => now(),
        ]);
    }

    $filters = fn (array $channels) => new DashboardFilters(
        channels: $channels,
        period: 'weekly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        tenantId: $tenant->id,
    );

    $store = app(MenuOverviewQuery::class)->summary($filters(['store']));
    $all = app(MenuOverviewQuery::class)->summary($filters([]));

    expect(app(SalesMetricsQuery::class)->summary($filters(['store']))->gross)->toBe(100.0)
        // store only: 30 / 100 food cost, 70 / 100 margin.
        ->and($store['recipeFoodCostPct'])->toBe(30.0)
        ->and($store['grossProfit'])->toBe(70.0)
        ->and($store['grossMarginPct'])->toBe(70.0)
        // every channel: 80 / 400 food cost, 320 / 400 margin.
        ->and($all['recipeFoodCostPct'])->toBe(20.0)
        ->and($all['grossProfit'])->toBe(320.0)
        ->and($all['grossMarginPct'])->toBe(80.0);
});

// ---------------------------------------------------------------------------
// Item 8: MenuOverviewQuery::{salesByCategory,topItemsByGross,topItemsByQuantity,
// lowestMarginItems} used to have no unit test — only Feature-level ->has(...)
// shape checks. Now directly covered (ordering, limit, sharePct/marginPct maths)
// by MenuOverviewQueryTest.php and MenuCategoryQueryTest.php, added when
// MenuMetricsQuery was split by Tab (see ADR-017).
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Item 10 (partial): OrderCancellationsMetricsQuery::dailySummary's monthly
// day-keyed shape has no direct test today (only the summary()/positional
// shapes are covered elsewhere).
// ---------------------------------------------------------------------------

test('OrderCancellationsMetricsQuery::dailySummary returns a monthly day-keyed series', function () {
    $tenant = Tenant::factory()->create();

    seedDailyOrderCancellationsRows($tenant->id, [
        ['business_date' => '2026-05-01', 'outlet_id' => 'outlet-a', 'order_status' => 'voided', 'cancel_refund_amount' => 10, 'cancel_refund_orders' => 1],
        ['business_date' => '2026-05-03', 'outlet_id' => 'outlet-a', 'order_status' => 'refunded', 'cancel_refund_amount' => 20, 'cancel_refund_orders' => 2],
    ]);

    $series = app(OrderCancellationsMetricsQuery::class)->dailySummary(may2026DashboardFilters($tenant->id));

    expect($series['labels'])->toBe(['1', '2', '3'])
        ->and($series['amount'])->toBe(['1' => 10.0, '2' => 0.0, '3' => 20.0])
        ->and($series['orders'])->toBe(['1' => 1, '2' => 0, '3' => 2])
        ->and($series['voidedAndCancelledOrders'])->toBe(['1' => 1, '2' => 0, '3' => 0])
        ->and($series['refundedOrders'])->toBe(['1' => 0, '2' => 0, '3' => 2]);
});

// ---------------------------------------------------------------------------
// Item 11: SalesOutletPerformanceQuery's month-to-date truncation. Not
// explicitly pinned today — existing coverage only exercises full months.
// Seeds a partial current month (through day 17) plus the compare-period
// month and the same month a year before (what same-store growth runs
// against), each with obviously-wrong data past day 17, and asserts the
// truncation excludes it from the outlet's growth and sameStoreGrowth.
// ---------------------------------------------------------------------------

test('SalesOutletPerformanceQuery truncates both ranges to the last day with current-period data', function () {
    $tenant = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'start_operation_date' => '2020-01-01', 'stop_operation_date' => null],
    ]);

    $currentRows = [];
    for ($day = 1; $day <= 17; $day++) {
        $currentRows[] = [
            'business_date' => sprintf('2026-05-%02d', $day),
            'outlet_id' => 'outlet-a',
            'net_sales' => 10,
        ];
    }
    seedDailySalesRows($tenant->id, $currentRows);

    $previousRows = [];
    foreach (['2026-04' => 30, '2025-05' => 31] as $month => $days) {
        for ($day = 1; $day <= $days; $day++) {
            $previousRows[] = [
                'business_date' => sprintf('%s-%02d', $month, $day),
                'outlet_id' => 'outlet-a',
                // Days after 17 are obviously-wrong values that must NOT be included
                // once truncation is applied.
                'net_sales' => $day <= 17 ? 5 : 999,
            ];
        }
    }
    seedDailySalesRows($tenant->id, $previousRows);

    $filters = may2026DashboardFilters($tenant->id);
    $result = app(SalesOutletPerformanceQuery::class)->outletPerformance($filters);

    // current: 17 days * 10 = 170. previous (truncated to day 17): 17 days * 5 = 85.
    // (170 - 85) / 85 * 100 = 100.0 — if truncation were NOT applied, the previous
    // total would include 14 more days at 999 each and this would be wildly different.
    expect($result['sameStoreGrowth'])->toBe(100.0)
        ->and($result['outlets'][0]['growth'])->toBe(100.0);
});

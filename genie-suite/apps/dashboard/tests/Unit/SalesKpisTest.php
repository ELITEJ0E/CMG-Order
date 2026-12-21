<?php

use App\Data\Shared\TrendInterval;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesKpis;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function seedRecipeCost(int $tenantId, string $day, float $cost): void
{
    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => 'a',
        'outlet_name' => 'A',
        'product_id' => 'nasi',
        'product_name' => 'Nasi',
        'category_name' => 'Rice',
        'quantity' => 1,
        'gross_amount' => 0,
        'ideal_food_cost' => $cost,
        'gross_profit' => 0,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ]);
}

test('the trading measures carry the comparison and a daily series for each day of the period', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-08-09', 'outlet_id' => 'a', 'net_sales' => 300, 'gross_sales' => 400, 'total_orders' => 3],
        ['business_date' => '2026-08-15', 'outlet_id' => 'a', 'net_sales' => 100, 'gross_sales' => 100, 'total_orders' => 1],
        ['business_date' => '2026-08-02', 'outlet_id' => 'a', 'net_sales' => 200, 'gross_sales' => 250, 'total_orders' => 4],
    ]);
    seedRecipeCost($tenant->id, '2026-08-09', 150);
    seedRecipeCost($tenant->id, '2026-08-02', 50);

    $kpis = app(SalesKpis::class)->for(new DashboardFilters(
        period: 'custom',
        startDate: '2026-08-09',
        endDate: '2026-08-15',
        compareStartDate: '2026-08-02',
        compareEndDate: '2026-08-08',
        tenantId: $tenant->id,
    ));

    expect($kpis['netSales']->value)->toBe(400.0)
        ->and($kpis['netSales']->previous)->toBe(200.0)
        // Every day of the period sits in its place, missing days as zero.
        ->and($kpis['netSales']->series)->toBe([300.0, 0.0, 0.0, 0.0, 0.0, 0.0, 100.0])
        ->and($kpis['netSales']->previousSeries)->toBe([200.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0])
        ->and($kpis['aov']->series[0])->toBe(100.0)
        ->and($kpis['grossProfit']->series[0])->toBe(250.0)
        ->and($kpis['grossProfit']->previousSeries[0])->toBe(200.0)
        ->and($kpis['orders']->value)->toBe(4.0)
        ->and($kpis['orders']->previous)->toBe(4.0)
        ->and($kpis['aov']->value)->toBe(100.0)
        ->and($kpis['aov']->previous)->toBe(50.0)
        // Gross profit is item sales less recipe cost: 500 - 150 now, 250 - 50 before.
        ->and($kpis['grossProfit']->value)->toBe(350.0)
        ->and($kpis['grossProfit']->previous)->toBe(200.0)
        ->and($kpis['grossMargin']->value)->toEqualWithDelta(70.0, 0.01)
        ->and($kpis['grossMargin']->previous)->toEqualWithDelta(80.0, 0.01);
});

test('a whole month draws a point a day, missing days as zero', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-02', 'outlet_id' => 'a', 'net_sales' => 50],
        ['business_date' => '2026-05-04', 'outlet_id' => 'a', 'net_sales' => 70],
        ['business_date' => '2026-04-03', 'outlet_id' => 'a', 'net_sales' => 30],
    ]);

    $kpis = app(SalesKpis::class)->for(may2026DashboardFilters($tenant->id));

    expect($kpis['netSales']->interval)->toBe(TrendInterval::Day)
        ->and($kpis['netSales']->series)->toHaveCount(31)
        ->and(array_slice($kpis['netSales']->series, 0, 4))->toBe([0.0, 50.0, 0.0, 70.0])
        // April's 30 days under May's first 30.
        ->and($kpis['netSales']->previousSeries)->toHaveCount(30)
        ->and($kpis['netSales']->previousSeries[2])->toBe(30.0);
});

test('a longer period draws weeks, a rate taken from each week\'s own sums', function () {
    $tenant = Tenant::factory()->create();

    // 42 days: six weeks back from 11 Aug, the first 1-7 Jul.
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-07-01', 'outlet_id' => 'a', 'net_sales' => 100, 'total_orders' => 1],
        ['business_date' => '2026-07-02', 'outlet_id' => 'a', 'net_sales' => 300, 'total_orders' => 5],
        ['business_date' => '2026-08-11', 'outlet_id' => 'a', 'net_sales' => 70, 'total_orders' => 1],
    ]);

    $kpis = app(SalesKpis::class)->for(new DashboardFilters(
        period: 'custom',
        startDate: '2026-07-01',
        endDate: '2026-08-11',
        tenantId: $tenant->id,
    ));

    expect($kpis['netSales']->interval)->toBe(TrendInterval::Week)
        ->and($kpis['netSales']->series)->toBe([400.0, 0.0, 0.0, 0.0, 0.0, 70.0])
        // RM 400 over 6 orders, not the mean of the days' RM 100 and RM 60.
        ->and($kpis['aov']->series[0])->toEqualWithDelta(66.67, 0.01);
});

test('a single day draws its hours', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-08-09', 'outlet_id' => 'a', 'net_sales' => 130, 'total_orders' => 3],
        ['business_date' => '2026-08-02', 'outlet_id' => 'a', 'net_sales' => 40, 'total_orders' => 1],
    ]);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-08-09', 'hour' => 10, 'outlet_id' => 'a', 'net_sales' => 100, 'total_orders' => 2],
        ['business_date' => '2026-08-09', 'hour' => 12, 'outlet_id' => 'a', 'net_sales' => 30, 'total_orders' => 1],
        ['business_date' => '2026-08-02', 'hour' => 11, 'outlet_id' => 'a', 'net_sales' => 40, 'total_orders' => 1],
    ]);

    $kpis = app(SalesKpis::class)->for(new DashboardFilters(
        period: 'daily',
        startDate: '2026-08-09',
        endDate: '2026-08-09',
        compareStartDate: '2026-08-02',
        compareEndDate: '2026-08-02',
        tenantId: $tenant->id,
    ));

    expect($kpis['netSales']->interval)->toBe(TrendInterval::Hour)
        ->and($kpis['netSales']->series)->toHaveCount(24)
        ->and($kpis['netSales']->series[10])->toBe(100.0)
        ->and($kpis['netSales']->series[12])->toBe(30.0)
        ->and($kpis['netSales']->previousSeries[11])->toBe(40.0)
        ->and($kpis['aov']->series[10])->toBe(50.0)
        ->and($kpis['netSales']->value)->toBe(130.0);
});

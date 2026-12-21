<?php

use App\Models\Marts\DailyMenuPerformance;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuKpis;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * @param  array{product_id?: string, item_class?: string|null, quantity: int, gross_amount: float, ideal_food_cost: float, gross_profit: float}  $line
 */
function seedMenuKpiLine(int $tenantId, string $day, array $line): void
{
    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => 'a',
        'outlet_name' => 'A',
        ...martDimensionColumns([]),
        'product_id' => $line['product_id'] ?? 'nasi',
        'product_name' => 'Item',
        'category_name' => 'Rice',
        'item_class' => $line['item_class'] ?? null,
        'quantity' => $line['quantity'],
        'gross_amount' => $line['gross_amount'],
        'ideal_food_cost' => $line['ideal_food_cost'],
        'gross_profit' => $line['gross_profit'],
        'gross_margin_pct' => 0,
        'ideal_cost_complete' => true,
        'refreshed_at' => now(),
    ]);
}

function menuKpiWeek(int $tenantId): DashboardFilters
{
    return new DashboardFilters(
        period: 'custom',
        startDate: '2026-08-09',
        endDate: '2026-08-15',
        compareStartDate: '2026-08-02',
        compareEndDate: '2026-08-08',
        tenantId: $tenantId,
    );
}

test('menu measures are ratios of the period sums, with the comparison and a daily series', function () {
    $tenant = Tenant::factory()->create();

    seedMenuKpiLine($tenant->id, '2026-08-09', ['quantity' => 10, 'gross_amount' => 200, 'ideal_food_cost' => 60, 'gross_profit' => 140]);
    seedMenuKpiLine($tenant->id, '2026-08-15', ['quantity' => 30, 'gross_amount' => 200, 'ideal_food_cost' => 100, 'gross_profit' => 100]);
    seedMenuKpiLine($tenant->id, '2026-08-02', ['quantity' => 20, 'gross_amount' => 100, 'ideal_food_cost' => 40, 'gross_profit' => 60]);

    $kpis = app(MenuKpis::class)->for(menuKpiWeek($tenant->id));

    // Ratios of sums, not averages of the daily ratios.
    expect($kpis['foodCost']->value)->toBe(40.0)
        ->and($kpis['foodCost']->previous)->toBe(40.0)
        ->and($kpis['avgSellingPrice']->value)->toBe(10.0)
        ->and($kpis['avgSellingPrice']->previous)->toBe(5.0)
        ->and($kpis['recipeCostPerUnit']->value)->toBe(4.0)
        ->and($kpis['unitsSold']->value)->toBe(40.0)
        ->and($kpis['unitsSold']->previous)->toBe(20.0)
        ->and($kpis['unitsSold']->series)->toBe([10.0, 0.0, 0.0, 0.0, 0.0, 0.0, 30.0])
        // A day with no sales has no ratio, so it plots as zero.
        ->and($kpis['foodCost']->series)->toBe([30.0, 0.0, 0.0, 0.0, 0.0, 0.0, 50.0]);
});

test('merchandise is left out of the menu measures', function () {
    $tenant = Tenant::factory()->create();

    seedMenuKpiLine($tenant->id, '2026-08-09', ['quantity' => 10, 'gross_amount' => 100, 'ideal_food_cost' => 30, 'gross_profit' => 70]);
    seedMenuKpiLine($tenant->id, '2026-08-09', ['product_id' => 'tote', 'item_class' => 'Merchandise', 'quantity' => 5, 'gross_amount' => 500, 'ideal_food_cost' => 0, 'gross_profit' => 500]);

    $kpis = app(MenuKpis::class)->for(menuKpiWeek($tenant->id));

    expect($kpis['unitsSold']->value)->toBe(10.0)
        ->and($kpis['foodCost']->value)->toBe(30.0);
});

test('ratios have no value when nothing sold, while sums are zero', function () {
    $tenant = Tenant::factory()->create();

    $kpis = app(MenuKpis::class)->for(menuKpiWeek($tenant->id));

    expect($kpis['foodCost']->value)->toBeNull()
        ->and($kpis['avgSellingPrice']->value)->toBeNull()
        ->and($kpis['unitsSold']->value)->toBe(0.0);
});

test('one item\'s measures cover that item only', function () {
    $tenant = Tenant::factory()->create();

    seedMenuKpiLine($tenant->id, '2026-08-09', ['quantity' => 10, 'gross_amount' => 200, 'ideal_food_cost' => 50, 'gross_profit' => 150]);
    seedMenuKpiLine($tenant->id, '2026-08-09', ['product_id' => 'teh', 'quantity' => 99, 'gross_amount' => 99, 'ideal_food_cost' => 9, 'gross_profit' => 90]);

    $kpis = app(MenuKpis::class)->forItem(menuKpiWeek($tenant->id), 'nasi');

    expect($kpis['unitsSold']->value)->toBe(10.0)
        ->and($kpis['netSales']->value)->toBe(200.0)
        ->and($kpis['grossProfit']->value)->toBe(150.0)
        ->and($kpis['grossMargin']->value)->toBe(75.0);
});

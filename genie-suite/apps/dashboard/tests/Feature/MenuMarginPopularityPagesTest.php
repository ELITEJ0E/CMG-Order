<?php

use App\Models\Marts\DailyMenuPerformance;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April, 100 units in each. In May the burger sells 50 at
 * RM 6 profit a unit, the fries 40 at RM 1, the steak burger 5 at RM 20 and
 * the truffle fries 5 at RM 1: RM 445 over 100 units, RM 4.45 a unit. In
 * April they sold 40, 40, 10 and 10. The same rows go in the daily mart (the
 * KPI cards) and the monthly one (the menu ledger, for a whole month).
 */
function seedMenuMarginFixture(int $tenantId): void
{
    $row = fn (string $day, string $item, string $category, int $units, float $sales, float $profit) => [
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => strtolower(str_replace(' ', '-', $item)),
        'product_name' => $item,
        'category_name' => $category,
        'quantity' => $units,
        'gross_amount' => $sales,
        'ideal_food_cost' => $sales - $profit,
        'gross_profit' => $profit,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ];

    $rows = [
        $row('2026-04-10', 'Burger', 'Burgers', 40, 480, 200),
        $row('2026-04-10', 'Fries', 'Sides', 40, 160, 40),
        $row('2026-04-10', 'Steak Burger', 'Burgers', 10, 300, 200),
        $row('2026-04-10', 'Truffle Fries', 'Sides', 10, 50, 10),
        $row('2026-05-10', 'Burger', 'Burgers', 50, 600, 300),
        $row('2026-05-10', 'Fries', 'Sides', 40, 160, 40),
        $row('2026-05-10', 'Steak Burger', 'Burgers', 5, 150, 100),
        $row('2026-05-10', 'Truffle Fries', 'Sides', 5, 25, 5),
    ];

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert($rows);
    seedMonthlyMenuRows($tenantId, array_map(fn (array $daily) => [
        ...array_diff_key($daily, array_flip(['business_date', 'tenant_id', 'refreshed_at'])),
        'month' => substr($daily['business_date'], 0, 7).'-01',
    ], $rows));
}

function menuPage(string $route): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMenuMarginFixture($tenant->id);

    return test()->actingAs($user)->get(route($route, may2026PeriodQueryParams()));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('margin places each item against the menu and within its category', function () use ($near) {
    menuPage('menu.margin')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/MarginView')
            ->has('metrics.foodCost')
            ->has('metrics.avgSellingPrice')
            ->has('metrics.recipeCostPerUnit')
            // Popular from 70% of an equal share of 4 items; profitable from RM 4.45 a unit.
            ->where('menuEngineering.menu.itemCount', 4)
            ->where('menuEngineering.menu.unitSharePct', $near(17.5))
            ->where('menuEngineering.menu.profitPerUnit', $near(4.45))
            ->where('menuEngineering.categories.Burgers.unitSharePct', $near(35))
            ->where('menuEngineering.categories.Burgers.profitPerUnit', $near(400 / 55))
            // Most gross profit first.
            ->where('menuEngineering.items.0.name', 'Burger')
            ->where('menuEngineering.items.0.profitPerUnit', $near(6))
            ->where('menuEngineering.items.0.grossProfitChangePct', $near(50))
            ->where('menuEngineering.items.0.menu.unitSharePct', $near(50))
            ->where('menuEngineering.items.0.menu.quadrant', 'star')
            // Against the other burger it sells a lot for less profit.
            ->where('menuEngineering.items.0.inCategory.unitSharePct', $near(50 / 55 * 100))
            ->where('menuEngineering.items.0.inCategory.quadrant', 'plowhorse')
            ->where('menuEngineering.items.1.name', 'Steak Burger')
            ->where('menuEngineering.items.1.menu.quadrant', 'puzzle')
            ->where('menuEngineering.items.1.inCategory.quadrant', 'puzzle')
            ->where('menuEngineering.items.2.name', 'Fries')
            ->where('menuEngineering.items.2.menu.quadrant', 'plowhorse')
            ->where('menuEngineering.items.2.inCategory.quadrant', 'star')
            ->where('menuEngineering.items.3.name', 'Truffle Fries')
            ->where('menuEngineering.items.3.subcategory', 'Uncategorized')
            ->where('menuEngineering.items.3.menu.quadrant', 'dog')
            ->where('menuEngineering.items.3.inCategory.quadrant', 'puzzle'));
});

test('margin has no menu engineering for a period with no sales', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    test()->actingAs($user)->get(route('menu.margin', may2026PeriodQueryParams()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('menuEngineering.items', 0)
            ->where('menuEngineering.menu', null));
});

test('popularity carries units sold and the items gaining and losing share of units', function () use ($near) {
    menuPage('menu.popularity')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/PopularityView')
            ->where('metrics.unitsSold.value', $near(100))
            ->where('metrics.unitsSold.previous', $near(100))
            ->has('movers.rising', 1)
            ->where('movers.rising.0.name', 'Burger')
            ->where('movers.rising.0.unitShareChangePts', $near(10))
            ->has('movers.falling', 2)
            ->where('movers.falling.0.name', 'Steak Burger')
            ->where('movers.falling.1.name', 'Truffle Fries'));
});

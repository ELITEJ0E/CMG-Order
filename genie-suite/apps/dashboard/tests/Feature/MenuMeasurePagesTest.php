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
 * May 2026 against April. The burger goes from 10 units at RM 10 to 30 at
 * RM 12; the rice sells 10 at RM 5 in both; the cake is new in May, 10 at
 * RM 6. A T-shirt, merchandise, is left out of every measure.
 */
function seedMenuMeasureFixture(int $tenantId): void
{
    $row = fn (string $day, string $item, string $category, int $units, float $sales, float $cost, ?string $class = null) => [
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => 'outlet-a',
        'outlet_name' => 'Outlet A',
        'product_id' => strtolower(str_replace(' ', '-', $item)),
        'product_name' => $item,
        'category_name' => $category,
        'item_class' => $class,
        'quantity' => $units,
        'gross_amount' => $sales,
        'ideal_food_cost' => $cost,
        'gross_profit' => $sales - $cost,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ];

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        $row('2026-04-10', 'Classic Burger', 'Burgers', 10, 100, 40),
        $row('2026-04-10', 'Nasi Lemak', 'Rice', 10, 50, 20),
        $row('2026-05-10', 'Classic Burger', 'Burgers', 30, 360, 120),
        $row('2026-05-10', 'Nasi Lemak', 'Rice', 10, 50, 20),
        $row('2026-05-10', 'Chocolate Cake', 'Cakes', 10, 60, 30),
        $row('2026-05-10', 'Genie Tee', 'Merchandise', 5, 200, 50, 'Merchandise'),
    ]);
}

function menuMeasurePage(string $measure): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMenuMeasureFixture($tenant->id);

    return test()->actingAs($user)->get(route('menu.measure', ['measure' => $measure, ...may2026PeriodQueryParams()]));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('food cost splits by category and item, worst first, each with its share of net sales', function () use ($near) {
    menuMeasurePage('food-cost')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/MeasureView')
            ->where('measure', 'foodCost')
            ->where('metric.value', $near(170 / 470 * 100))
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['categories', 'items']))
            ->where('breakdowns.categories.0.name', 'Cakes')
            ->where('breakdowns.categories.0.value', 50)
            ->where('breakdowns.categories.0.previous', null)
            ->where('breakdowns.categories.2.name', 'Burgers')
            ->where('breakdowns.categories.2.value', $near(100 / 3))
            ->where('breakdowns.categories.2.previous', 40)
            ->where('breakdowns.categories.2.sharePct', $near(360 / 470 * 100))
            ->where('breakdowns.items.2.key', 'classic-burger')
            ->where('breakdowns.items.2.name', 'Classic Burger'));
});

test('the average selling price ranks by share of units and splits its change into price and mix', function () use ($near) {
    menuMeasurePage('average-selling-price')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'avgSellingPrice')
            ->where('metric.value', $near(9.4))
            ->where('metric.previous', $near(7.5))
            ->where('breakdowns.items.0.name', 'Classic Burger')
            ->where('breakdowns.items.0.sharePct', $near(60))
            ->where('breakdowns.items.0.value', 12)
            ->where('breakdowns.items.0.priceEffect', $near(1.2))
            ->where('breakdowns.items.0.mixEffect', $near(0.25))
            ->where('breakdowns.items.1.name', 'Chocolate Cake')
            ->where('breakdowns.items.1.priceEffect', null)
            ->where('breakdowns.items.1.mixEffect', null)
            ->where('breakdowns.items.2.name', 'Nasi Lemak')
            ->where('breakdowns.items.2.priceEffect', $near(0))
            ->where('breakdowns.items.2.mixEffect', $near(0.75)));
});

test('recipe cost per unit has no price split, and units sold is a trend only', function () use ($near) {
    menuMeasurePage('recipe-cost-per-unit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('breakdowns.items.0.name', 'Classic Burger')
            ->where('breakdowns.items.0.value', 4)
            ->where('breakdowns.items.0.priceEffect', null)
            ->where('breakdowns.items.0.sharePct', $near(60)));

    menuMeasurePage('units-sold')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'unitsSold')
            ->where('metric.value', 50)
            ->where('breakdowns', []));
});

test('an unknown menu measure is not found', function () {
    menuMeasurePage('net-sales')->assertNotFound();
});

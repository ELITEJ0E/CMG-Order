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
 * May 2026 against April. Outlet A doubles its net sales, 300 to 600, through
 * the counter and GrabFood; Outlet B opens in May with 100. On the menu, A's
 * burgers sell 500 at a recipe cost of 200 (300 at 100 in April) and B's rice
 * 100 at 30.
 */
function seedSalesMeasureFixture(int $tenantId): void
{
    $sales = [
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'total_orders' => 2, 'net_sales' => 240],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 4, 'net_sales' => 360],
        ['business_date' => '2026-05-12', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'total_orders' => 1, 'net_sales' => 100],
    ];

    seedDailySalesRows($tenantId, $sales);
    // A whole month's headline figure reads the monthly mart.
    seedMonthlySalesRows($tenantId, array_map(fn (array $row) => [
        'month' => substr($row['business_date'], 0, 7).'-01',
        ...array_diff_key($row, ['business_date' => true]),
    ], $sales));

    $menu = fn (string $day, string $outlet, string $category, float $sales, float $cost) => [
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => $outlet,
        'outlet_name' => $outlet === 'outlet-a' ? 'Outlet A' : 'Outlet B',
        'product_id' => strtolower($category),
        'product_name' => $category,
        'category_name' => $category,
        'quantity' => 1,
        'gross_amount' => $sales,
        'ideal_food_cost' => $cost,
        'gross_profit' => $sales - $cost,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ];

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
        $menu('2026-04-30', 'outlet-a', 'Burgers', 300, 100),
        $menu('2026-05-10', 'outlet-a', 'Burgers', 500, 200),
        $menu('2026-05-12', 'outlet-b', 'Rice', 100, 30),
    ]);
}

function salesMeasurePage(string $measure): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedSalesMeasureFixture($tenant->id);

    return test()->actingAs($user)->get(route('sales.measure', ['measure' => $measure, ...may2026PeriodQueryParams()]));
}

test('the net sales page carries its trend and its breakdowns, each row with its share and change', function () {
    salesMeasurePage('net-sales')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Sales/MeasureView')
            ->where('measure', 'netSales')
            ->where('metric.value', 700)
            ->where('metric.previous', 300)
            ->where('compare', fn ($compare) => array_keys($compare->all()) === ['orders', 'aov', 'grossProfit'])
            ->where('compare.orders.value', 7)
            ->has('compare.grossProfit.series')
            ->has('filters')
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['outlets', 'channels', 'order-types', 'categories']))
            ->where('breakdowns.outlets.0.key', 'outlet-a')
            ->where('breakdowns.outlets.0.value', 600)
            ->where('breakdowns.outlets.0.previous', 300)
            ->where('breakdowns.outlets.0.changePct', 100)
            ->where('breakdowns.outlets.0.sharePct', fn ($share) => abs($share - 600 / 7) < 0.001)
            ->where('breakdowns.outlets.1.name', 'Outlet B')
            ->where('breakdowns.outlets.1.previous', null)
            ->where('breakdowns.outlets.1.changePct', null)
            ->where('breakdowns.channels.0.name', 'GrabFood')
            ->where('breakdowns.channels.0.value', 360)
            ->where('breakdowns.categories.0.key', 'Burgers')
            ->where('breakdowns.categories.0.value', 500)
            ->where('breakdowns.categories.0.changePct', fn ($change) => abs($change - 200 / 3) < 0.001));
});

test('gross profit is gross sales less recipe cost, with the margin instead of a share', function () {
    salesMeasurePage('gross-profit')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'grossProfit')
            ->where('compare', [])
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['outlets', 'categories']))
            ->where('breakdowns.outlets.0.value', 400)
            ->where('breakdowns.outlets.0.previous', 200)
            ->where('breakdowns.outlets.0.sharePct', null)
            ->where('breakdowns.outlets.0.marginPct', fn ($margin) => abs($margin - 200 / 3) < 0.001)
            ->where('breakdowns.categories.1.name', 'Rice')
            ->where('breakdowns.categories.1.value', 70));
});

test('orders and AOV split by outlet, channel and order type, and AOV has no share', function () {
    salesMeasurePage('aov')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'aov')
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['outlets', 'channels', 'order-types']))
            ->where('breakdowns.outlets.0.name', 'Outlet A')
            ->where('breakdowns.outlets.0.value', 100)
            ->where('breakdowns.outlets.0.changePct', 0)
            ->where('breakdowns.outlets.0.sharePct', null));
});

test('an unknown measure is not found', function () {
    salesMeasurePage('net-profit')->assertNotFound();
});

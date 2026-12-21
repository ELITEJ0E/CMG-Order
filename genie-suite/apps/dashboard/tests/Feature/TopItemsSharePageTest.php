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
 * May 2026 against April, eleven or twelve items.
 *
 * May: Outlet A sells Item 01 20 units and Items 02 to 11 10 each; Outlet B
 * sells Item 11 30 and Item 01 10. So Item 11 leads (40), then Item 01 (30),
 * then Items 02 to 10 at 10 each, of which the ten keeps 02 to 09 (ties by
 * name): 150 of the menu's 160 units, 93.75%. Outlet A: 110 of 120; Outlet B:
 * all 40. A T-shirt, merchandise, sells 1,000 and is left out.
 *
 * April, Outlet A only: Item 12 sells 100 and Items 01 to 11 10 each. May's
 * ten sold 10 each there: 100 of 210. (April's own ten, Item 12 and Items 01
 * to 09, would be 190.)
 */
function seedTopItemsFixture(int $tenantId): void
{
    $row = fn (string $day, string $outlet, string $item, int $units, ?string $class = null) => [
        'business_date' => $day,
        'tenant_id' => $tenantId,
        'outlet_id' => strtolower(str_replace(' ', '-', $outlet)),
        'outlet_name' => $outlet,
        'product_id' => strtolower(str_replace(' ', '-', $item)),
        'product_name' => $item,
        'category_name' => $class === null ? 'Food' : 'Merchandise',
        'item_class' => $class,
        'quantity' => $units,
        'gross_amount' => $units * 10,
        'ideal_food_cost' => $units * 4,
        'gross_profit' => $units * 6,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ];
    $item = fn (int $number) => sprintf('Item %02d', $number);

    $rows = [
        $row('2026-05-10', 'Outlet A', $item(1), 20),
        ...array_map(fn (int $n) => $row('2026-05-10', 'Outlet A', $item($n), 10), range(2, 11)),
        $row('2026-05-10', 'Outlet B', $item(11), 30),
        $row('2026-05-10', 'Outlet B', $item(1), 10),
        $row('2026-05-10', 'Outlet A', 'Genie Tee', 1000, 'Merchandise'),
        $row('2026-04-10', 'Outlet A', $item(12), 100),
        ...array_map(fn (int $n) => $row('2026-04-10', 'Outlet A', $item($n), 10), range(1, 11)),
    ];

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert($rows);
    seedMonthlyMenuRows($tenantId, array_map(fn (array $daily) => [
        ...array_diff_key($daily, array_flip(['business_date', 'tenant_id', 'refreshed_at'])),
        'month' => substr($daily['business_date'], 0, 7).'-01',
    ], $rows));
}

function topItemsPage(string $route): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedTopItemsFixture($tenant->id);

    return test()->actingAs($user)->get(route($route, may2026PeriodQueryParams()));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('top 10 items share is the period\'s ten by units, followed into the comparison period', function () use ($near) {
    topItemsPage('menu.top-items-share')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Menu/TopItemsShareView')
            ->where('metric.value', $near(150 / 160 * 100))
            ->where('metric.previous', $near(100 / 210 * 100))
            ->where('metric.series.9', $near(150 / 160 * 100))
            ->has('items', 10)
            ->where('items.0.key', 'item-11')
            ->where('items.0.rank', 1)
            ->where('items.0.units', 40)
            ->where('items.0.sharePct', $near(25))
            ->where('items.0.previousRank', 12)
            ->where('items.1.name', 'Item 01')
            ->where('items.1.previousRank', 2)
            ->where('items.9.name', 'Item 09')
            ->has('outlets', 2)
            ->where('outlets.0.name', 'Outlet B')
            ->where('outlets.0.topUnits', 40)
            ->where('outlets.0.sharePct', $near(100))
            ->where('outlets.0.previousSharePct', null)
            ->where('outlets.1.name', 'Outlet A')
            ->where('outlets.1.topUnits', 110)
            ->where('outlets.1.sharePct', $near(110 / 120 * 100))
            ->where('outlets.1.previousSharePct', $near(100 / 210 * 100)));
});

test('Popularity shows the top 10 items share card beside units sold', function () use ($near) {
    topItemsPage('menu.popularity')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.unitsSold.value', 160)
            ->where('metrics.topItemsShare.value', $near(150 / 160 * 100)));
});

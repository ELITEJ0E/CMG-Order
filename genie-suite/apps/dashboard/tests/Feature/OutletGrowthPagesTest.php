<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April. Outlets A (Central) and B (North) have traded
 * since 2020: A sells 100 in April and 200 in May, B 300 in each, and in
 * May 2025 A sold 100 and B 300 (none in April 2025). Outlet N (Central)
 * opened on 2 March 2026 and sells 70, 140 and 210 in March, April and May.
 * The last sale in May is on the 12th.
 */
function seedOutletGrowthFixture(int $tenantId): void
{
    seedDailySalesRows($tenantId, [
        ['business_date' => '2025-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2025-05-12', 'outlet_id' => 'outlet-b', 'net_sales' => 300],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 200],
        ['business_date' => '2026-04-12', 'outlet_id' => 'outlet-b', 'net_sales' => 300],
        ['business_date' => '2026-05-12', 'outlet_id' => 'outlet-b', 'net_sales' => 300],
        ['business_date' => '2026-03-10', 'outlet_id' => 'outlet-n', 'net_sales' => 70],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-n', 'net_sales' => 140],
        ['business_date' => '2026-05-05', 'outlet_id' => 'outlet-n', 'net_sales' => 210],
    ]);
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'region_name' => 'North'],
        ['source_outlet_id' => 'outlet-n', 'outlet_name' => 'Outlet N', 'region_name' => 'Central', 'start_operation_date' => '2026-03-02'],
    ]);
}

/**
 * @param  array<string, string>  $period
 */
function outletGrowthPage(string $route, array $period = [], ?Closure $seed = null): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    ($seed ?? seedOutletGrowthFixture(...))($tenant->id);

    return test()->actingAs($user)->get(route($route, $period ?: may2026PeriodQueryParams()));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.01;

test('growth carries same-store growth, sales per outlet, the new outlets and the outlet ranking', function () use ($near) {
    // May 1-12 against April 1-12: A 100 to 200, B 300 to 300, N 140 to 210.
    outletGrowthPage('outlets.growth')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/GrowthView')
            ->where('metrics.sameStoreGrowth.value', $near(170 / 540 * 100))
            ->where('metrics.salesPerOutlet.value', $near(710 / 3))
            ->where('metrics.salesPerOutlet.previous', $near(180))
            ->where('newOutlets.count', 1)
            ->where('newOutlets.vsMaturePct', $near(84))
            ->has('outletRanking.netSalesChange'));
});

test('same-store growth runs against the comparison, over the outlets open through both, and by region', function () use ($near) {
    // Against April: N opened on 2 March, so it traded through both.
    outletGrowthPage('outlets.same-store-growth')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/SameStoreGrowthView')
            ->where('metric.value', $near(170 / 540 * 100))
            ->where('outletsCounted', 3)
            ->where('outletsSelling', 3)
            ->where('sameStoreNet.value', $near(710))
            ->where('sameStoreNet.previous', $near(540))
            ->where('sameStoreNet.interval', 'day')
            // 10 May against 10 April: A 200 against A 100 and N 140.
            ->where('sameStoreNet.series.9', $near(200))
            ->where('sameStoreNet.previousSeries.9', $near(240))
            ->where('intervals', ['day', 'week'])
            ->has('byRegion', 2)
            ->where('byRegion.0.name', 'Central')
            ->where('byRegion.0.outletCount', 2)
            ->where('byRegion.0.current', $near(410))
            ->where('byRegion.0.previous', $near(240))
            ->where('byRegion.0.changePct', $near(170 / 240 * 100))
            ->where('byRegion.1.name', 'North')
            ->where('byRegion.1.changePct', $near(0)));

    // Against May 2025, N had not opened: A 100 to 200, B 300 to 300.
    outletGrowthPage('outlets.same-store-growth', [...may2026PeriodQueryParams(), 'compare' => 'year', 'compareStartDate' => '2025-05-01', 'compareEndDate' => '2025-05-31'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', $near(25))
            ->where('outletsCounted', 2)
            ->where('sameStoreNet.previous', $near(400)));
});

test('same-store growth\'s line takes an interval the period offers, and the rule\'s otherwise', function () use ($near) {
    $quarter = [
        'period' => 'custom',
        'startDate' => '2026-04-01',
        'endDate' => '2026-06-30',
        'compareStartDate' => '2026-01-01',
        'compareEndDate' => '2026-03-31',
    ];

    outletGrowthPage('outlets.same-store-growth', [...$quarter, 'interval' => 'month'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('intervals', ['day', 'week', 'month'])
            ->where('sameStoreNet.interval', 'month'));

    outletGrowthPage('outlets.same-store-growth', [...$quarter, 'interval' => 'hour'])
        ->assertInertia(fn (Assert $page) => $page->where('sameStoreNet.interval', 'week'));

    // May is still open on the 12th, but a pick goes by the whole month.
    outletGrowthPage('outlets.same-store-growth', [...may2026PeriodQueryParams(), 'interval' => 'week'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('sameStoreNet.interval', 'week')
            ->where('metric.interval', 'week')
            // 8-12 May against 8-12 April: A 200 and B 300; A 100, B 300 and N 140.
            ->where('sameStoreNet.series.1', $near(500))
            ->where('sameStoreNet.previousSeries.1', $near(540)));
});

test('same-store growth moves in points from the comparison\'s own', function () use ($near) {
    // April 2026 against March and May 2025 against May 2024, A 50 to 100
    // and B 300 to 300: 350 to 400 either way. N opened after both starts.
    $seed = function (int $tenantId) {
        seedOutletGrowthFixture($tenantId);
        seedDailySalesRows($tenantId, [
            ['business_date' => '2026-03-10', 'outlet_id' => 'outlet-a', 'net_sales' => 50],
            ['business_date' => '2026-03-12', 'outlet_id' => 'outlet-b', 'net_sales' => 300],
            ['business_date' => '2024-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 50],
            ['business_date' => '2024-05-12', 'outlet_id' => 'outlet-b', 'net_sales' => 300],
        ]);
    };
    $yearBack = [...may2026PeriodQueryParams(), 'compare' => 'year', 'compareStartDate' => '2025-05-01', 'compareEndDate' => '2025-05-31'];

    foreach ([may2026PeriodQueryParams(), $yearBack] as $period) {
        outletGrowthPage('outlets.growth', $period, $seed)
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.sameStoreGrowth.previous', $near(50 / 350 * 100)));
    }

    // Without March, April has none, so there is no change to show.
    outletGrowthPage('outlets.growth')
        ->assertInertia(fn (Assert $page) => $page->where('metrics.sameStoreGrowth.previous', null));
});

test('a month with sales on its last day runs against the whole month before', function () use ($near) {
    // June sells on the 30th, so it is complete: May counts its 31st too,
    // 200 against 200, where a cut at the 30th would leave 100.
    $seed = function (int $tenantId) {
        seedDailySalesRows($tenantId, [
            ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 100],
            ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'net_sales' => 100],
            ['business_date' => '2026-06-10', 'outlet_id' => 'outlet-a', 'net_sales' => 150],
            ['business_date' => '2026-06-30', 'outlet_id' => 'outlet-a', 'net_sales' => 50],
        ]);
        seedDimOutlets($tenantId, [
            ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ]);
    };
    $june = [
        'period' => 'monthly',
        'startDate' => '2026-06-01',
        'endDate' => '2026-06-30',
        'compareStartDate' => '2026-05-01',
        'compareEndDate' => '2026-05-31',
    ];

    outletGrowthPage('outlets.same-store-growth', $june, $seed)
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', $near(0))
            ->where('byRegion.0.changePct', $near(0))
            // Day by day, 10 June against 10 May.
            ->where('sameStoreNet.series.9', $near(150))
            ->where('sameStoreNet.previousSeries.9', $near(100)));

    outletGrowthPage('outlets.growth', $june, $seed)
        ->assertInertia(fn (Assert $page) => $page
            ->where('outletRanking.netSalesChange.top.0.value', $near(0)));
});

test('a month still open stops its comparison on the same day', function () use ($near) {
    outletGrowthPage('outlets.same-store-growth', [
        'period' => 'monthly',
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
        'compareStartDate' => '2026-04-01',
        'compareEndDate' => '2026-04-30',
    ], function (int $tenantId) {
        seedDailySalesRows($tenantId, [
            ['business_date' => '2026-04-08', 'outlet_id' => 'outlet-a', 'net_sales' => 100],
            // After the 10th, the last day sold in May: left out.
            ['business_date' => '2026-04-20', 'outlet_id' => 'outlet-a', 'net_sales' => 1000],
            ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 150],
        ]);
        seedDimOutlets($tenantId, [['source_outlet_id' => 'outlet-a', 'region_name' => 'Central']]);
    })
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', $near(50))
            ->where('outletsCounted', 1));
});

test('sales per outlet divides net sales by the outlets that sold, by region', function () use ($near) {
    outletGrowthPage('outlets.sales-per-outlet')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/SalesPerOutletView')
            ->where('metric.value', $near(710 / 3))
            ->where('metric.previous', $near(180))
            ->has('byRegion', 2)
            ->where('byRegion.0.name', 'North')
            ->where('byRegion.0.outletCount', 1)
            ->where('byRegion.0.current', $near(300))
            ->where('byRegion.1.name', 'Central')
            ->where('byRegion.1.outletCount', 2)
            ->where('byRegion.1.current', $near(205))
            ->where('byRegion.1.previous', $near(120))
            ->where('byRegion.1.changePct', $near((205 / 120 - 1) * 100)));
});

test('new outlet performance follows each new outlet week by week since it opened', function () use ($near) {
    outletGrowthPage('outlets.new-outlet-performance')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Outlets/NewOutletsView')
            ->where('matureCount', 2)
            ->where('maturePerWeek', $near(250 / 31 * 7))
            ->has('outlets', 1)
            ->where('outlets.0.key', 'outlet-n')
            ->where('outlets.0.name', 'Outlet N')
            ->where('outlets.0.opened', '2026-03-02')
            ->where('outlets.0.weeksOpen', 13)
            ->where('outlets.0.netSalesPerWeek', $near(210 / 31 * 7))
            ->where('outlets.0.vsMaturePct', $near(84))
            ->where('outlets.0.changePct', $near(((210 / 31) / (140 / 30) - 1) * 100))
            ->has('outlets.0.weekly', 13)
            ->where('outlets.0.weekly.1', $near(70))
            ->where('outlets.0.weekly.5', $near(140))
            ->where('outlets.0.weekly.9', $near(210))
            ->where('outlets.0.weekly.0', $near(0)));
});

test('new outlet performance is empty when no outlet opened in the last year', function () {
    outletGrowthPage('outlets.new-outlet-performance', seed: function (int $tenantId) {
        seedDailySalesRows($tenantId, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 200]]);
        seedDimOutlets($tenantId, [['source_outlet_id' => 'outlet-a']]);
    })
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('outlets', 0)
            ->where('matureCount', 1));
});

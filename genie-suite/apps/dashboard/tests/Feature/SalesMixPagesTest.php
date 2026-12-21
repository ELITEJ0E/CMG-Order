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
 * May 2026 against April. In April Outlet A sells 100 in store. In May it
 * sells 300 in store at lunch and 100 on GrabFood at dinner; Outlet B, in
 * the North, sells 600 in store at dinner, as takeaway. Store items cost 300.
 * Paid by card at A, by cash at B.
 */
function seedSalesMixFixture(int $tenantId): void
{
    seedDailySalesRows($tenantId, [
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 100],
        ['business_date' => '2026-05-02', 'outlet_id' => 'outlet-a', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-b', 'order_type' => 'takeaway', 'total_orders' => 4, 'net_sales' => 600],
    ]);
    seedHourlySalesRows($tenantId, [
        ['business_date' => '2026-05-02', 'hour' => 12, 'outlet_id' => 'outlet-a', 'total_orders' => 3, 'net_sales' => 300],
        ['business_date' => '2026-05-20', 'hour' => 19, 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 1, 'net_sales' => 100],
        ['business_date' => '2026-05-20', 'hour' => 19, 'outlet_id' => 'outlet-b', 'order_type' => 'takeaway', 'total_orders' => 4, 'net_sales' => 600],
    ]);
    seedDailySalesByPaymentMethodRows($tenantId, [
        ['business_date' => '2026-05-02', 'outlet_id' => 'outlet-a', 'payment_method' => 'card', 'net_sales' => 400],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-b', 'payment_method' => 'cash', 'net_sales' => 600],
    ]);
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'region_name' => 'North'],
    ]);
    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([[
        'business_date' => '2026-05-20',
        'tenant_id' => $tenantId,
        'outlet_id' => 'outlet-b',
        'outlet_name' => 'Outlet B',
        'channel' => 'store',
        'product_id' => 'burger',
        'product_name' => 'Burger',
        'category_name' => 'Burgers',
        'quantity' => 10,
        'gross_amount' => 600,
        'ideal_food_cost' => 300,
        'gross_profit' => 300,
        'gross_margin_pct' => 0,
        'refreshed_at' => now(),
    ]]);
}

/**
 * @param  array<string, string>  $period
 */
function salesMixPage(string $mix, array $period = []): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedSalesMixFixture($tenant->id);

    return test()->actingAs($user)->get(route('sales.mix', ['mix' => $mix, ...($period ?: may2026PeriodQueryParams())]));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.01;

test('the channels page carries each channel\'s figures, its busiest daypart and its share day by day', function () use ($near) {
    salesMixPage('channels')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Sales/MixView')
            ->where('lens', 'channel')
            ->where('segments.0.name', 'In-store')
            ->where('segments.0.netSales', 900)
            ->where('segments.0.previousNetSales', 100)
            ->where('segments.0.changePct', 800)
            ->where('segments.0.sharePct', 90)
            ->where('segments.0.previousSharePct', 100)
            ->where('segments.0.orders', 7)
            ->where('segments.0.aov', $near(900 / 7))
            ->where('segments.0.grossProfit', 600)
            ->where('segments.0.grossMarginPct', $near(200 / 3))
            ->where('segments.0.top', 'Dinner')
            ->where('segments.0.sharePoints', [
                ['start' => '2026-05-02', 'end' => '2026-05-02', 'sharePct' => 100],
                ['start' => '2026-05-20', 'end' => '2026-05-20', 'sharePct' => 600 / 700 * 100],
            ])
            ->where('segments.1.name', 'GrabFood')
            ->where('segments.1.previousSharePct', 0)
            ->where('segments.1.changePct', null)
            ->where('segments.1.grossProfit', 100)
            ->where('segments.1.sharePoints.0.sharePct', 0));
});

test('the by-outlet and by-region tables split each one\'s net sales across the segments', function () {
    salesMixPage('channels')
        ->assertInertia(fn (Assert $page) => $page
            ->where('byOutlet.0.name', 'Outlet B')
            ->where('byOutlet.0.netSales', 600)
            ->where('byOutlet.0.shares', ['store' => 100])
            ->where('byOutlet.1.key', 'outlet-a')
            ->where('byOutlet.1.shares', ['store' => 75, 'grabfood' => 25])
            ->where('byRegion.0.name', 'North')
            ->where('byRegion.1.name', 'Central'));
});

test('dayparts keep the day\'s order and name their top order type; payment methods name none', function () {
    salesMixPage('dayparts')
        ->assertInertia(fn (Assert $page) => $page
            ->where('lens', 'daypart')
            ->where('segments.0.name', 'Lunch')
            ->where('segments.1.name', 'Dinner')
            ->where('segments.1.netSales', 700)
            ->where('segments.1.top', 'Takeaway')
            ->where('segments.1.grossProfit', null));

    salesMixPage('payment-methods')
        ->assertInertia(fn (Assert $page) => $page
            ->where('lens', 'payment-method')
            ->where('segments.0.key', 'cash')
            ->where('segments.0.top', null)
            ->where('byOutlet.1.shares', ['card' => 100]));
});

test('dayparts follow the prototype\'s hours: breakfast from 6am, lunch to 3pm, tea to 6pm', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $at = fn (int $hour, float $sales) => ['business_date' => '2026-05-02', 'hour' => $hour, 'outlet_id' => 'outlet-a', 'total_orders' => 1, 'net_sales' => $sales];
    seedDailySalesRows($tenant->id, [['business_date' => '2026-05-02', 'outlet_id' => 'outlet-a', 'total_orders' => 4, 'net_sales' => 15]]);
    seedHourlySalesRows($tenant->id, [$at(5, 1), $at(6, 2), $at(14, 4), $at(15, 8)]);

    test()->actingAs($user)->get(route('sales.mix', ['mix' => 'dayparts', ...may2026PeriodQueryParams()]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('segments.0.name', 'Breakfast')
            ->where('segments.0.netSales', 2)
            ->where('segments.1.name', 'Lunch')
            ->where('segments.1.netSales', 4)
            ->where('segments.2.name', 'Tea')
            ->where('segments.2.netSales', 8)
            ->where('segments.3.name', 'Late')
            ->where('segments.3.netSales', 1));
});

test('past a month the shares go week by week from the period\'s first day', function () {
    salesMixPage('channels', [
        'period' => 'custom',
        'startDate' => '2026-04-01',
        'endDate' => '2026-05-31',
    ])->assertInertia(fn (Assert $page) => $page
        ->where('segments.0.sharePoints.0', ['start' => '2026-04-08', 'end' => '2026-04-14', 'sharePct' => 100])
        ->where('segments.0.sharePoints.1.start', '2026-04-29')
        ->where('segments.0.sharePoints.2.end', '2026-05-26'));
});

test('a mix that is not one of the four is not found, and a measure is still a measure', function () {
    salesMixPage('regions')->assertNotFound();
    salesMixPage('net-sales')->assertSuccessful()->assertInertia(fn (Assert $page) => $page->component('Sales/MeasureView'));
});

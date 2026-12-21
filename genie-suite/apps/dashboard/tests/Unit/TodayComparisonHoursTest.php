<?php

use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\LiveHour;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/*
 * HITL 39: Today compares with the same day last week up to the hour today's
 * figures reach. At 11:42am, with sales in hour 11, both days run to 12pm.
 */

beforeEach(function () {
    resetAnalyticsFixtures();
    Carbon::setTestNow(Carbon::parse('2026-11-12 11:42:00', 'Asia/Kuala_Lumpur'));
});

afterEach(fn () => Carbon::setTestNow());

function todayFilters(int $tenantId, array $outlets = []): DashboardFilters
{
    return new DashboardFilters(
        outlets: $outlets,
        period: 'daily',
        startDate: '2026-11-12',
        endDate: '2026-11-12',
        tenantId: $tenantId,
    );
}

/** Thursday 5 Nov, the same day last week: RM 30 + 20 to 12pm, RM 500 after. */
function seedLastThursday(int $tenantId): void
{
    seedDailySalesRows($tenantId, [
        ['business_date' => '2026-11-05', 'outlet_id' => 'outlet-a', 'net_sales' => 550, 'total_orders' => 3],
    ]);
    seedHourlySalesRows($tenantId, [
        ['business_date' => '2026-11-05', 'hour' => 10, 'outlet_id' => 'outlet-a', 'net_sales' => 30],
        ['business_date' => '2026-11-05', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 20],
        ['business_date' => '2026-11-05', 'hour' => 12, 'outlet_id' => 'outlet-a', 'net_sales' => 500],
    ]);
}

test('Today compares with the same day last week up to the hour its figures reach', function () {
    $tenant = Tenant::factory()->create();
    seedLastThursday($tenant->id);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'outlet_id' => 'outlet-a', 'net_sales' => 150, 'total_orders' => 2],
    ]);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2026-11-12', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);

    $filters = todayFilters($tenant->id);
    $summary = app(SalesMetricsQuery::class)->summary($filters);

    expect($filters->periodIsToday)->toBeTrue()
        ->and($summary->net)->toBe(150.0)
        ->and($summary->trends['net']['previousValue'])->toBe(50.0);
});

test('the hour is the Tenant\'s, not the filtered outlet\'s', function () {
    $tenant = Tenant::factory()->create();
    seedLastThursday($tenant->id);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 100],
        ['business_date' => '2026-11-12', 'hour' => 12, 'outlet_id' => 'outlet-b', 'net_sales' => 10],
    ]);

    $comparison = todayFilters($tenant->id, ['outlet-a'])->comparison();
    $net = app(MartQuery::class)->aggregate(Mart::DailySales, $comparison, ['net' => ['expression' => 'COALESCE(SUM(net_sales), 0)', 'cast' => 'float']]);

    expect($net['net'])->toBe(550.0);
});

test('before the first sale, the comparison runs to the hour it is now', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-12 10:15:00', 'Asia/Kuala_Lumpur'));
    $tenant = Tenant::factory()->create();
    seedLastThursday($tenant->id);

    $comparison = todayFilters($tenant->id)->comparison();
    $net = app(MartQuery::class)->aggregate(Mart::DailySales, $comparison, ['net' => ['expression' => 'COALESCE(SUM(net_sales), 0)', 'cast' => 'float']]);

    expect($net['net'])->toBe(30.0);
});

test('a closed day compares whole days', function () {
    $tenant = Tenant::factory()->create();
    seedLastThursday($tenant->id);
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-11-11', 'outlet_id' => 'outlet-a', 'net_sales' => 700],
    ]);

    $filters = new DashboardFilters(
        period: 'daily',
        startDate: '2026-11-11',
        endDate: '2026-11-11',
        compareStartDate: '2026-11-05',
        compareEndDate: '2026-11-05',
        tenantId: $tenant->id,
    );
    $summary = app(SalesMetricsQuery::class)->summary($filters);

    expect($filters->periodIsToday)->toBeFalse()
        ->and($summary->trends['net']['previousValue'])->toBe(550.0);
});

test('payment methods, cancellations and sub-categories read their hourly marts too', function () {
    $tenant = Tenant::factory()->create();
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);
    seedHourlySalesByPaymentMethodRows($tenant->id, [
        ['business_date' => '2026-11-05', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 20],
        ['business_date' => '2026-11-05', 'hour' => 13, 'outlet_id' => 'outlet-a', 'net_sales' => 400],
    ]);
    seedHourlyOrderCancellationsRows($tenant->id, [
        ['business_date' => '2026-11-05', 'hour' => 8, 'outlet_id' => 'outlet-a', 'order_status' => 'cancelled', 'cancel_refund_amount' => 5],
        ['business_date' => '2026-11-05', 'hour' => 20, 'outlet_id' => 'outlet-a', 'order_status' => 'cancelled', 'cancel_refund_amount' => 90],
    ]);
    seedHourlyMenuSubCategoryRows($tenant->id, [
        ['business_date' => '2026-11-05', 'hour' => 11, 'outlet_id' => 'outlet-a', 'gross_amount' => 12],
        ['business_date' => '2026-11-05', 'hour' => 19, 'outlet_id' => 'outlet-a', 'gross_amount' => 300],
    ]);

    $comparison = todayFilters($tenant->id)->comparison();
    $sum = fn (Mart $mart, string $column) => app(MartQuery::class)
        ->aggregate($mart, $comparison, ['value' => ['expression' => "COALESCE(SUM({$column}), 0)", 'cast' => 'float']])['value'];

    expect($sum(Mart::DailySalesByPaymentMethod, 'net_sales'))->toBe(20.0)
        ->and($sum(Mart::DailyCancellations, 'cancel_refund_amount'))->toBe(5.0)
        ->and($sum(Mart::DailyMenuSubCategory, 'gross_amount'))->toBe(12.0);
});

test('the hourly menu carries item_class, so the ledger can leave merchandise out', function () {
    $tenant = Tenant::factory()->create();
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);
    seedHourlyMenuRows($tenant->id, [
        ['business_date' => '2026-11-05', 'hour' => 10, 'outlet_id' => 'outlet-a', 'product_id' => 'nasi', 'gross_amount' => 40],
        ['business_date' => '2026-11-05', 'hour' => 10, 'outlet_id' => 'outlet-a', 'product_id' => 'mug', 'item_class' => 'Merchandise', 'gross_amount' => 60],
        ['business_date' => '2026-11-05', 'hour' => 15, 'outlet_id' => 'outlet-a', 'product_id' => 'nasi', 'gross_amount' => 900],
    ]);

    $comparison = todayFilters($tenant->id)->comparison();
    $sum = app(MartQuery::class)->builder(Mart::DailyMenu, $comparison)
        ->whereRaw("item_class IS DISTINCT FROM 'Merchandise'")
        ->sum('gross_amount');

    expect((float) $sum)->toBe(40.0);
});

test('the comparison runs to the end of the hour, or the whole day once hour 23 is in', function () {
    $tenant = Tenant::factory()->create();
    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-11-12', 'hour' => 11, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);
    $late = Tenant::factory()->create();
    seedHourlySalesRows($late->id, [
        ['business_date' => '2026-11-12', 'hour' => 23, 'outlet_id' => 'outlet-a', 'net_sales' => 50],
    ]);

    expect(app(LiveHour::class)->comparedTo($tenant->id))->toBe(12)
        ->and(app(LiveHour::class)->comparedTo($late->id))->toBeNull();
});

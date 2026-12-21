<?php

use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\LiveTradingQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function liveFilters(int $tenantId, array $outlets = []): DashboardFilters
{
    return new DashboardFilters(
        outlets: $outlets,
        period: 'custom',
        startDate: '2026-08-09',
        endDate: '2026-08-15',
        tenantId: $tenantId,
    );
}

test('today is the latest day in the feed, totalled to its last hour against the same hours a week before', function () {
    $tenant = Tenant::factory()->create();

    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-08-15', 'hour' => 9, 'outlet_id' => 'a', 'net_sales' => 100, 'total_orders' => 2],
        ['business_date' => '2026-08-15', 'hour' => 11, 'outlet_id' => 'a', 'net_sales' => 50, 'total_orders' => 1],
        ['business_date' => '2026-08-08', 'hour' => 9, 'outlet_id' => 'a', 'net_sales' => 80, 'total_orders' => 2],
        // After the hour today has reached, so left out of the comparison.
        ['business_date' => '2026-08-08', 'hour' => 15, 'outlet_id' => 'a', 'net_sales' => 500, 'total_orders' => 9],
    ]);

    $live = app(LiveTradingQuery::class)->snapshot(liveFilters($tenant->id));

    expect($live->day)->toBe('2026-08-15')
        ->and($live->throughHour)->toBe(11)
        ->and($live->comparisonDay)->toBe('2026-08-08')
        ->and($live->todaySales->value)->toBe(150.0)
        ->and($live->todaySales->previous)->toBe(80.0)
        ->and($live->todayOrders->value)->toBe(3.0)
        ->and($live->todayOrders->previous)->toBe(2.0)
        ->and($live->todaySales->series)->toHaveCount(12)
        ->and($live->todaySales->series[10])->toBe(100.0)
        ->and($live->lastSyncAt)->not->toBeNull();
});

test('a comparison day with no trading has no comparison', function () {
    $tenant = Tenant::factory()->create();

    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-08-15', 'hour' => 9, 'outlet_id' => 'a', 'net_sales' => 100],
    ]);

    $live = app(LiveTradingQuery::class)->snapshot(liveFilters($tenant->id));

    expect($live->todaySales->previous)->toBeNull()
        ->and($live->todaySales->previousSeries)->toBe([]);
});

test('outlets open on the day that have not reported it are listed, longest silent first', function () {
    $tenant = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'a', 'display_name' => 'Alpha'],
        ['source_outlet_id' => 'b', 'display_name' => 'Bravo'],
        ['source_outlet_id' => 'c', 'display_name' => 'Charlie'],
        ['source_outlet_id' => 'd', 'display_name' => 'Delta'],
        ['source_outlet_id' => 'closed', 'stop_operation_date' => '2026-07-01'],
        ['source_outlet_id' => 'later', 'start_operation_date' => '2026-09-01'],
    ]);

    seedHourlySalesRows($tenant->id, [
        ['business_date' => '2026-08-15', 'hour' => 10, 'outlet_id' => 'a', 'net_sales' => 100],
        ['business_date' => '2026-08-14', 'hour' => 10, 'outlet_id' => 'b', 'net_sales' => 100],
        ['business_date' => '2026-08-12', 'hour' => 10, 'outlet_id' => 'c', 'net_sales' => 100],
    ]);

    $live = app(LiveTradingQuery::class)->snapshot(liveFilters($tenant->id));

    expect($live->outletsInScope)->toBe(4)
        ->and($live->notReporting)->toBe([
            ['id' => 'd', 'name' => 'Delta', 'lastReportedDay' => null],
            ['id' => 'c', 'name' => 'Charlie', 'lastReportedDay' => '2026-08-12'],
            ['id' => 'b', 'name' => 'Bravo', 'lastReportedDay' => '2026-08-14'],
        ]);

    $scoped = app(LiveTradingQuery::class)->snapshot(liveFilters($tenant->id, ['a', 'b']));

    expect($scoped->outletsInScope)->toBe(2)
        ->and(array_column($scoped->notReporting, 'name'))->toBe(['Bravo']);
});

test('a scope with no feed has no day and no figures', function () {
    $tenant = Tenant::factory()->create();

    $live = app(LiveTradingQuery::class)->snapshot(liveFilters($tenant->id));

    expect($live->day)->toBeNull()
        ->and($live->todaySales->value)->toBeNull()
        ->and($live->notReporting)->toBe([]);
});

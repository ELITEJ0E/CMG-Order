<?php

use App\Models\Tenant;
use App\Services\Outlets\OutletDetailQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('outlet detail query returns the outlet record and its last reported day', function () {
    $tenant = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        [
            'source_outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'display_name' => 'KLCC',
            'region_name' => 'Central',
            'start_operation_date' => '2026-01-01',
        ],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B'],
    ]);

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 500],
        // Outside the selected period: the last reported day ignores the period.
        ['business_date' => '2026-06-03', 'outlet_id' => 'outlet-a', 'net_sales' => 500],
        ['business_date' => '2026-06-09', 'outlet_id' => 'outlet-b', 'net_sales' => 500],
    ]);

    $detail = app(OutletDetailQuery::class)->detail(may2026DashboardFilters($tenant->id), 'outlet-a');

    expect($detail)->not->toBeNull()
        ->and($detail->id)->toBe('outlet-a')
        ->and($detail->name)->toBe('KLCC')
        ->and($detail->region)->toBe('Central')
        ->and($detail->trading)->toBeTrue()
        ->and($detail->openedOn)->toBe('2026-01-01')
        ->and($detail->lastReportedDay)->toBe('2026-06-03');
});

test('outlet detail query marks a stopped outlet as not trading', function () {
    $tenant = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => 'outlet-a', 'stop_operation_date' => '2026-03-31'],
    ]);

    $detail = app(OutletDetailQuery::class)->detail(may2026DashboardFilters($tenant->id), 'outlet-a');

    expect($detail->trading)->toBeFalse()
        ->and($detail->lastReportedDay)->toBeNull();
});

test('outlet detail query returns null for another tenant\'s outlet', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    seedDimOutlets($other->id, [['source_outlet_id' => 'outlet-a']]);

    expect(app(OutletDetailQuery::class)->detail(may2026DashboardFilters($tenant->id), 'outlet-a'))->toBeNull();
});

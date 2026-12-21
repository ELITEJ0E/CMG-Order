<?php

use App\Models\Tenant;
use App\Services\Dashboard\DataHorizon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('the first day is the Tenant’s earliest business date in the daily sales mart', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-03-04', 'outlet_id' => 'a', 'net_sales' => 10],
        ['business_date' => '2026-07-01', 'outlet_id' => 'a', 'net_sales' => 10],
    ]);
    seedDailySalesRows($other->id, [
        ['business_date' => '2024-01-01', 'outlet_id' => 'b', 'net_sales' => 10],
    ]);

    expect(app(DataHorizon::class)->firstDay($tenant->id))->toBe('2025-03-04')
        ->and(app(DataHorizon::class)->firstDay(Tenant::factory()->create()->id))->toBeNull();
});

test('the first day is cached until the next successful Sync', function () {
    $tenant = Tenant::factory()->create();
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2025-03-04', 'outlet_id' => 'a', 'net_sales' => 10],
    ]);

    expect(app(DataHorizon::class)->firstDay($tenant->id))->toBe('2025-03-04');

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2024-11-30', 'outlet_id' => 'a', 'net_sales' => 10],
    ]);

    expect(app(DataHorizon::class)->firstDay($tenant->id))->toBe('2025-03-04');

    pipelineRun($tenant->id, 'succeeded');

    expect(app(DataHorizon::class)->firstDay($tenant->id))->toBe('2024-11-30');
});

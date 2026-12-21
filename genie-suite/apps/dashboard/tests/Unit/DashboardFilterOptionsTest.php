<?php

use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilterOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('outlet filter region is region_name and ignores override_region', function () {
    $tenant = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        [
            'source_outlet_id' => '110008',
            'outlet_name' => 'KLCC',
            'display_name' => 'KLCC',
            'region_name' => 'Central',
            'override_region' => 'Klang Valley',
        ],
        [
            'source_outlet_id' => '110010',
            'outlet_name' => 'No Region',
            'region_name' => null,
            'override_region' => 'SELANGOR',
        ],
    ]);

    $outlets = collect(DashboardFilterOptions::toArray(may2026DashboardFilters($tenant->id))['outlets'])->keyBy('id');

    expect($outlets->get('110008'))
        ->region->toBe('Central')
        ->and($outlets->get('110010'))
        ->region->toBeNull();
});

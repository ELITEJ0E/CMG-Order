<?php

use App\Models\Core\BatchWatermark;
use App\Models\Tenant;
use App\Services\AiData\AiDataGrants;
use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
});

test('the map is the grant\'s Tenant\'s outlets and products by Mask Token, in the gateway\'s shape', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => '140001', 'outlet_name' => 'Bangsar Outlet', 'display_name' => 'Bangsar'],
        ['source_outlet_id' => '140002', 'outlet_name' => 'Ipoh Outlet', 'display_name' => ' '],
    ]);
    seedDimOutletGeo($tenant->id, [
        ['source_outlet_id' => '140001', 'latitude' => 3.1291, 'longitude' => 101.6710, 'postcode_normalized' => '59100'],
    ]);
    seedDimProduct($tenant->id, [
        'product_key' => 'p-77', 'source_product_code' => 'SKU-77',
        'source_product_name' => 'Nasi Lemak Special', 'product_name' => 'Nasi Lemak',
    ]);
    seedDimOutlets($other->id, [['source_outlet_id' => '900001', 'outlet_name' => 'Other Tenant Outlet']]);
    seedDimProduct($other->id, ['product_key' => 'p-other', 'source_product_code' => 'SKU-OTHER']);

    $response = $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/masking/map');

    $tokens = app(MaskToken::class);
    $response->assertOk()->assertExactJson([
        'tenant_id' => $tenant->id,
        'tokens' => 3,
        'map' => [
            $tokens->for($tenant->id, EntityKind::Outlet, '140001') => [
                'name' => 'Bangsar',
                'postcode' => '59100',
                'coordinate' => ['latitude' => '3.129100', 'longitude' => '101.671000'],
            ],
            // A blank display name falls back to the outlet's own name.
            $tokens->for($tenant->id, EntityKind::Outlet, '140002') => [
                'name' => 'Ipoh Outlet',
                'postcode' => null,
                'coordinate' => null,
            ],
            $tokens->for($tenant->id, EntityKind::Product, 'SKU-77') => [
                'name' => 'Nasi Lemak Special',
            ],
        ],
    ]);
});

test('the map refuses another Tenant\'s id, so no cache can hold one Tenant\'s names under another\'s', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [['source_outlet_id' => '140001', 'outlet_name' => 'Bangsar']]);
    $grant = grantFor($tenant);

    $this->withToken($grant)->getJson("/api/ai/v1/masking/map?tenant_id={$other->id}")
        ->assertForbidden()
        ->assertJsonPath('message', 'This grant is for another Tenant.');
    $this->withToken($grant)->getJson("/api/ai/v1/masking/map?tenant_id={$tenant->id}")
        ->assertOk()
        ->assertJsonPath('tokens', 1);
});

test('the map is read once per batch build: a renamed outlet shows once the nightly build has run', function () {
    $tenant = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [['source_outlet_id' => '140001', 'outlet_name' => 'Bangsar']]);
    seedBatchWatermark($tenant->id, '2026-10-21');
    $grant = grantFor($tenant);
    $name = 'map.'.app(MaskToken::class)->for($tenant->id, EntityKind::Outlet, '140001').'.name';

    $this->withToken($grant)->getJson('/api/ai/v1/masking/map')->assertJsonPath($name, 'Bangsar');

    warehouseConnection()->table('core.dim_outlets')
        ->where('tenant_id', $tenant->id)
        ->update(['display_name' => 'Bangsar Baru']);
    $this->withToken($grant)->getJson('/api/ai/v1/masking/map')->assertJsonPath($name, 'Bangsar');

    // The nightly build rebuilds the dims, then the Watermark, last.
    BatchWatermark::inWarehouse(TEST_WAREHOUSE)->where('tenant_id', $tenant->id)->update(['refreshed_at' => now()->addHour()]);
    $this->withToken($grant)->getJson('/api/ai/v1/masking/map')->assertJsonPath($name, 'Bangsar Baru');
});

test('prepare has nothing to prepare and answers with the grant\'s Tenant\'s counts', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => '140001', 'outlet_name' => 'Bangsar'],
        ['source_outlet_id' => '140002', 'outlet_name' => 'Ipoh'],
    ]);
    seedDimProduct($tenant->id, ['product_key' => 'p-77', 'source_product_code' => 'SKU-77']);
    $grant = grantFor($tenant);
    $counts = ['results' => [['tenant_id' => $tenant->id, 'outlets' => 2, 'products' => 1, 'tokens' => 3]]];

    // The AI Engine sends no tenant_id (the grant names the Tenant), and no body at all.
    $this->withToken($grant)->postJson('/api/ai/v1/masking/prepare')->assertOk()->assertExactJson($counts);
    $this->withToken($grant)->postJson('/api/ai/v1/masking/prepare', ['tenant_id' => $tenant->id])
        ->assertOk()
        ->assertExactJson($counts);
    $this->withToken($grant)->postJson('/api/ai/v1/masking/prepare', ['tenant_id' => $other->id])
        ->assertForbidden();
});

test('the AI routes are rate limited per Tenant, across its grants', function () {
    config(['ai_engine.data_api.per_minute' => 2]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/masking/map')->assertOk();
    $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/masking/map')->assertOk();
    $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/masking/map')->assertTooManyRequests();
    $this->withToken(grantFor($other))->getJson('/api/ai/v1/masking/map')->assertOk();
});

test('with no limit set, the AI routes are not rate limited', function () {
    config(['ai_engine.data_api.per_minute' => null]);
    $tenant = Tenant::factory()->create();

    foreach (range(1, 3) as $request) {
        $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/masking/map')->assertOk();
    }
});

test('without a live grant the AI routes answer one 401, whatever was wrong', function (string $case) {
    $tenant = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [['source_outlet_id' => '140001', 'outlet_name' => 'Bangsar']]);
    $grant = grantFor($tenant);

    $bearer = match ($case) {
        'no bearer' => null,
        'a made-up token' => bin2hex(random_bytes(32)),
        'an expired grant' => $grant,
        'a revoked grant' => $grant,
    };
    if ($case === 'an expired grant') {
        $this->travel(5)->minutes();
    }
    if ($case === 'a revoked grant') {
        app(AiDataGrants::class)->revoke($grant);
    }
    $request = $bearer === null ? $this : $this->withToken($bearer);

    $request->getJson('/api/ai/v1/masking/map')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with(['no bearer', 'a made-up token', 'an expired grant', 'a revoked grant']);

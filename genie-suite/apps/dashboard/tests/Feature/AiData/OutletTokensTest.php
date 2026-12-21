<?php

use App\Models\Tenant;
use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;
use App\Services\AiData\TenantRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
});

/** The validation errors resolving these tokens raises, or [] when it doesn't. */
function outletTokenErrors(int $tenantId, array $tokens): array
{
    try {
        app(TenantRoster::class)->outletIds($tenantId, $tokens);

        return [];
    } catch (ValidationException $e) {
        return $e->errors();
    }
}

test('outlet tokens resolve to the Tenant\'s own outlet ids', function () {
    $tenant = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [
        ['source_outlet_id' => '140001'],
        ['source_outlet_id' => '140002'],
    ]);
    $tokens = app(MaskToken::class);

    expect(app(TenantRoster::class)->outletIds($tenant->id, [
        $tokens->for($tenant->id, EntityKind::Outlet, '140002'),
        $tokens->for($tenant->id, EntityKind::Outlet, '140001'),
    ]))->toBe(['140002', '140001']);
});

test('another Tenant\'s outlet token is refused exactly as a made-up one is', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    seedDimOutlets($tenant->id, [['source_outlet_id' => '140001']]);
    seedDimOutlets($other->id, [['source_outlet_id' => '900001']]);
    $tokens = app(MaskToken::class);

    $foreign = outletTokenErrors($tenant->id, [$tokens->for($other->id, EntityKind::Outlet, '900001')]);
    $madeUp = outletTokenErrors($tenant->id, ['outlet_000000000000']);

    expect($foreign)->toBe(['outlet_tokens.0' => ['The outlet token is not one of this Tenant\'s outlets.']])
        ->and($madeUp)->toBe($foreign);
});

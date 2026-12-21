<?php

use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\AiEngine\AiEngineBearer;

test('ai engine bearer mints jwt with tenant_id and user sub', function () {
    config([
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.tenant_bearer.ttl_seconds' => 300,
    ]);

    $user = User::factory()->make(['id' => 17, 'tenant_id' => 42]);
    $this->actingAs($user);

    $token = app(AiEngineBearer::class)->mint(new DashboardFilters(tenantId: 42));

    [$header, $payload, $signature] = explode('.', $token);

    expect($header)->not->toBeEmpty()
        ->and($payload)->not->toBeEmpty()
        ->and($signature)->not->toBeEmpty();

    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['tenant_id'])->toBe(42)
        ->and($claims['user_id'])->toBe(17)
        ->and($claims['sub'])->toBe(17)
        ->and($claims['exp'])->toBeGreaterThan($claims['iat']);
});

test('ai engine bearer mints explicit user_id without authenticated user', function () {
    config([
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.tenant_bearer.ttl_seconds' => 300,
    ]);

    $token = app(AiEngineBearer::class)->mint(new DashboardFilters(tenantId: 42), 17);

    [, $payload] = explode('.', $token);
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['tenant_id'])->toBe(42)
        ->and($claims['user_id'])->toBe(17)
        ->and($claims['sub'])->toBe(17);
});

test('ai engine bearer omits sub when no authenticated user', function () {
    config([
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.tenant_bearer.ttl_seconds' => 300,
    ]);

    $token = app(AiEngineBearer::class)->mint(new DashboardFilters(tenantId: 42));

    [, $payload] = explode('.', $token);
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    expect($claims['tenant_id'])->toBe(42)
        ->and($claims)->not->toHaveKey('user_id')
        ->and($claims)->not->toHaveKey('sub');
});

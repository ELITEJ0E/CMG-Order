<?php

use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Context;
use Illuminate\Testing\TestResponse;

/*
 * The admin API's sign-in: the Back Office's service token, then the Tenant it names, which must have the POS.
 * GET /tenant is the endpoint that proves the chain.
 */

beforeEach(function () {
    $this->keycloak = fakeBackOffice();
});

/**
 * Asserts the response is the problem the sign-in answers with.
 */
function assertRefused(TestResponse $response, int $status, string $code): TestResponse
{
    return $response->assertStatus($status)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['status' => $status, 'code' => $code]);
}

test('the Back Office gets the Tenant it names, as Keycloak describes it', function () {
    adminGet('tenant', adminHeaders())
        ->assertOk()
        ->assertExactJson(['tenant_id' => 3, 'name' => 'Hungry House', 'entitlements' => ['dashboard', 'cdp', 'mobile_app', 'pos']]);

    expect(Context::get('tenant_id'))->toBe(3);
});

test('a request without the Back Office\'s token is invalid_token', function (Closure $headers) {
    assertRefused(adminGet('tenant', $headers()), 401, 'invalid_token')
        ->assertHeader('WWW-Authenticate', 'Bearer');
})->with([
    'no token' => [fn () => ['Genie-Tenant-Id' => '3']],
    'another client\'s' => [fn () => adminHeaders(headers: ['Authorization' => 'Bearer '.backOfficeToken(client: 'genie-pos')])],
    'for another audience' => [fn () => adminHeaders(headers: ['Authorization' => 'Bearer '.backOfficeToken(audience: 'cdp-api')])],
    'expired' => [fn () => adminHeaders(headers: ['Authorization' => 'Bearer '.backOfficeToken(overrides: ['exp' => time() - 120])])],
    'not signed by Keycloak' => [fn () => adminHeaders(headers: ['Authorization' => 'Bearer '.FakeKeycloak::jwt(['azp' => 'backoffice'])])],
]);

test('a request without a valid Tenant header is invalid_request', function (?string $tenant) {
    assertRefused(adminGet('tenant', array_filter([...adminHeaders(), 'Genie-Tenant-Id' => $tenant])), 400, 'invalid_request');
})->with(['missing' => [null], 'not a number' => ['three'], 'zero' => ['0'], 'padded' => ['03'], 'too long' => ['1234567890123456789']]);

test('a Tenant without the POS, disabled or unknown is pos_not_entitled', function (int $tenantId) {
    FakeOrganizations::install([
        FakeOrganizations::organization(3, 'Hungry House', ['pos'], enabled: false),
        FakeOrganizations::organization(2, 'Space Burger', ['cdp']),
        FakeOrganizations::organization(40, 'Forty', ['pos']),
    ]);

    assertRefused(adminGet('tenant', adminHeaders($tenantId)), 403, 'pos_not_entitled');
})->with(['without the POS' => [2], 'disabled' => [3], 'unknown, though Keycloak matches another loosely' => [4]]);

test('the Tenant\'s Organization is read at most once per 5 minutes', function () {
    adminGet('tenant', adminHeaders())->assertOk();
    adminGet('tenant', adminHeaders())->assertOk();
    expect(FakeOrganizations::reads())->toBe(1);

    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    adminGet('tenant', adminHeaders())->assertOk();
    expect(FakeOrganizations::reads())->toBe(2);
});

test('a Tenant that loses the POS is refused once its answer is due again', function () {
    adminGet('tenant', adminHeaders())->assertOk();

    FakeOrganizations::install([FakeOrganizations::organization(3, 'Hungry House', ['dashboard'])]);
    adminGet('tenant', adminHeaders())->assertOk();

    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    assertRefused(adminGet('tenant', adminHeaders()), 403, 'pos_not_entitled');
});

test('while Keycloak is unreachable, the last answer is used for 5 minutes more, then the request is service_unavailable', function () {
    adminGet('tenant', adminHeaders())->assertOk();

    FakeOrganizations::unreachable();
    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    adminGet('tenant', adminHeaders())->assertOk();

    $this->travel(TenantDirectory::STALE_SECONDS)->seconds();
    assertRefused(adminGet('tenant', adminHeaders()), 503, 'service_unavailable');
});

test('a Tenant never read is service_unavailable while Keycloak is unreachable', function () {
    FakeOrganizations::unreachable();

    assertRefused(adminGet('tenant', adminHeaders()), 503, 'service_unavailable');
});

test('a token is service_unavailable when Keycloak\'s keys cannot be fetched to check it', function () {
    FakeKeycloak::install(app())->unreachable();

    assertRefused(adminGet('tenant', adminHeaders()), 503, 'service_unavailable');
});

test('the rate limit counts per Tenant', function () {
    config(['pos.admin_api.requests_per_minute' => 2]);
    FakeOrganizations::install([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Four', ['pos']),
    ]);

    adminGet('tenant', adminHeaders())->assertOk();
    adminGet('tenant', adminHeaders())->assertOk();
    assertRefused(adminGet('tenant', adminHeaders()), 429, 'too_many_requests')
        ->assertHeader('Retry-After');

    adminGet('tenant', adminHeaders(4))->assertOk();
});

test('a refused request is not counted against the Tenant', function () {
    config(['pos.admin_api.requests_per_minute' => 1]);

    adminGet('tenant', adminHeaders(headers: ['Authorization' => 'Bearer '.backOfficeToken(client: 'genie-pos')]))->assertUnauthorized();
    adminGet('tenant', adminHeaders())->assertOk();
});

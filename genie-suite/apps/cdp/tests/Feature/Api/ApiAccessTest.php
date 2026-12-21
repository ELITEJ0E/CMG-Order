<?php

use App\Models\Tenant;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Testing\FakeKeycloak;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => fakeGeniePos());

function lookup(array $headers): TestResponse
{
    return test()->getJson('/api/v1/members/lookup?phone=0123456789&outlet_id=OUT-12', $headers);
}

function organizationReads(): int
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), '/organizations'))->count();
}

test('a request without a token, or with a bad one, is 401', function (Closure $headers) {
    lookup($headers())
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJson(['status' => 401, 'code' => 'unauthenticated']);
})->with([
    'no token' => [fn () => ['Genie-Tenant-Id' => '3']],
    'another client' => [fn () => posHeaders(headers: ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(client: 'dashboard')])],
    'another audience' => [fn () => posHeaders(headers: ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(audience: 'portal-api')])],
    'expired' => [fn () => posHeaders(headers: ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(overrides: ['exp' => time() - 120])])],
]);

test('a request without a valid Tenant header is 400', function (?string $tenant) {
    lookup(array_filter([...posHeaders(), 'Genie-Tenant-Id' => $tenant]))
        ->assertStatus(400)
        ->assertJson(['code' => 'invalid_request']);
})->with(['missing' => [null], 'not a number' => ['three'], 'zero' => ['0'], 'padded' => ['03']]);

test('a Tenant without the CDP, disabled or unknown is 403', function (int $tenantId) {
    fakeOrganizations([organization(3, 'Hungry House', enabled: false), organization(1000, 'Genie', ['dashboard']), organization(30, 'Thirty')]);

    lookup(posHeaders($tenantId))
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['status' => 403, 'code' => 'cdp_not_entitled']);
})->with(['without the CDP' => [1000], 'disabled' => [3], 'unknown, though Keycloak matches another loosely' => [4]]);

test('a Tenant the CDP has never seen gets its row, named as in Keycloak', function () {
    expect(Tenant::query()->find(3))->toBeNull();

    lookup(posHeaders())->assertNotFound();

    expect(Tenant::query()->find(3)?->name)->toBe('Hungry House');
});

test('the Organization is read at most once per 5 minutes', function () {
    lookup(posHeaders())->assertNotFound();
    lookup(posHeaders())->assertNotFound();
    expect(organizationReads())->toBe(1);

    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    lookup(posHeaders())->assertNotFound();
    expect(organizationReads())->toBe(2);
});

test('while Keycloak is unreachable, the last answer is used for 5 minutes more, then the request is 503', function () {
    lookup(posHeaders())->assertNotFound();

    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    lookup(posHeaders())->assertNotFound();

    $this->travel(TenantDirectory::STALE_SECONDS)->seconds();
    lookup(posHeaders())
        ->assertStatus(503)
        ->assertJson(['code' => 'service_unavailable']);
});

test('the request ID is echoed, in the problem too, and made up when absent', function () {
    $id = (string) Str::uuid();

    lookup(posHeaders(headers: ['Genie-Request-Id' => $id]))
        ->assertHeader('Genie-Request-Id', $id)
        ->assertJson(['request_id' => $id]);

    expect(Str::isUuid(lookup(posHeaders(headers: ['Genie-Request-Id' => 'not-a-uuid']))->headers->get('Genie-Request-Id')))->toBeTrue();
});

test('an unknown path under the API is a problem too', function () {
    $this->getJson('/api/v1/nothing', posHeaders())
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['code' => 'not_found']);
});

test('the rate limit counts per Tenant', function () {
    config(['cdp.pos_api.requests_per_minute' => 2]);
    fakeOrganizations([organization(3, 'Hungry House'), organization(4, 'Four')]);

    lookup(posHeaders())->assertNotFound();
    lookup(posHeaders())->assertNotFound();
    lookup(posHeaders())
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJson(['code' => 'rate_limited']);

    lookup(posHeaders(4))->assertNotFound();
});

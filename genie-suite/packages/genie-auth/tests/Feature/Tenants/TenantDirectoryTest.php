<?php

use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\DirectoryTenant;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Genie\Auth\Tenants\TenantFetched;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config(['genie-auth.directory' => ['client_id' => 'pos-admin', 'client_secret' => 'pos-admin-secret', 'admin_url' => null, 'cache_prefix' => null]]);
    $this->keycloak = FakeOrganizations::install([
        FakeOrganizations::organization(3, 'Hungry House', ['dashboard', 'cdp', 'pos']),
        FakeOrganizations::organization(30, 'Thirty', ['pos']),
    ]);
});

function directory(): TenantDirectory
{
    return app(TenantDirectory::class);
}

/**
 * Drop the beforeEach's fake, for a test whose Keycloak answers otherwise: Laravel's HTTP fake keeps its first stubs.
 */
function keycloakAnswers(): void
{
    Http::swap(new Factory);
}

it('finds a Tenant by its exact tenant_id, read as the app\'s service account', function () {
    $tenant = directory()->find(3);

    expect($tenant)->toEqual(new DirectoryTenant(3, 'Hungry House', true, ['dashboard', 'cdp', 'pos']));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://idp.test/realms/genie/protocol/openid-connect/token'
        && $request['grant_type'] === 'client_credentials' && $request['client_id'] === 'pos-admin' && $request['client_secret'] === 'pos-admin-secret');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://idp.test/admin/realms/genie/organizations?q=tenant_id%3A3&briefRepresentation=false'
        && $request->hasHeader('Authorization', 'Bearer admin-token'));
});

it('finds no Tenant when only another Tenant\'s ID matches loosely', function () {
    $this->keycloak->replace([FakeOrganizations::organization(30, 'Thirty', ['pos'])]);

    expect(directory()->find(3))->toBeNull();
});

it('fakes Keycloak once per test: installing it again replaces its Organizations', function () {
    FakeOrganizations::install([FakeOrganizations::organization(3, 'Hungry House', ['dashboard'])]);

    expect(directory()->find(3)?->isEntitledTo(Entitlement::Pos))->toBeFalse();
});

it('reads the Admin API where the config says, when it is not the issuer\'s', function () {
    config(['genie-auth.directory.admin_url' => 'https://admin.idp.test/admin/realms/genie/']);

    directory()->find(3);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://admin.idp.test/admin/realms/genie/organizations?'));
});

it('reads an Organization at most once per 5 minutes, unknown Tenants too', function () {
    directory()->find(3);
    directory()->find(3);
    directory()->find(4);
    directory()->find(4);
    expect(FakeOrganizations::reads())->toBe(2);

    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    directory()->find(3);
    expect(FakeOrganizations::reads())->toBe(3);
});

it('uses the last answer for 5 minutes more while Keycloak is unreachable, then gives up', function () {
    Log::spy();
    directory()->find(3);

    FakeOrganizations::unreachable();
    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    expect(directory()->find(3)?->name)->toBe('Hungry House');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['tenant_id'] === 3)->once();

    $this->travel(TenantDirectory::STALE_SECONDS)->seconds();
    directory()->find(3);
})->throws(TenantDirectoryUnavailable::class, 'Keycloak is unreachable');

it('gives up at once when Keycloak is unreachable and it has no answer yet', function () {
    FakeOrganizations::unreachable();

    directory()->find(3);
})->throws(TenantDirectoryUnavailable::class, 'Keycloak is unreachable');

it('gives up when Keycloak refuses the service account', function () {
    keycloakAnswers();
    Http::fake(['*/protocol/openid-connect/token' => Http::response(['error' => 'unauthorized_client'], 401)]);

    directory()->find(3);
})->throws(TenantDirectoryUnavailable::class, 'Keycloak refused the service account pos-admin (401).');

it('gives up when Keycloak refuses to list Organizations', function () {
    keycloakAnswers();
    Http::fake([
        '*/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token', 'expires_in' => 300]),
        '*/organizations*' => Http::response(['error' => 'forbidden'], 403),
    ]);

    directory()->find(3);
})->throws(TenantDirectoryUnavailable::class, 'Keycloak refused GET organizations (403).');

it('fetches a new token once when Keycloak no longer takes the cached one', function () {
    keycloakAnswers();
    Http::fake([
        '*/protocol/openid-connect/token' => Http::sequence()
            ->push(['access_token' => 'revoked-token', 'expires_in' => 300])
            ->push(['access_token' => 'new-token', 'expires_in' => 300]),
        '*/organizations*' => fn (Request $request) => $request->hasHeader('Authorization', 'Bearer new-token')
            ? Http::response([FakeOrganizations::organization(3, 'Hungry House', ['pos'])])
            : Http::response(['error' => 'invalid_token'], 401),
    ]);

    expect(directory()->find(3)?->isEntitledTo(Entitlement::Pos))->toBeTrue();
    Http::assertSentCount(4);
});

it('tells the app each time it reads a Tenant from Keycloak, never for a cached answer or an unknown Tenant', function () {
    Event::fake([TenantFetched::class]);

    directory()->find(3);
    directory()->find(3);
    directory()->find(4);

    Event::assertDispatchedTimes(TenantFetched::class, 1);
    Event::assertDispatched(TenantFetched::class, fn (TenantFetched $event): bool => $event->tenant->id === 3 && $event->tenant->name === 'Hungry House');
});

it('keeps each app\'s answers and token under its own prefix, by default its client ID', function () {
    directory()->find(3);

    expect(Cache::has('pos-admin:tenant-directory:3'))->toBeTrue()
        ->and(Cache::get('pos-admin:keycloak-admin-token'))->toBe('admin-token');

    config(['genie-auth.directory.client_id' => 'cdp-admin', 'genie-auth.directory.cache_prefix' => 'cdp']);
    directory()->find(3);

    expect(Cache::has('cdp:tenant-directory:3'))->toBeTrue()
        ->and(FakeOrganizations::reads())->toBe(2);
});

it('needs the app\'s service account to be configured', function () {
    config(['genie-auth.directory.client_id' => null]);

    directory();
})->throws(LogicException::class, 'genie-auth.directory.client_id');

it('counts a Tenant as entitled only while it is active', function () {
    $tenant = new DirectoryTenant(3, 'Hungry House', true, ['cdp', 'pos']);
    $disabled = new DirectoryTenant(3, 'Hungry House', false, ['cdp', 'pos']);

    expect($tenant->isEntitledTo(Entitlement::Pos))->toBeTrue()
        ->and($tenant->isEntitledTo(Entitlement::MobileApp))->toBeFalse()
        ->and($disabled->isEntitledTo(Entitlement::Pos))->toBeFalse();
});

it('names a Tenant by its tenant_name, else its Organization, else its ID', function (array $organization, string $name) {
    expect(DirectoryTenant::fromOrganization(3, $organization)->name)->toBe($name);
})->with([
    'tenant_name' => [['name' => 'hungry-house', 'attributes' => ['tenant_name' => ['Hungry House']]], 'Hungry House'],
    'the Organization' => [['name' => 'hungry-house', 'attributes' => []], 'hungry-house'],
    'neither' => [['attributes' => ['tenant_name' => ['']]], 'Tenant 3'],
]);

it('reads entitlements and enabled defensively', function () {
    $tenant = DirectoryTenant::fromOrganization(3, ['enabled' => 'true', 'attributes' => ['entitlements' => ['pos', 7, null]]]);

    expect($tenant->enabled)->toBeFalse()
        ->and($tenant->entitlements)->toBe(['pos']);
});

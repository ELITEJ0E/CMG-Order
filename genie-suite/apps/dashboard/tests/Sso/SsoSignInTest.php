<?php

use App\Models\Tenant;
use App\Models\User;
use Genie\Auth\Http\SsoController;
use Genie\Auth\Testing\FakeKeycloak;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The discovery document is cached after the first request, so it is queued once.
    $this->keycloak = FakeKeycloak::install($this->app)->discovery();
});

/**
 * Run the redirect and callback against the fake Keycloak with the given userinfo and Dashboard roles.
 *
 * @param  array<string, mixed>  $userinfo
 * @param  list<string>  $roles
 */
function signInThroughKeycloak(array $userinfo = [], array $roles = ['viewer']): TestResponse
{
    $redirect = test()->get('/auth/sso/redirect');
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
    test()->keycloak->token(FakeKeycloak::clientRoles('dashboard', $roles))->userinfo($userinfo);

    return test()->get("/auth/sso/callback?code=abc&state={$query['state']}");
}

test('login goes to the Keycloak sign-in', function () {
    $this->get('/login')->assertRedirect('/auth/sso/redirect');
});

test('password and two-factor routes are not available', function () {
    $user = User::factory()->create();

    $this->get('/forgot-password')->assertNotFound();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertNotFound();
    $this->actingAs($user)->put('/user/password', [])->assertNotFound();
    $this->actingAs($user)->post('/user/two-factor-authentication')->assertNotFound();
});

test('a first sign-in creates the user and the Tenant with the Organization\'s Tenant ID', function () {
    $response = signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'));

    $response->assertRedirect('/');
    $user = User::query()->where('idp_subject', 'kc-user-1')->sole();
    expect($user->tenant_id)->toBe(77)
        ->and($user->email)->toBe('owner@genie.test')
        ->and($user->name)->toBe('Aina Owner')
        ->and($user->password)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Tenant::query()->find(77)?->tenant_name)->toBe('Nasi Co');
    $this->assertAuthenticatedAs($user);
});

test('a later sign-in updates the same user', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));
    $this->post('/logout');

    signInThroughKeycloak([...FakeKeycloak::claims(tenantId: 77), 'name' => 'Aina Rahman']);

    expect(User::query()->where('idp_subject', 'kc-user-1')->sole()->name)->toBe('Aina Rahman')
        ->and(User::query()->where('email', 'owner@genie.test')->count())->toBe(1);
});

test('a sign-in takes the Tenant\'s name from its Organization, where it may have been renamed', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'));
    $this->post('/logout');

    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co Group'));

    expect(Tenant::query()->find(77)->tenant_name)->toBe('Nasi Co Group');
});

test('an existing local user is linked by verified email', function () {
    $tenant = Tenant::factory()->create();
    $local = User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'owner@genie.test']);

    signInThroughKeycloak(FakeKeycloak::claims(tenantId: $tenant->id))->assertRedirect('/');

    expect($local->refresh()->idp_subject)->toBe('kc-user-1');
    $this->assertAuthenticatedAs($local);
});

test('an existing local user is not linked by an unverified email', function () {
    $tenant = Tenant::factory()->create();
    $local = User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'owner@genie.test']);

    signInThroughKeycloak([...FakeKeycloak::claims(tenantId: $tenant->id), 'email_verified' => false])
        ->assertForbidden()
        ->assertSee('Verify your email');

    expect($local->refresh()->idp_subject)->toBeNull();
    $this->assertGuest();
});

test('a user from another Tenant is refused', function () {
    $other = Tenant::factory()->create();
    User::factory()->create(['tenant_id' => $other->id, 'email' => 'owner@genie.test']);

    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77))
        ->assertForbidden()
        ->assertSee('another Tenant');
    $this->assertGuest();
});

test('a Tenant without the dashboard entitlement is refused', function () {
    signInThroughKeycloak(FakeKeycloak::claims(entitlements: ['cdp'], tenantId: 77))
        ->assertForbidden()
        ->assertSee('does not have access');

    expect(User::query()->where('email', 'owner@genie.test')->exists())->toBeFalse()
        ->and(Tenant::query()->find(77))->toBeNull();
});

test('a user without a Dashboard role is refused', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77), roles: [])
        ->assertForbidden()
        ->assertSee('do not have a role');

    expect(User::query()->where('email', 'owner@genie.test')->exists())->toBeFalse();
    $this->assertGuest();
});

test('the Keycloak back-channel logout ends the Dashboard session', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));
    $this->get(sharedPropsPage())->assertInertia(fn ($page) => $page->where('auth.user.email', 'owner@genie.test'));
    $this->keycloak->jwks();

    $this->post('/auth/sso/backchannel-logout', ['logout_token' => FakeKeycloak::logoutToken('dashboard')])->assertOk();

    $this->get(sharedPropsPage())->assertInertia(fn ($page) => $page->where('auth.user', null));
    $this->assertGuest();
});

test('signing out from an Inertia visit ends the Keycloak session', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));

    $response = $this->post('/logout', [], ['X-Inertia' => 'true']);

    $response->assertStatus(409);
    parse_str((string) parse_url($response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $query);
    expect($response->headers->get('X-Inertia-Location'))->toStartWith(FakeKeycloak::ISSUER.'/protocol/openid-connect/logout?')
        ->and($query['id_token_hint'])->toBe('id-token-123')
        ->and(session()->has(SsoController::SESSION_ID_TOKEN))->toBeFalse();
    $this->assertGuest();
});

test('pages tell the UI that Keycloak owns the account', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));

    $this->get(sharedPropsPage())->assertInertia(fn ($page) => $page
        ->where('auth.mode', 'sso')
        ->where('auth.accountUrl', FakeKeycloak::ISSUER.'/account')
        ->where('auth.user.email', 'owner@genie.test')
        ->where('auth.user.role', 'Viewer'));
});

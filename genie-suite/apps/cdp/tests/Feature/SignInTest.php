<?php

use App\Models\Tenant;
use App\Models\User;
use Genie\Auth\Testing\FakeKeycloak;

test('a first sign-in creates the Tenant with the Organization\'s Tenant ID, then the user', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'))->assertRedirect('/');

    $user = User::query()->where('idp_subject', 'kc-user-1')->sole();
    expect($user->tenant_id)->toBe(77)
        ->and($user->email)->toBe('owner@genie.test')
        ->and($user->name)->toBe('Aina Owner')
        ->and(Tenant::query()->find(77)?->name)->toBe('Nasi Co');
    $this->assertAuthenticatedAs($user);
    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Home'));
});

test('a later sign-in reuses the user and Tenant and refreshes their names', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'));
    $this->post('/logout');

    signInThroughKeycloak([...FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co Sdn Bhd'), 'name' => 'Aina Rahman'])->assertRedirect('/');

    expect(User::query()->where('idp_subject', 'kc-user-1')->sole()->name)->toBe('Aina Rahman')
        ->and(Tenant::query()->whereKey(77)->sole()->name)->toBe('Nasi Co Sdn Bhd');
});

test('an account already in another Tenant is refused', function () {
    User::factory()->for(Tenant::factory()->create(['id' => 5]))->create(['idp_subject' => 'kc-user-1']);

    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77))
        ->assertForbidden()
        ->assertSee('another Tenant');

    expect(User::query()->where('idp_subject', 'kc-user-1')->sole()->tenant_id)->toBe(5)
        ->and(Tenant::query()->find(77))->toBeNull();
    $this->assertGuest();
});

test('a Tenant without the cdp entitlement is refused', function () {
    signInThroughKeycloak(FakeKeycloak::claims(entitlements: ['dashboard'], tenantId: 77))
        ->assertForbidden()
        ->assertSee('does not have access');

    expect(User::query()->exists())->toBeFalse()
        ->and(Tenant::query()->exists())->toBeFalse();
    $this->assertGuest();
});

test('a user without a CDP role is refused', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77), roles: [])
        ->assertForbidden()
        ->assertSee('do not have a role');

    expect(User::query()->exists())->toBeFalse();
    $this->assertGuest();
});

test('the Keycloak back-channel logout ends the CDP session', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));
    $this->get('/members')->assertOk();
    $this->keycloak->jwks();

    $this->post('/auth/sso/backchannel-logout', ['logout_token' => FakeKeycloak::logoutToken('cdp')])->assertOk();

    $this->get('/members')->assertRedirect('/auth/sso/redirect');
    $this->assertGuest();
});

test('signing out ends the Keycloak session', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77));

    $response = $this->post('/logout', [], ['X-Inertia' => 'true']);

    $response->assertStatus(409);
    expect($response->headers->get('X-Inertia-Location'))->toStartWith(FakeKeycloak::ISSUER.'/protocol/openid-connect/logout?');
    $this->assertGuest();
});

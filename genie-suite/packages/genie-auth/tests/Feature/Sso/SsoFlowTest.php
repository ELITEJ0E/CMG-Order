<?php

use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Http\SsoController;
use Genie\Auth\Identity;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Tests\Fakes\RecordingProvisioner;
use Genie\Auth\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;

beforeEach(function () {
    $this->keycloak = FakeKeycloak::install($this->app, TestCase::ISSUER);
    $this->provisioner = new RecordingProvisioner;
    $this->app->instance(ProvisionsUsers::class, $this->provisioner);
});

function startSignIn(): string
{
    test()->keycloak->discovery();
    $response = test()->get('/auth/sso/redirect');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['state'];
}

it('sends the user to Keycloak with PKCE', function () {
    $this->keycloak->discovery();

    $response = $this->get('/auth/sso/redirect');

    $response->assertRedirect();
    $location = $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($location)->toStartWith(TestCase::ISSUER.'/protocol/openid-connect/auth?')
        ->and($query)->toMatchArray([
            'client_id' => 'dashboard',
            'redirect_uri' => 'http://localhost/auth/sso/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'code_challenge_method' => 'S256',
        ])
        ->and($query['state'])->not->toBeEmpty()
        ->and($query['code_challenge'])->not->toBeEmpty();
});

it('signs in an entitled user and remembers the ID token for sign-out', function () {
    $state = startSignIn();
    $this->keycloak->token(FakeKeycloak::clientRoles('dashboard', ['viewer', 'not-in-catalogue']))->userinfo();

    $response = $this->get("/auth/sso/callback?code=abc&state={$state}");

    $response->assertRedirect('/');
    $this->assertAuthenticated();
    expect(Identity::current(request())?->tenantId)->toBe(3)
        ->and(session(SsoController::SESSION_ID_TOKEN))->toBe('id-token-123')
        ->and(session(SsoController::SESSION_IDENTITY)['tenantId'])->toBe(3)
        ->and($this->provisioner->provisioned)->toHaveCount(1)
        ->and($this->provisioner->provisioned[0]->roles)->toBe(['viewer', 'not-in-catalogue']);

    $tokenRequest = $this->keycloak->history[1]['request'];
    parse_str((string) $tokenRequest->getBody(), $fields);
    expect($fields)->toMatchArray(['grant_type' => 'authorization_code', 'code' => 'abc'])
        ->and($fields['code_verifier'])->not->toBeEmpty();
});

it('refuses a user whose Tenant is not entitled to this app', function () {
    $state = startSignIn();
    $this->keycloak->token(FakeKeycloak::clientRoles('dashboard', ['viewer']))->userinfo(['genie_organization' => FakeKeycloak::claims(['cdp'])['genie_organization']]);

    $response = $this->get("/auth/sso/callback?code=abc&state={$state}");

    $response->assertForbidden()->assertSee('does not have access to Analytical Dashboard')->assertSee('Sign out');
    $this->assertGuest();
    expect($this->provisioner->provisioned)->toBe([]);
});

it('refuses a user with no role in this product', function (array $roles) {
    $state = startSignIn();
    $this->keycloak->token(FakeKeycloak::clientRoles('dashboard', $roles))->userinfo();

    $this->get("/auth/sso/callback?code=abc&state={$state}")
        ->assertForbidden()
        ->assertSee('You do not have a role in Analytical Dashboard');
    $this->assertGuest();
    expect($this->provisioner->provisioned)->toBe([]);
})->with([
    'no roles' => [[]],
    'only roles outside the catalogue' => [['uma_authorization', 'genie_admin']],
]);

it('refuses a user outside every Tenant organization', function () {
    $state = startSignIn();
    $this->keycloak->token()->userinfo(['genie_organization' => []]);

    $this->get("/auth/sso/callback?code=abc&state={$state}")->assertForbidden()->assertSee('exactly one Tenant');
    $this->assertGuest();
});

it('restarts sign-in when the callback state does not match', function () {
    startSignIn();

    $this->get('/auth/sso/callback?code=abc&state=forged')->assertRedirect('/auth/sso/redirect');
    $this->assertGuest();
});

it('shows Keycloak errors instead of signing in', function () {
    $this->keycloak->discovery();

    $this->get('/auth/sso/callback?error=access_denied&error_description=User+cancelled')
        ->assertForbidden()
        ->assertSee('User cancelled');
});

it('ends the Keycloak session on sign-out', function () {
    $this->keycloak->discovery();
    $user = new GenericUser(['id' => 42, 'remember_token' => null]);

    $response = $this->actingAs($user)
        ->withSession([SsoController::SESSION_ID_TOKEN => 'id-token-123'])
        ->post('/logout');

    $location = $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($location)->toStartWith(TestCase::ISSUER.'/protocol/openid-connect/logout?')
        ->and($query)->toBe([
            'client_id' => 'dashboard',
            'id_token_hint' => 'id-token-123',
            'post_logout_redirect_uri' => 'http://localhost',
        ]);
    $this->assertGuest();
});

it('rejects a discovery document for another issuer', function () {
    $this->withoutExceptionHandling();
    $this->keycloak->discovery(issuer: 'https://other.test/realms/genie');

    $this->get('/auth/sso/redirect');
})->throws(RuntimeException::class, 'different issuer');

it('hands Inertia visits an external location instead of a cross-origin redirect', function () {
    $this->keycloak->discovery();

    $response = $this->get('/auth/sso/redirect', ['X-Inertia' => 'true']);

    $response->assertStatus(409);
    expect($response->headers->get('X-Inertia-Location'))->toStartWith(TestCase::ISSUER.'/protocol/openid-connect/auth?');
});

it('refuses sign-in when the app cannot provision the user', function () {
    $state = startSignIn();
    $this->keycloak->token(FakeKeycloak::clientRoles('dashboard', ['viewer']))->userinfo();
    $this->app->instance(ProvisionsUsers::class, new class implements ProvisionsUsers
    {
        public function provision(Identity $identity): Authenticatable
        {
            throw new InvalidIdentity('This email already belongs to another Tenant.');
        }
    });

    $this->get("/auth/sso/callback?code=abc&state={$state}")->assertForbidden()->assertSee('another Tenant');
    $this->assertGuest();
});

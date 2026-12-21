<?php

use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Sessions\SsoSessions;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Tests\Fakes\RecordingProvisioner;
use Genie\Auth\Tests\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->keycloak = FakeKeycloak::install($this->app, TestCase::ISSUER);
    $this->app->instance(ProvisionsUsers::class, new RecordingProvisioner);
    Route::middleware('web')->get('/probe', fn () => Auth::check() ? 'signed in' : 'guest');
});

/**
 * Sign in through the fake Keycloak. The discovery document is then cached for an hour.
 */
function signInWithSession(string $sid = 'kc-session-1'): void
{
    test()->keycloak->discovery();
    $redirect = test()->get('/auth/sso/redirect');
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
    test()->keycloak->token(FakeKeycloak::clientRoles('dashboard', ['viewer'], $sid))->userinfo();
    test()->get("/auth/sso/callback?code=abc&state={$query['state']}")->assertRedirect('/');
}

function backchannelLogout(string $token): TestResponse
{
    return test()->post('/auth/sso/backchannel-logout', ['logout_token' => $token]);
}

it('ends the app session of the Keycloak session that logged out', function () {
    signInWithSession();
    $this->get('/probe')->assertSee('signed in');
    $this->keycloak->jwks();

    backchannelLogout(FakeKeycloak::logoutToken('dashboard'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $this->get('/probe')->assertSee('guest');
});

it('leaves other Keycloak sessions signed in', function () {
    signInWithSession('kc-session-1');
    $this->keycloak->jwks();

    backchannelLogout(FakeKeycloak::logoutToken('dashboard', ['sid' => 'kc-session-other']))->assertOk();

    $this->get('/probe')->assertSee('signed in');
});

it('ends every session of the user when the token names no session', function () {
    signInWithSession();
    $this->keycloak->jwks();

    backchannelLogout(FakeKeycloak::logoutToken('dashboard', ['sid' => null]))->assertOk();

    $this->get('/probe')->assertSee('guest');
});

it('fetches the keys again once when Keycloak has rotated them', function () {
    signInWithSession();
    $this->keycloak->jwks()->jwks('rotated-key');

    backchannelLogout(FakeKeycloak::logoutToken('dashboard', keyId: 'rotated-key'))->assertOk();

    $this->get('/probe')->assertSee('guest');
});

it('refuses a logout token that fails verification', function (Closure $token, string $error) {
    signInWithSession();
    $this->keycloak->jwks()->jwks();

    backchannelLogout($token())
        ->assertStatus(400)
        ->assertJson(['error' => 'invalid_request'])
        ->assertJsonPath('error_description', fn (string $description) => str_contains($description, $error));

    $this->get('/probe')->assertSee('signed in');
})->with([
    'forged signature' => [fn () => (function () {
        [$header, $payload, $signature] = explode('.', FakeKeycloak::logoutToken('dashboard'));
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $claims['sid'] = 'someone-else';

        return $header.'.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.'.$signature;
    })(), 'could not be verified'],
    'another issuer' => [fn () => FakeKeycloak::logoutToken('dashboard', issuer: 'https://evil.test/realms/genie'), 'another issuer'],
    'another client' => [fn () => FakeKeycloak::logoutToken('cdp'), 'another client'],
    'no logout event' => [fn () => FakeKeycloak::logoutToken('dashboard', ['events' => ['other' => (object) []]]), 'no logout event'],
    'a nonce' => [fn () => FakeKeycloak::logoutToken('dashboard', ['nonce' => 'n']), 'nonce'],
    'neither sid nor sub' => [fn () => FakeKeycloak::logoutToken('dashboard', ['sid' => null, 'sub' => null]), 'neither'],
    'no iat' => [fn () => FakeKeycloak::logoutToken('dashboard', ['iat' => null]), 'no iat'],
    'expired' => [fn () => FakeKeycloak::logoutToken('dashboard', ['exp' => time() - 120]), 'could not be verified'],
    'issued in the future' => [fn () => FakeKeycloak::logoutToken('dashboard', ['iat' => time() + 600]), 'could not be verified'],
]);

it('tolerates a Keycloak clock slightly ahead of the app', function () {
    signInWithSession();
    $this->keycloak->jwks();

    backchannelLogout(FakeKeycloak::logoutToken('dashboard', ['iat' => time() + 5]))->assertOk();

    $this->get('/probe')->assertSee('guest');
});

it('refuses a request without a logout token', function () {
    backchannelLogout('')->assertStatus(400)->assertJsonPath('error_description', 'The logout_token is missing.');
});

it('needs no CSRF token or session', function () {
    $this->keycloak->discovery()->jwks();

    $response = $this->call('POST', '/auth/sso/backchannel-logout', ['logout_token' => FakeKeycloak::logoutToken('dashboard')]);

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([]);
});

it('ends an SSO session that outlives the SSO lifetime', function () {
    signInWithSession();

    $this->travel(601)->minutes();

    $this->get('/probe')->assertSee('guest');
});

it('forgets the session on sign-out and prunes expired rows at the next sign-in', function () {
    signInWithSession();
    $this->travel(601)->minutes();
    $this->get('/probe');

    // The cached discovery document has expired too, so the second sign-in fetches it again.
    signInWithSession('kc-session-2');

    expect(DB::table(SsoSessions::TABLE)->pluck('sid')->all())->toBe(['kc-session-2']);

    $this->post('/logout');

    expect(DB::table(SsoSessions::TABLE)->count())->toBe(0);
});

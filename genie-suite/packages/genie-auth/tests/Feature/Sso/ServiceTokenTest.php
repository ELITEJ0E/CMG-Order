<?php

use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Socialite\OidcProviderFactory;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Tests\TestCase;
use Genie\Auth\Tokens\ServiceToken;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->keycloak = FakeKeycloak::install($this->app, TestCase::ISSUER);
});

function verifyServiceToken(string $jwt): ServiceToken
{
    $provider = app(OidcProviderFactory::class)->make(Request::create('/'));

    return ServiceToken::verify($jwt, $provider, 'cdp-api', ['genie-pos']);
}

it('accepts a client credentials token for the API from an allowed client', function () {
    $this->keycloak->discovery()->jwks();

    expect(verifyServiceToken(FakeKeycloak::serviceToken())->clientId)->toBe('genie-pos');
});

it('accepts a token whose audience is a single string', function () {
    $this->keycloak->discovery()->jwks();

    expect(verifyServiceToken(FakeKeycloak::serviceToken(overrides: ['aud' => 'cdp-api']))->clientId)->toBe('genie-pos');
});

it('fetches the keys again once when Keycloak has rotated them', function () {
    $this->keycloak->discovery()->jwks()->jwks('rotated-key');

    expect(verifyServiceToken(FakeKeycloak::serviceToken(keyId: 'rotated-key'))->clientId)->toBe('genie-pos');
});

it('says the issuer is unavailable, not that the token is bad, when the keys cannot be fetched', function () {
    $this->keycloak->discovery()->unreachable();

    expect(fn () => verifyServiceToken(FakeKeycloak::serviceToken()))->toThrow(IssuerUnavailable::class);
});

it('refuses a token that fails verification', function (Closure $token, string $error) {
    $this->keycloak->discovery()->jwks()->jwks();

    expect(fn () => verifyServiceToken($token()))->toThrow(InvalidServiceToken::class, $error);
})->with([
    'missing' => [fn () => '', 'missing'],
    'forged signature' => [fn () => (function () {
        [$header, $payload, $signature] = explode('.', FakeKeycloak::serviceToken());
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $claims['azp'] = 'genie-pos-2';

        return $header.'.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.'.$signature;
    })(), 'could not be verified'],
    'unsigned' => [fn () => FakeKeycloak::jwt(['iss' => TestCase::ISSUER, 'aud' => 'cdp-api', 'azp' => 'genie-pos', 'typ' => 'Bearer', 'exp' => time() + 60]), 'could not be verified'],
    'another issuer' => [fn () => FakeKeycloak::serviceToken(issuer: 'https://evil.test/realms/genie'), 'another issuer'],
    'another audience' => [fn () => FakeKeycloak::serviceToken('dashboard-api'), 'another audience'],
    'another client' => [fn () => FakeKeycloak::serviceToken(client: 'cdp'), 'may not call this API'],
    'an ID token' => [fn () => FakeKeycloak::serviceToken(overrides: ['typ' => 'ID']), 'not an access token'],
    'no expiry' => [fn () => FakeKeycloak::serviceToken(overrides: ['exp' => null]), 'no expiry'],
    'expired' => [fn () => FakeKeycloak::serviceToken(overrides: ['exp' => time() - 120]), 'could not be verified'],
    'unknown key' => [fn () => FakeKeycloak::serviceToken(keyId: 'unknown-key'), 'could not be verified'],
]);

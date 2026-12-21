<?php

use Genie\Auth\Tokens\ClientCredentialsToken;
use Genie\Auth\Tokens\TokenUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

function clientCredentials(int $timeout = 5): ClientCredentialsToken
{
    return new ClientCredentialsToken(
        app(Factory::class),
        Cache::store(),
        ClientCredentialsToken::tokenUrl('http://keycloak.test/realms/genie/'),
        'genie-pos',
        'genie-pos-secret',
        'pos:cdp-token',
        $timeout,
    );
}

it('asks the realm\'s token endpoint with the client\'s credentials', function () {
    Http::fake(['http://keycloak.test/realms/genie/protocol/openid-connect/token' => Http::response(['access_token' => 'cdp-token', 'expires_in' => 300])]);

    expect(clientCredentials()->get())->toBe('cdp-token');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->isForm()
        && $request['grant_type'] === 'client_credentials'
        && $request['client_id'] === 'genie-pos'
        && $request['client_secret'] === 'genie-pos-secret');
});

it('keeps the token under the caller\'s key until 30 seconds before it expires', function () {
    Http::fake(['*/protocol/openid-connect/token' => Http::sequence()
        ->push(['access_token' => 'first', 'expires_in' => 300])
        ->push(['access_token' => 'second', 'expires_in' => 300])]);

    expect(clientCredentials()->get())->toBe('first')
        ->and(Cache::get('pos:cdp-token'))->toBe('first');

    $this->travel(269)->seconds();
    expect(clientCredentials()->get())->toBe('first');

    $this->travel(2)->seconds();
    expect(clientCredentials()->get())->toBe('second');
    Http::assertSentCount(2);
});

it('asks again once forgotten', function () {
    Http::fake(['*/protocol/openid-connect/token' => Http::sequence()
        ->push(['access_token' => 'revoked', 'expires_in' => 300])
        ->push(['access_token' => 'new', 'expires_in' => 300])]);

    clientCredentials()->get();
    clientCredentials()->forget();

    expect(clientCredentials()->get())->toBe('new');
});

it('gives up when Keycloak is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    clientCredentials()->get();
})->throws(TokenUnavailable::class, 'Keycloak is unreachable: Connection refused');

it('gives up when Keycloak refuses the client, and caches nothing', function () {
    Http::fake(['*/protocol/openid-connect/token' => Http::response(['error' => 'unauthorized_client'], 401)]);

    try {
        clientCredentials()->get();
    } finally {
        expect(Cache::has('pos:cdp-token'))->toBeFalse();
    }
})->throws(TokenUnavailable::class, 'Keycloak refused the service account genie-pos (401).');

it('gives up when the answer has no token', function () {
    Http::fake(['*/protocol/openid-connect/token' => Http::response(['token_type' => 'Bearer'])]);

    clientCredentials()->get();
})->throws(TokenUnavailable::class, 'Keycloak refused the service account genie-pos (200).');

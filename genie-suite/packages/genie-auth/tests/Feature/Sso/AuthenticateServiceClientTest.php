<?php

use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Http\AuthenticateServiceClient;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Tests\TestCase;
use Genie\Auth\Tokens\ServiceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->keycloak = FakeKeycloak::install($this->app, TestCase::ISSUER);
    config(['genie-auth.service_tokens' => ['audience' => 'cdp-api', 'clients' => ['genie-pos']]]);
    Route::get('/api/ping', fn (Request $request) => ['client' => ServiceToken::current($request)?->clientId])
        ->middleware(AuthenticateServiceClient::class);
    $this->withoutExceptionHandling();
});

it('lets a request through with an allowed client\'s token, and puts the token on the request', function () {
    $this->keycloak->discovery()->jwks();

    $this->withToken(FakeKeycloak::serviceToken())->getJson('/api/ping')->assertOk()->assertExactJson(['client' => 'genie-pos']);
});

it('refuses a request without a token', function () {
    $this->keycloak->discovery()->jwks();

    expect(fn () => $this->getJson('/api/ping'))->toThrow(InvalidServiceToken::class);
});

it('refuses a token from a client the app does not allow', function () {
    $this->keycloak->discovery()->jwks();

    expect(fn () => $this->withToken(FakeKeycloak::serviceToken(client: 'dashboard'))->getJson('/api/ping'))
        ->toThrow(InvalidServiceToken::class);
});

it('takes only the clients the route names, when it names any', function () {
    $this->keycloak->discovery()->jwks();
    Route::get('/api/orders', fn (Request $request) => ['client' => ServiceToken::current($request)?->clientId])
        ->middleware(AuthenticateServiceClient::class.':genie-mini-program,genie-app');

    $this->withToken(FakeKeycloak::serviceToken(client: 'genie-app'))->getJson('/api/orders')->assertOk()->assertExactJson(['client' => 'genie-app']);
    expect(fn () => $this->withToken(FakeKeycloak::serviceToken())->getJson('/api/orders'))
        ->toThrow(InvalidServiceToken::class);
});

it('refuses every token when the app names no audience', function () {
    config(['genie-auth.service_tokens.audience' => null]);

    expect(fn () => $this->withToken(FakeKeycloak::serviceToken())->getJson('/api/ping'))
        ->toThrow(InvalidServiceToken::class, 'no service tokens');
});

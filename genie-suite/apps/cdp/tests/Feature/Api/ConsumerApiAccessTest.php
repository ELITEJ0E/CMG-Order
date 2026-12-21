<?php

use Genie\Auth\Testing\FakeKeycloak;

beforeEach(fn () => fakeGeniePos());

test('each API takes only its own client\'s token', function (string $method, string $uri, string $client) {
    $this->json($method, $uri, [], ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(client: $client), 'Genie-Tenant-Id' => '3', 'Idempotency-Key' => 'key-1'])
        ->assertUnauthorized()
        ->assertJson(['code' => 'unauthenticated']);
})->with([
    'Genie POS on the consumer API' => ['POST', '/api/v1/consumer/members/otp', 'genie-pos'],
    'the mini program on the POS API' => ['GET', '/api/v1/members/lookup?phone=0123456789&outlet_id=OUT-12', 'genie-mini-program'],
    'the mobile app on the POS API' => ['GET', '/api/v1/members/lookup?phone=0123456789&outlet_id=OUT-12', 'genie-mobile-app'],
]);

test('the consumer API needs a Tenant with the CDP', function () {
    signInCode('0123456789', tenantId: 1000)
        ->assertForbidden()
        ->assertJson(['code' => 'cdp_not_entitled']);
});

test('every POST takes an Idempotency-Key, and a retry replays', function () {
    $otp = fakeOtpSender();

    $this->postJson('/api/v1/consumer/members/otp', ['phone' => '0123456789'], miniProgramHeaders(headers: ['Genie-Device-Id' => 'device-1']))
        ->assertStatus(400)
        ->assertJson(['code' => 'invalid_request']);

    $sent = signInCode('0123456789', idempotencyKey: 'sign-in-1')->assertCreated();
    signInCode('0123456789', idempotencyKey: 'sign-in-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('challenge_id', $sent->json('challenge_id'));
    expect($otp->sent)->toHaveCount(1);
});

test('the consumer API\'s rate limit counts per Tenant, apart from the POS API\'s', function () {
    config(['cdp.consumer_api.requests_per_minute' => 1]);
    fakeOtpSender();

    signInCode('0123456789')->assertCreated();
    signInCode('0123456789')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJson(['code' => 'rate_limited']);

    posGet('loyalty/programme')->assertOk();
});

<?php

use Tests\Support\ConsumerContract;

/*
| The loyalty programme in the consumer API (v0.23): POS's read, plus the points-to-cash terms on the calling backend's
| orders, so a backend can offer the Member the most points an order takes before it holds any.
*/

beforeEach(function () {
    fakeGeniePos();
});

test('the mini program reads the points-to-cash terms, with an ETag it can send back for a 304', function () {
    enableLoyalty(['points_to_cash' => true]);

    // Hungry House: 100 points take RM1.00 off, at least 1 unit, up to the whole amount due.
    $response = consumerGet('loyalty/programme')->assertOk()
        ->assertHeader('Cache-Control', 'private')
        ->assertJsonPath('points_to_cash', ['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100]);
    // Strictly: a backend refuses terms that are not whole numbers.
    expect(ConsumerContract::errors('GET', '/loyalty/programme', $response))->toBe([])
        ->and($response->json('points_to_cash'))->each->toBeInt();

    $this->getJson('/api/v1/consumer/loyalty/programme', miniProgramHeaders(headers: ['If-None-Match' => $response->headers->get('ETag')]))->assertStatus(304);

    enableLoyalty(['points_to_cash' => true, 'redemption_points' => 50, 'redemption_unit' => 25, 'minimum_units' => 4, 'spend_max_share' => 50]);

    $this->getJson('/api/v1/consumer/loyalty/programme', miniProgramHeaders(headers: ['If-None-Match' => $response->headers->get('ETag')]))->assertOk()
        ->assertJsonPath('version', 2)
        ->assertJsonPath('points_to_cash', ['points_per_unit' => 50, 'unit_value' => 25, 'min_units' => 4, 'max_share' => 50]);
});

test('the mobile app reads the terms on its own orders', function () {
    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['app']]);

    appGet('loyalty/programme')->assertOk()
        ->assertJsonPath('points_to_cash', ['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100]);
});

test('there are no terms when a hold would be refused', function (array $settings, string $client) {
    enableLoyalty(['points_to_cash' => true, ...$settings]);

    $response = $client === 'mini program' ? consumerGet('loyalty/programme') : appGet('loyalty/programme');

    $response->assertOk()->assertJsonPath('points_to_cash', null);
})->with([
    'points-to-cash off' => [['points_to_cash' => false], 'mini program'],
    'loyalty off' => [['enabled' => false], 'mini program'],
    'spent in the app only' => [['spend_channels' => ['app']], 'mini program'],
    'spent in the mini program only' => [['spend_channels' => ['mini_program']], 'the app'],
]);

test('a Tenant that never set up its programme has no terms', function () {
    $response = consumerGet('loyalty/programme')->assertOk()->assertJsonPath('status', 'inactive')->assertJsonPath('points_to_cash', null);

    expect(ConsumerContract::errors('GET', '/loyalty/programme', $response))->toBe([]);
});

test('the rest of the answer is POS\'s', function () {
    enableLoyalty(['points_to_cash' => true, 'expiry_months' => null, 'points_name_one' => 'Bee', 'points_name_many' => 'Bees', 'earn_channels' => ['pos', 'mini_program']]);

    $consumer = consumerGet('loyalty/programme')->assertOk()->json();

    expect(array_keys($consumer))->toBe(['status', 'version', 'earn', 'tiers', 'tier_counting', 'points_name', 'expiry', 'points_to_cash'])
        ->and(array_diff_key($consumer, ['points_to_cash' => null]))->toBe(posGet('loyalty/programme')->assertOk()->json());
});

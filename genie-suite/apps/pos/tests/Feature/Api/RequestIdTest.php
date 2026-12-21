<?php

use Illuminate\Support\Str;

test('a UUID the caller sends is echoed, lower case', function () {
    $id = '0193A5B2-7C4D-7E8F-9A0B-1C2D3E4F5A6B';

    $this->getJson('/api/terminal/v1/time', ['Genie-Request-Id' => $id])
        ->assertOk()
        ->assertHeader('Genie-Request-Id', strtolower($id));
});

test('without a UUID from the caller, the response gets a new UUIDv7', function (?string $given) {
    $headers = $given === null ? [] : ['Genie-Request-Id' => $given];

    $id = $this->getJson('/api/terminal/v1/time', $headers)->assertOk()->headers->get('Genie-Request-Id');

    expect(Str::isUuid($id, 7))->toBeTrue()
        ->and($id)->not->toBe($given);
})->with([
    'none' => null,
    'not a UUID' => 'till-3-retry-1',
]);

test('every response carries one, an error\'s and the health check\'s included', function (string $uri) {
    $response = $this->get($uri);

    expect(Str::isUuid($response->headers->get('Genie-Request-Id')))->toBeTrue();
})->with([
    'an unknown endpoint' => '/api/terminal/v1/nowhere',
    'the health check' => '/up',
]);

test('the health check answers', function () {
    $this->get('/up')->assertOk();
});

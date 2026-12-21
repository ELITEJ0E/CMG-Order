<?php

use App\Http\Api\ApiProblem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Routes that exist only for these tests, in the terminal API's group, so each problem is the one a real endpoint gives.
 */
beforeEach(function () {
    Route::middleware('terminal')->prefix('api/terminal/v1/test')->group(function (): void {
        Route::post('validated', fn (Request $request) => $request->validate(['quantity' => ['required', 'integer', 'min:1']]));
        Route::get('refused', fn () => throw new ApiProblem(409, 'order_closed', 'The order is closed.', ['order_id' => 'o-1']));
        Route::get('broken', fn () => throw new RuntimeException('The till drawer table is missing.'));
    });
});

test('an unknown endpoint is not_found', function (string $uri) {
    assertProblem($this->getJson($uri), 404, 'not_found')
        ->assertJsonPath('title', 'Not Found');
})->with([
    '/api/terminal/v1/nowhere',
    '/api/admin/v1/nowhere',
    '/api/v2/time',
]);

test('a method the endpoint does not take is method_not_allowed, with Allow', function () {
    assertProblem($this->postJson('/api/terminal/v1/time'), 405, 'method_not_allowed')
        ->assertHeader('Allow', 'GET, HEAD');
});

test('a body that fails validation is validation_failed, with errors by field', function () {
    assertProblem($this->postJson('/api/terminal/v1/test/validated', ['quantity' => 0]), 422, 'validation_failed')
        ->assertJsonPath('errors.quantity', ['The quantity field must be at least 1.']);
});

test('a thrown ApiProblem keeps its status, code and extensions', function () {
    assertProblem($this->getJson('/api/terminal/v1/test/refused'), 409, 'order_closed')
        ->assertJsonPath('detail', 'The order is closed.')
        ->assertJsonPath('order_id', 'o-1');
});

test('too many requests is too_many_requests, with Retry-After', function () {
    config(['pos.terminal_api.requests_per_minute' => 1]);

    $this->getJson('/api/terminal/v1/time')->assertOk();

    assertProblem($this->getJson('/api/terminal/v1/time'), 429, 'too_many_requests')
        ->assertHeader('Retry-After');
});

test('an unexpected error is server_error, and says nothing of its cause outside debug', function () {
    config(['app.debug' => false]);

    assertProblem($this->getJson('/api/terminal/v1/test/broken'), 500, 'server_error')
        ->assertJsonPath('detail', 'Something went wrong in the POS.');
});

test('in debug, an unexpected error\'s detail is its message', function () {
    config(['app.debug' => true]);

    assertProblem($this->getJson('/api/terminal/v1/test/broken'), 500, 'server_error')
        ->assertJsonPath('detail', 'The till drawer table is missing.');
});

test('an error outside /api is not a problem document', function () {
    $response = $this->getJson('/nowhere')->assertNotFound();

    expect($response->headers->get('Content-Type'))->not->toContain('problem+json');
});

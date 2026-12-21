<?php

test('the Dashboard has no default API, so it shows no empty /docs/api page (ADR-026, ADR-024)', function () {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get('/docs/api')->assertNotFound();
    $this->get('/docs/api.json')->assertNotFound();
});

test('the AI data API\'s docs page is Scalar, pinned and set up like every Laravel API\'s (ADR-042, ADR-026)', function () {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get('/docs/api/ai')
        ->assertOk()
        ->assertSee('Genie AI data API', false)
        ->assertSee('https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0', false)
        ->assertSee('Scalar.createApiReference', false)
        ->assertSee('"telemetry":false', false)
        ->assertSee('"agent":{"disabled":true}', false)
        ->assertDontSee('proxy.scalar.com', false);

    $this->get('/docs/api/ai.json')
        ->assertOk()
        ->assertJsonPath('info.title', 'Genie AI data API')
        ->assertJsonPath('paths./cards/batch.post.operationId', 'cards_batch');
});

test('on staging anyone may read the AI data API\'s docs page and document, for the AI Engine team; production keeps them closed', function () {
    $this->app->detectEnvironment(fn () => 'staging');

    $this->get('/docs/api/ai')->assertOk()->assertSee('Genie AI data API', false);
    $this->get('/docs/api/ai.json')->assertOk()->assertJsonPath('info.title', 'Genie AI data API');

    $this->app->detectEnvironment(fn () => 'production');

    $this->get('/docs/api/ai')->assertForbidden();
    $this->get('/docs/api/ai.json')->assertForbidden();
});

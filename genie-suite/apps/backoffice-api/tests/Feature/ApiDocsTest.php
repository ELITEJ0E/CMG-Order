<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The API docs (Scramble): always open with APP_ENV=local, elsewhere only when
 * API_DOCS_PUBLIC is on (staging), so production keeps them closed by default.
 *
 * One docs request per test: within one app instance, Scramble's page leaves
 * analysis state behind that drops inferred query parameters from a later spec.
 * Real requests each boot their own app.
 */
class ApiDocsTest extends TestCase
{
    public function test_the_docs_are_open_locally(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config(['scramble.public' => false]);

        $this->get('/docs/api')->assertOk();
    }

    /** Pinned and set up as genie-suite's Laravel APIs are (its ADR-026): no proxy, telemetry or agent. */
    public function test_the_docs_page_shows_the_spec_in_scalar_pinned_and_without_its_proxy(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/docs/api')
            ->assertOk()
            ->assertSee('https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0', false)
            ->assertSee('Scalar.createApiReference', false)
            ->assertSee('"theme":"default"', false)
            ->assertSee('"showDeveloperTools":"never"', false)
            ->assertSee('"telemetry":false', false)
            ->assertSee('"agent":{"disabled":true}', false)
            ->assertSee('"proxyUrl":null', false)
            ->assertDontSee('proxy.scalar.com', false);
    }

    public function test_the_docs_page_is_closed_elsewhere_by_default(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['scramble.public' => false]);

        $this->get('/docs/api')->assertForbidden();
    }

    public function test_the_spec_is_closed_elsewhere_by_default(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['scramble.public' => false]);

        $this->get('/docs/api.json')->assertForbidden();
    }

    public function test_the_docs_page_is_open_to_guests_when_made_public(): void
    {
        $this->app->detectEnvironment(fn () => 'staging');
        config(['scramble.public' => true]);

        $this->get('/docs/api')->assertOk();
    }

    public function test_the_spec_documents_the_menu_by_outlet_when_made_public(): void
    {
        $this->app->detectEnvironment(fn () => 'staging');
        config(['scramble.public' => true]);

        $spec = $this->get('/docs/api.json')->assertOk()->json();

        $this->assertSame('Genie API', $spec['info']['title']);
        $menu = $spec['paths']['/v1/businesses/{business}/menu']['get'];
        $this->assertContains('store', array_column($menu['parameters'], 'name'));

        // The example request: GET /v1/businesses/hungry-house/menu?store=HH-KD.
        $examples = array_column($menu['parameters'], 'example', 'name');
        $this->assertSame('hungry-house', $examples['business'] ?? null);
        $this->assertSame('HH-KD', $examples['store'] ?? null);
    }
}

<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AiDataGrant;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    // Outside `testing` the CSRF check runs: send the token the page's session holds, as the button does.
    $this->withSession(['_token' => 'docs-page'])->withHeader('X-CSRF-TOKEN', 'docs-page');
});

/*
 * The AI data API's docs page has a button that does what `ai:grant <tenant> --minutes=1440` does (ADR-042), so the
 * AI Engine team can try the cards in Scalar without a shell on the host. Anyone may read the docs on staging, so the
 * button issues only to a signed-in Dashboard user, for their own Tenant and plan, and never in production.
 */

test('a signed-in user gets a day-long grant for their own Tenant, which reads its cards', function () {
    $this->freezeSecond();
    $this->app->detectEnvironment(fn () => 'staging');
    $tenant = Tenant::factory()->create(['tenant_name' => 'Hungry House']);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->postJson('/docs/api/ai/grant')
        ->assertCreated()
        ->assertJsonPath('tenant.id', $tenant->id)
        ->assertJsonPath('tenant.name', 'Hungry House');

    $token = $response->json('token');
    expect($token)->toMatch('/^[0-9a-f]{64}$/');

    $grant = AiDataGrant::query()->sole();
    expect($grant->user_id)->toBe($user->id)
        ->and($grant->tenant_id)->toBe($tenant->id)
        ->and($grant->expires_at->equalTo(now()->addDay()))->toBeTrue()
        ->and($response->json('expires_at'))->toBe($grant->expires_at->toIso8601String());

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/ai/v1/masking/map')->assertOk()->assertJsonPath('tenant_id', $tenant->id);

    $this->travel(1)->days();
    $this->travel(1)->minutes();
    $this->withToken($token)->getJson('/api/ai/v1/masking/map')->assertUnauthorized();
});

test('the grant carries the signed-in Tenant\'s plan, as a Question\'s does', function () {
    $this->app->detectEnvironment(fn () => 'local');
    config(['dashboard.local_cdp' => false]);
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($user)->postJson('/docs/api/ai/grant')
        ->assertCreated()
        ->assertJsonPath('entitlements', ['dashboard']);

    expect(AiDataGrant::query()->sole()->entitlements)->toBe(['dashboard']);
});

test('no one signed in gets no grant', function () {
    $this->app->detectEnvironment(fn () => 'staging');

    $this->postJson('/docs/api/ai/grant')->assertUnauthorized();

    expect(AiDataGrant::query()->count())->toBe(0);
});

test('production issues no grant from the docs, where the docs are closed too', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($user)->postJson('/docs/api/ai/grant')->assertNotFound();

    expect(AiDataGrant::query()->count())->toBe(0);
});

test('the docs page offers the button to a signed-in user, and a way to sign in to anyone else', function () {
    $this->app->detectEnvironment(fn () => 'staging');
    $tenant = Tenant::factory()->create(['tenant_name' => 'Hungry House']);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->get('/docs/api/ai')
        ->assertOk()
        ->assertSee('/docs/api/ai/sign-in', false)
        ->assertDontSee('data-grant-button', false);

    $this->get('/docs/api/ai/sign-in')->assertRedirect(route('login'));

    $this->actingAs($user)->get('/docs/api/ai/sign-in')->assertRedirect('/docs/api/ai');
    // The sign-in form is an Inertia page: its visit lands here, and the docs page loads whole.
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    $this->actingAs($user)->get('/docs/api/ai/sign-in', $inertia)
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', url('/docs/api/ai'));

    $this->actingAs($user)->get('/docs/api/ai')
        ->assertOk()
        ->assertSee('data-grant-button', false)
        ->assertSee('Hungry House', false);
});

<?php

use App\Models\AiDataGrant;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Prompts\Prompt;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
});

/*
 * `ai:grant` issues a data grant by hand (ADR-042), so the AI Engine can test
 * its card client against /api/ai/v1 without Laravel calling it. The token is
 * printed once, on its own last line.
 */

/** Runs ai:grant and returns its token: the last line it printed. */
function grantByHand(array $arguments): string
{
    expect(Artisan::call('ai:grant', $arguments))->toBe(0);
    $lines = array_values(array_filter(explode("\n", trim(Artisan::output()))));

    return trim(end($lines));
}

test('a grant issued by hand reads the Tenant\'s cards, Members and Rewards included, until it expires', function () {
    $tenant = Tenant::factory()->create();

    $token = grantByHand(['tenant' => $tenant->id, '--minutes' => 30]);

    expect($token)->toMatch('/^[0-9a-f]{64}$/');
    $this->withToken($token)->getJson('/api/ai/v1/openapi.json')->assertOk();
    $this->withToken($token)->getJson('/api/ai/v1/masking/map')->assertOk()->assertJsonPath('tenant_id', $tenant->id);
    $this->withToken($token)->getJson('/api/ai/v1/cards/rewards.member-sales-share?start_date=2026-05-01&end_date=2026-05-31')->assertOk();

    $grant = AiDataGrant::query()->sole();
    expect($grant->user_id)->toBeNull()
        ->and($grant->chatbot_api_call_id)->toBeNull()
        ->and($grant->daily_brief_api_call_id)->toBeNull();

    $this->travel(31)->minutes();
    $this->withToken($token)->getJson('/api/ai/v1/openapi.json')->assertUnauthorized();
});

test('a grant issued by hand without the CDP reads no Members or Rewards card', function () {
    $tenant = Tenant::factory()->create();

    $token = grantByHand(['tenant' => $tenant->id, '--without-cdp' => true]);

    $this->withToken($token)->getJson('/api/ai/v1/cards/rewards.member-sales-share?start_date=2026-05-01&end_date=2026-05-31')->assertForbidden();
    $this->withToken($token)->getJson('/api/ai/v1/cards/sales.net-sales?start_date=2026-05-01&end_date=2026-05-31')->assertOk();
});

test('a grant issued by hand lasts an hour by default', function () {
    $tenant = Tenant::factory()->create();

    grantByHand(['tenant' => $tenant->id]);

    expect(AiDataGrant::query()->sole()->expires_at->timestamp)->toBe(now()->addHour()->timestamp);
});

test('no grant is issued for an unknown Tenant, or for longer than a day', function (array $arguments) {
    $tenant = Tenant::factory()->create();

    $this->artisan('ai:grant', ['tenant' => $tenant->id, ...$arguments])->assertFailed();

    expect(AiDataGrant::query()->count())->toBe(0);
})->with([
    'unknown Tenant' => [['tenant' => 999_999]],
    'over a day' => [['--minutes' => 1441]],
    'no time' => [['--minutes' => 0]],
]);

test('in production it asks before issuing a grant', function () {
    $tenant = Tenant::factory()->create();
    app()->detectEnvironment(fn () => 'production');
    // Out of `testing`, Laravel no longer turns on the prompt fallback that expectsConfirmation() answers.
    Prompt::fallbackWhen(true);

    $this->artisan('ai:grant', ['tenant' => $tenant->id])
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->assertFailed();

    expect(AiDataGrant::query()->count())->toBe(0);
});

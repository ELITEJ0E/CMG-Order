<?php

use App\Jobs\SendChatMessage;
use App\Jobs\WriteDailyBrief;
use App\Models\AiDataGrant;
use App\Models\ChatbotApiCall;
use App\Models\DailyBriefApiCall;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiData\AiDataGrants;
use App\Services\AiEngine\ChatSession;
use App\Services\AiEngine\DailyBriefs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as EngineRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
 * ADR-042 stage 6: every call to the AI Engine carries a data grant for the
 * Tenant it is about, once the AI Engine accepts the field
 * (ai_engine.data_api.send_grant). The grant copies the asker's plan, reads
 * only while the call runs, and is never stored but as its hash.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-16 09:00:00', 'Asia/Kuala_Lumpur'));

    $this->tenant = Tenant::factory()->create();
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.chat.path' => '/ask',
        'ai_engine.chat.timeout' => 30,
        'ai_engine.daily_brief.path' => '/business-brief/generate',
        'ai_engine.daily_brief.timeout' => 60,
        'ai_engine.daily_brief.demo' => true,
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.data_api.send_grant' => true,
        'dashboard.local_cdp' => true,
    ]);

    $this->actingAs($this->user);
});

/**
 * Fakes the AI Engine: each request it gets is kept with the grant it carried
 * as Laravel's data API saw it then (null when unknown, expired or revoked).
 *
 * @param  array<string, mixed>  $reply
 * @return ArrayObject<int, array{body: array<string, mixed>, grant: AiDataGrant|null}>
 */
function fakeEngineSeeingGrants(array $reply, int $status = 200): ArrayObject
{
    $seen = new ArrayObject;

    Http::fake(function (EngineRequest $request) use ($seen, $reply, $status) {
        $token = $request->data()['data_grant'] ?? null;
        $seen[] = [
            'body' => $request->data(),
            'grant' => is_string($token) ? app(AiDataGrants::class)->find($token) : null,
        ];

        return Http::response($reply, $status);
    });

    return $seen;
}

function askAndRun(string $question): void
{
    Queue::fake([SendChatMessage::class]);

    test()->postJson(route('ask.store'), ['message' => $question])->assertOk();

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });
}

function generateAndRun(): void
{
    Queue::fake([WriteDailyBrief::class]);

    test()->post(route('daily-brief.store'), ['closing_date' => '2026-10-22'])->assertRedirect();

    Queue::assertPushed(WriteDailyBrief::class, function (WriteDailyBrief $job) {
        $job->handle(app(DailyBriefs::class));

        return true;
    });
}

test('a Question sends a grant that reads the asker\'s Tenant while it is answered, and is revoked after', function () {
    $seen = fakeEngineSeeingGrants(['status' => 'answer', 'text' => 'Sales are up.']);

    askAndRun('How are sales?');

    $token = $seen[0]['body']['data_grant'];
    $grant = $seen[0]['grant'];

    expect($grant)->not->toBeNull()
        ->and($grant->tenant_id)->toBe($this->tenant->id)
        ->and($grant->user_id)->toBe($this->user->id)
        ->and($grant->chatbot_api_call_id)->toBe(ChatbotApiCall::query()->sole()->id)
        ->and($grant->entitlements)->toBe(['dashboard', 'cdp'])
        // It outlives the call's own timeout, and no more than a minute past it.
        ->and($grant->expires_at->timestamp)->toBe(now()->addSeconds(30 + 60)->timestamp);

    $this->withToken($token)->getJson('/api/ai/v1/openapi.json')->assertUnauthorized();
});

test('the grant is never kept with the call\'s record', function () {
    $seen = fakeEngineSeeingGrants(['status' => 'answer', 'text' => 'Sales are up.']);

    askAndRun('How are sales?');

    $call = ChatbotApiCall::query()->sole();

    expect($seen[0]['body'])->toHaveKey('data_grant')
        ->and($call->request_payload)->not->toHaveKey('data_grant')
        ->and(json_encode($call->getAttributes()))->not->toContain($seen[0]['body']['data_grant']);
});

test('a grant copies the asker\'s plan: without the CDP it reads no Members or Rewards card', function () {
    config(['dashboard.local_cdp' => false]);
    $seen = fakeEngineSeeingGrants(['status' => 'answer', 'text' => 'Sales are up.']);

    askAndRun('How are members doing?');

    expect($seen[0]['grant']->entitlements)->toBe(['dashboard'])
        ->and($seen[0]['grant']->hasCdp())->toBeFalse();
});

test('a Question the AI Engine fails still has its grant revoked', function () {
    $seen = fakeEngineSeeingGrants(['status' => 'error', 'message' => 'Model unavailable.'], 500);

    askAndRun('How are sales?');

    expect($seen[0]['grant'])->not->toBeNull();

    $this->withToken($seen[0]['body']['data_grant'])->getJson('/api/ai/v1/openapi.json')->assertUnauthorized();
});

test('a Daily Brief from Generate sends a grant with no operator, copying their plan, revoked once it is written', function () {
    $seen = fakeEngineSeeingGrants(['headline' => 'Sales eased.', 'items' => []]);

    generateAndRun();

    $grant = $seen[0]['grant'];

    expect($seen[0]['body']['closing_date'])->toBe('2026-10-22')
        ->and($grant)->not->toBeNull()
        ->and($grant->tenant_id)->toBe($this->tenant->id)
        ->and($grant->user_id)->toBeNull()
        ->and($grant->daily_brief_api_call_id)->toBe(DailyBriefApiCall::query()->sole()->id)
        ->and($grant->entitlements)->toBe(['dashboard', 'cdp'])
        ->and($grant->expires_at->timestamp)->toBe(now()->addSeconds(60 + 60)->timestamp)
        ->and(DailyBriefApiCall::query()->sole()->request_payload)->toBe(['closing_date' => '2026-10-22']);

    $this->withToken($seen[0]['body']['data_grant'])->getJson('/api/ai/v1/openapi.json')->assertUnauthorized();
});

test('a Daily Brief the AI Engine fails still has its grant revoked', function () {
    $seen = fakeEngineSeeingGrants(['detail' => 'Model unavailable.'], 503);

    generateAndRun();

    expect($seen[0]['grant'])->not->toBeNull();

    $this->withToken($seen[0]['body']['data_grant'])->getJson('/api/ai/v1/openapi.json')->assertUnauthorized();
});

test('switched off, Questions and Daily Briefs are sent as today, with no grant issued', function () {
    config(['ai_engine.data_api.send_grant' => false]);
    $seen = fakeEngineSeeingGrants(['status' => 'answer', 'text' => 'Sales are up.']);

    askAndRun('How are sales?');
    generateAndRun();

    expect($seen[0]['body'])->not->toHaveKey('data_grant')
        ->and($seen[1]['body'])->toBe(['closing_date' => '2026-10-22'])
        ->and(AiDataGrant::query()->count())->toBe(0);
});

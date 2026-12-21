<?php

use App\Jobs\SendChatMessage;
use App\Models\ChatbotApiCall;
use App\Models\ChatbotChat;
use App\Models\ChatbotMessage;
use App\Models\DailyBrief;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiEngine\ChatSession;
use App\Services\AiEngine\DailyBriefRecorder;
use App\Services\Dashboard\DashboardFilters;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.chat.path' => '/ask',
        'ai_engine.chat.timeout' => 30,
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.tenant_bearer.ttl_seconds' => 300,
    ]);

    $this->actingAs($user);
});

function fakeAgentReply(string $content = 'Hello world'): void
{
    Http::fake([
        'https://ai-engine.test/*' => Http::response([
            'status' => 'answer',
            'text' => $content,
        ], 200),
    ]);
}

/**
 * Posts a chat message, then runs its queued SendChatMessage job inline — there is no real
 * queue worker in tests, so this simulates what the worker would do, synchronously.
 */
function askAndRunJob(string $message, array $extra = []): TestResponse
{
    Queue::fake([SendChatMessage::class]);

    $response = test()->postJson(route('ask.store'), array_merge(['message' => $message], $extra));

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });

    return $response;
}

/**
 * Posts a retry, then runs its queued SendChatMessage job inline, same as askAndRunJob().
 */
function retryAndRunJob(): TestResponse
{
    Queue::fake([SendChatMessage::class]);

    $response = test()->postJson(route('ask.retry'));

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });

    return $response;
}

test('opening the panel creates the active chat and returns the conversation', function () {
    $this->getJson(route('ask.chat'))
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('chat', fn (AssertableJson $chat) => $chat
                ->where('status', 'active')
                ->where('isAwaitingReply', false)
                ->where('startedAt', null)
                ->has('id'))
            ->where('messages', [])
            ->has('suggestions', 3)
            ->where('startersDemo', null));

    expect(ChatbotChat::query()->count())->toBe(1)
        ->and(ChatbotChat::query()->first()->status)->toBe(ChatbotChat::STATUS_ACTIVE);
});

test('the old ask page address opens the dashboard with the same filters', function () {
    $filters = new DashboardFilters(
        outlets: ['outlet-1'],
        period: 'monthly',
        startDate: '2026-07-01',
        endDate: '2026-07-31',
    );

    $this->get($filters->appendTo(route('ask.show')))
        ->assertRedirect($filters->appendTo(route('home')));
});

test('ask prompt reads the filters from the short-form query', function () {
    fakeAgentReply('July was strong.');

    $this->getJson(route('ask.chat'));

    Queue::fake([SendChatMessage::class]);

    $this->postJson('/ask?period=2026-07&compare=year&outlets=outlet-1', ['message' => 'How was July?'])
        ->assertOk();

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });

    Http::assertSent(function ($request) {
        $filters = $request->data()['filters'] ?? null;

        return $filters['period'] === ['start' => '2026-07-01', 'end' => '2026-07-31']
            && $filters['compare_period'] === ['start' => '2025-07-01', 'end' => '2025-07-31']
            && $filters['outlets'] === ['outlet-1'];
    });
});

test('ask prompt enqueues a pending reply without calling the agent', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?'])
        ->assertOk();

    expect(ChatbotMessage::query()->count())->toBe(2);

    $userMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_USER)->first();
    $pendingMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($userMessage->status)->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->and($pendingMessage->status)->toBe(ChatbotMessage::STATUS_PENDING)
        ->and($pendingMessage->content)->toBe('');

    Queue::assertPushed(
        SendChatMessage::class,
        fn (SendChatMessage $job) => $job->messageId === $pendingMessage->id,
    );

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('chat.status', 'active')
        ->assertJsonPath('chat.isAwaitingReply', true)
        ->assertJsonCount(2, 'messages')
        ->assertJsonPath('messages.0.role', 'user')
        ->assertJsonPath('messages.1.role', 'bot')
        ->assertJsonPath('messages.1.status', 'pending')
        ->assertJsonPath('messages.1.content', '');
});

test('ask prompt does not persist a second message while a reply is already pending', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'First question']);
    $this->postJson(route('ask.store'), ['message' => 'Second question'])
        ->assertOk();

    expect(ChatbotMessage::query()->count())->toBe(2);
    Queue::assertPushedTimes(SendChatMessage::class, 1);
});

test('ask prompt persists user and assistant messages via agent drain', function () {
    // The default period is the last 28 days to today: pin today to 12 August.
    $this->travelTo(Carbon::parse('2026-08-12 12:00:00', 'Asia/Kuala_Lumpur'));

    fakeAgentReply('Sales are up 12%.');

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')
        ->assertOk();

    $chat = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->latest('id')->first();

    expect($chat)->not->toBeNull()
        ->and(ChatbotMessage::query()->count())->toBe(2)
        ->and($chat->messages()->orderBy('id')->pluck('content')->all())
        ->toBe(['How are sales trending?', 'Sales are up 12%.'])
        ->and(ChatbotApiCall::query()->count())->toBe(1);

    $apiCall = ChatbotApiCall::query()->first();

    expect($apiCall->success)->toBeTrue()
        ->and($apiCall->status_code)->toBe(200)
        ->and($apiCall->response_payload['text'])->toBe('Sales are up 12%.')
        ->and($apiCall->request_payload)->toBe([
            'question' => 'How are sales trending?',
            'filters' => [
                'period' => ['start' => '2026-07-16', 'end' => '2026-08-12'],
                'default_categories' => [],
                'compare_period' => ['start' => '2026-06-18', 'end' => '2026-07-15'],
            ],
        ])
        ->and($apiCall->bearer_token)->not->toBeNull();

    [, $jwtPayload] = explode('.', (string) $apiCall->bearer_token);
    $claims = json_decode(base64_decode(strtr($jwtPayload, '-_', '+/')), true);

    expect($claims['tenant_id'])->toBe($chat->tenant_id)
        ->and($claims['user_id'])->toBe(auth()->id())
        ->and($claims['sub'])->toBe(auth()->id())
        ->and(json_decode($apiCall->response_body, true))->toBe([
            'status' => 'answer',
            'text' => 'Sales are up 12%.',
        ]);

    $this->getJson(route('ask.chat'))
        ->assertJsonCount(2, 'messages')
        ->assertJsonPath('messages.0.role', 'user')
        ->assertJsonPath('messages.0.content', 'How are sales trending?')
        ->assertJsonPath('messages.1.role', 'bot')
        ->assertJsonPath('messages.1.content', 'Sales are up 12%.');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://ai-engine.test/ask'
            && $request->data() === [
                'question' => 'How are sales trending?',
                'filters' => [
                    'period' => ['start' => '2026-07-16', 'end' => '2026-08-12'],
                    'default_categories' => [],
                    'compare_period' => ['start' => '2026-06-18', 'end' => '2026-07-15'],
                ],
            ];
    });
});

test('ask prompt stores conversation_token and sends it from the second prompt onwards', function () {
    Http::fake([
        'https://ai-engine.test/*' => Http::sequence()
            ->push(['status' => 'answer', 'text' => 'Sales are up 12%.', 'conversation_id' => 'conv-abc'])
            ->push(['status' => 'answer', 'text' => 'Bangsar is up too.']),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')->assertOk();

    $chat = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->latest('id')->first();

    expect($chat->conversation_token)->toBe('conv-abc');

    askAndRunJob('And Bangsar?')->assertOk();

    Http::assertSent(function ($request) {
        return ($request->data()['conversation_id'] ?? null) === 'conv-abc';
    });

    Http::assertSentCount(2);
});

test('ask prompt forwards outlets and period sent by the client', function () {
    fakeAgentReply('Sales are up 12%.');

    $this->getJson(route('ask.chat'));

    askAndRunJob('How is Bangsar doing?', [
        'outlets' => ['outlet-1'],
        'channels' => ['grabfood'],
        'orderTypes' => ['all-order-types'],
        'period' => 'monthly',
        'startDate' => '2026-06-01',
        'endDate' => '2026-06-30',
        'compareStartDate' => '2026-05-01',
        'compareEndDate' => '2026-05-31',
    ])->assertOk();

    Http::assertSent(function ($request) {
        $filters = $request->data()['filters'] ?? null;

        return $filters['period'] === ['start' => '2026-06-01', 'end' => '2026-06-30']
            && $filters['compare_period'] === ['start' => '2026-05-01', 'end' => '2026-05-31']
            && $filters['outlets'] === ['outlet-1']
            && $filters['channels'] === ['grabfood'];
    });
});

/**
 * The panel posts to `/ask` with the page's own short-form filter query (`href('/ask')` in
 * AskBeelyPanel), so the same query string drives both what the page shows and what the
 * AI Engine is asked about. The AI Engine is stubbed; only the request going out is checked.
 */
test('ask sends the AI Engine the filters the page shows', function (string $query) {
    // The default period is the last 28 days to today: pin today to 12 August.
    $this->travelTo(Carbon::parse('2026-08-12 12:00:00', 'Asia/Kuala_Lumpur'));

    fakeAgentReply('Noted.');

    $shown = null;
    $this->get(sharedPropsPage().$query)
        ->assertInertia(function (AssertableInertia $page) use (&$shown) {
            $shown = $page->toArray()['props']['filters'];
        });

    $this->getJson(route('ask.chat').$query);

    Queue::fake([SendChatMessage::class]);

    $this->postJson(route('ask.store').$query, ['message' => 'How are we doing?'])->assertOk();

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });

    $picked = fn (array $ids, string $all) => array_values(array_filter($ids, fn ($id) => $id !== $all));

    Http::assertSentCount(1);
    Http::assertSent(function ($request) use ($shown, $picked) {
        $sent = $request->data()['filters'];

        expect($request->url())->toBe('https://ai-engine.test/ask')
            ->and($sent['period'])->toBe(['start' => $shown['startDate'], 'end' => $shown['endDate']])
            ->and($sent['compare_period'])->toBe(['start' => $shown['compareStartDate'], 'end' => $shown['compareEndDate']])
            ->and($sent['outlets'] ?? [])->toBe($picked($shown['outlets'], DashboardFilters::ALL_OUTLETS))
            ->and($sent['channels'] ?? [])->toBe($picked($shown['channels'], DashboardFilters::ALL_CHANNELS));

        return true;
    });
})->with([
    'the default view' => [''],
    'a month against the year before, two outlets' => ['?period=2026-07&compare=year&outlets=outlet-1,outlet-2'],
    'a custom range against a custom range, one channel' => ['?period=2026-06-03..2026-06-16&compare=2026-05-06..2026-05-19&channels=grabfood'],
    'a week matched by exact date' => ['?period=2026-08-03..2026-08-09&align=date'],
    'today, the business date still open' => ['?period=2026-08-12'],
    'every list filter at once' => ['?period=2026-07-01..2026-07-14&outlets=outlet-1&channels=grabfood,foodpanda&orderTypes=dine-in'],
]);

test('ask clear ends the active chat and returns a new empty one', function () {
    fakeAgentReply('Done.');

    $this->getJson(route('ask.chat'));
    askAndRunJob('Hello')->assertOk();

    $endedChatId = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->value('id');

    $this->postJson(route('ask.clear'))
        ->assertOk()
        ->assertJsonPath('messages', [])
        ->assertJsonPath('chat.status', 'active')
        ->assertJsonPath('chat.isAwaitingReply', false);

    $newChatId = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->sole()->id;

    expect(ChatbotChat::query()->find($endedChatId)->status)->toBe(ChatbotChat::STATUS_ENDED)
        ->and($newChatId)->not->toBe($endedChatId);

    $this->getJson(route('ask.chat'))->assertJsonPath('chat.id', $newChatId);
});

test('clearing the session marks a pending reply as failed', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?'])
        ->assertOk();

    $pendingMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($pendingMessage->status)->toBe(ChatbotMessage::STATUS_PENDING);

    $this->postJson(route('ask.clear'))->assertOk();

    expect($pendingMessage->fresh()->status)->toBe(ChatbotMessage::STATUS_FAILED);
});

test('a reply that arrives after the session was cleared is dropped', function () {
    fakeAgentReply('Too late.');
    Queue::fake([SendChatMessage::class]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?'])
        ->assertOk();

    $pendingMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    $this->postJson(route('ask.clear'));

    Queue::assertPushed(SendChatMessage::class, function (SendChatMessage $job) {
        $job->handle(app(ChatSession::class));

        return true;
    });

    expect($pendingMessage->fresh())
        ->status->toBe(ChatbotMessage::STATUS_FAILED)
        ->content->toBe('');
});

test('a pending reply older than max_duration is marked failed on the next view', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    config(['ai_engine.chat.max_duration' => 300]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?'])
        ->assertOk();

    $pendingMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    $this->travel(301)->seconds();

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('chat.status', 'active')
        ->assertJsonPath('chat.isAwaitingReply', false);

    expect($pendingMessage->fresh()->status)->toBe(ChatbotMessage::STATUS_FAILED);
});

test('ask prompt persists needs_clarification answer as assistant message', function () {
    Http::fake([
        'https://ai-engine.test/*' => Http::response([
            'status' => 'needs_clarification',
            'question' => 'Which outlet did you mean?',
        ], 200),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('Which outlets have the worst ops health?')
        ->assertOk();

    $chat = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->latest('id')->first();

    expect($chat)->not->toBeNull()
        ->and(ChatbotMessage::query()->count())->toBe(2)
        ->and($chat->messages()->orderBy('id')->pluck('content')->all())
        ->toBe([
            'Which outlets have the worst ops health?',
            'Which outlet did you mean?',
        ]);

    $apiCall = ChatbotApiCall::query()->first();

    expect($apiCall->success)->toBeTrue()
        ->and($apiCall->response_payload['status'])->toBe('needs_clarification');

    $this->getJson(route('ask.chat'))
        ->assertJsonCount(2, 'messages')
        ->assertJsonPath('messages.0.role', 'user')
        ->assertJsonPath('messages.0.content', 'Which outlets have the worst ops health?')
        ->assertJsonPath('messages.1.role', 'bot')
        ->assertJsonPath('messages.1.content', 'Which outlet did you mean?');
});

test('ask prompt surfaces agent error status as a failed assistant message', function () {
    Http::fake([
        'https://ai-engine.test/*' => Http::response([
            'status' => 'error',
            'message' => 'I can only answer questions about our aggregated business metrics.',
        ], 200),
    ]);

    $this->getJson(route('ask.chat'));

    // The enqueue itself always succeeds — the agent isn't called until the queued job runs, so
    // failure now surfaces as a failed assistant message rather than a session flash error.
    askAndRunJob('Which outlets have the worst ops health?')
        ->assertOk();

    expect(ChatbotMessage::query()->count())->toBe(2)
        ->and(ChatbotApiCall::query()->count())->toBe(1);

    $userMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_USER)->first();
    $failedMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($userMessage->status)->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->and($failedMessage->status)->toBe(ChatbotMessage::STATUS_FAILED)
        ->and($failedMessage->error_message)->toBe('I can only answer questions about our aggregated business metrics.');

    $apiCall = ChatbotApiCall::query()->first();

    expect($apiCall->success)->toBeFalse()
        ->and($apiCall->status_code)->toBeNull()
        ->and($apiCall->error_message)->toBe('I can only answer questions about our aggregated business metrics.')
        ->and($apiCall->request_payload['question'])->toBe('Which outlets have the worst ops health?')
        ->and($apiCall->bearer_token)->not->toBeNull()
        ->and(json_decode($apiCall->response_body, true))->toBe([
            'status' => 'error',
            'message' => 'I can only answer questions about our aggregated business metrics.',
        ]);
});

test('ask prompt surfaces agent transport failure as a failed assistant message', function () {
    Http::fake([
        'https://ai-engine.test/*' => Http::response('upstream failure', 502),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('What happened at Kajang?')
        ->assertOk();

    expect(ChatbotMessage::query()->count())->toBe(2)
        ->and(ChatbotApiCall::query()->count())->toBe(1);

    $failedMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($failedMessage->status)->toBe(ChatbotMessage::STATUS_FAILED);

    $apiCall = ChatbotApiCall::query()->first();

    expect($apiCall->success)->toBeFalse()
        ->and($apiCall->status_code)->toBe(502)
        ->and($apiCall->request_payload['question'])->toBe('What happened at Kajang?')
        ->and($apiCall->response_body)->toBe('upstream failure');
});

test('ask retry re-dispatches a failed reply and can succeed', function () {
    // A single fake registered up front, in order: Http::fake() stubs for the same URL pattern
    // don't replace one another — the first-registered match wins — so the failure and the
    // eventual success reply have to be one sequence rather than two separate fakeAgentReply()
    // calls.
    Http::fake([
        'https://ai-engine.test/*' => Http::sequence()
            ->push('upstream failure', 502)
            ->push(['status' => 'answer', 'text' => 'Kajang recovered fully.']),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('What happened at Kajang?')->assertOk();

    $failedMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($failedMessage->status)->toBe(ChatbotMessage::STATUS_FAILED);

    retryAndRunJob()
        ->assertOk();

    expect($failedMessage->fresh())
        ->status->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->content->toBe('Kajang recovered fully.');

    expect(ChatbotMessage::query()->count())->toBe(2)
        ->and(ChatbotApiCall::query()->count())->toBe(2);
});

test('ask stream emits delta snapshots for a pending reply with partial content', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    config([
        'ai_engine.stream.window_seconds' => 0,
        'ai_engine.stream.poll_interval_ms' => 1,
    ]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?'])
        ->assertOk();

    $pendingMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();
    $pendingMessage->update(['content' => 'Sales are ']);

    $response = $this->get(route('ask.stream'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');

    expect($response->streamedContent())
        ->toContain('event: delta')
        ->toContain('"id":"'.$pendingMessage->id.'"')
        ->toContain('"content":"Sales are "');
});

test('ask stream resolves immediately when there is no pending reply', function () {
    fakeAgentReply('Sales are up 12%.');

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')->assertOk();

    // The reply already completed above, so the stream's very first check finds nothing pending
    // and resolves without sleeping — keeping this test fast despite the 750ms poll interval.
    $response = $this->get(route('ask.stream'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');

    expect($response->streamedContent())->toContain('event: resolved');
});

test('ask stream resolves immediately when there is no active chat', function () {
    // Never opened the panel, so there is no chat at all yet — nothing to wait for.
    $response = $this->get(route('ask.stream'))->assertOk();

    expect($response->streamedContent())->toContain('event: resolved');
});

test('ask stream resolves immediately while a reply is pending but stale', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    config(['ai_engine.chat.max_duration' => 300]);

    $this->getJson(route('ask.chat'));

    $this->postJson(route('ask.store'), ['message' => 'How are sales trending?']);

    $this->travel(301)->seconds();

    // Opening the panel first runs the stale-pending guard, same as the panel itself does before
    // the stream ever gets a chance to sit and wait on a reply that is never coming.
    $this->getJson(route('ask.chat'));

    $response = $this->get(route('ask.stream'))->assertOk();

    expect($response->streamedContent())->toContain('event: resolved');
});

test('ask prompt throttles partial content while streaming from agent', function () {
    config([
        'ai_engine.chat.stream_content_throttle_ms' => 0,
    ]);

    Http::fake([
        'https://ai-engine.test/*' => Http::response(
            file_get_contents(base_path('tests/fixtures/ai-engine-stream.sse')),
            200,
            ['Content-Type' => 'text/event-stream; charset=UTF-8'],
        ),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')->assertOk();

    $assistantMessage = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($assistantMessage->status)->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->and($assistantMessage->content)->toBe('Sales are up 12%.');
});

test('ask prompt validates message payload', function () {
    Http::preventStrayRequests();

    $this->postJson(route('ask.store'), [
        'message' => '',
    ])->assertJsonValidationErrors('message');
});

test('ask prompt writes handoff json when enabled', function () {
    fakeAgentReply('Sales are up 12%.');

    $handoffPath = storage_path('framework/testing/ai-engine-handoff.json');

    config([
        'ai_engine.handoff.enabled' => true,
        'ai_engine.handoff.path' => $handoffPath,
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')->assertOk();

    expect(File::exists($handoffPath))->toBeTrue();

    $handoff = json_decode(File::get($handoffPath), true);

    expect($handoff['message'])->toBe('How are sales trending?')
        ->and($handoff['reply'])->toBe('Sales are up 12%.')
        ->and($handoff['messages'])->toHaveCount(2)
        ->and($handoff['api_calls'])->toHaveCount(1)
        ->and($handoff['api_calls'][0]['success'])->toBeTrue();

    File::delete($handoffPath);
});

/**
 * The AI Engine's card answer, as it sends one (the reference reply of 16 Nov 2026), naming
 * three outlets and two items: one item unknown, one outlet name shared by two outlets.
 *
 * @return array<string, mixed>
 */
function engineCardAnswer(): array
{
    return [
        'kind' => 'card',
        'text' => null,
        'point' => 'Net Sales fell 29.0% in the week of 3 to 9 August, and five outlets sit at the bottom of the ranking.',
        'why' => [
            'The lowest outlet, Imago KK, recorded Net Sales of RM 604.26, down 50.4%.',
            'Classic Beef Burger sold less at Nilai and JB City Square.',
        ],
        'evidence' => [
            ['type' => 'outlet', 'name' => 'Imago KK', 'value' => null],
            ['type' => 'outlet', 'name' => 'nilai', 'value' => 'RM 812.10'],
            ['type' => 'outlet', 'name' => 'JB City Square', 'value' => null],
            ['type' => 'product', 'name' => 'Classic Beef Burger', 'value' => null],
            ['type' => 'product', 'name' => 'Gift Card RM50', 'value' => null],
        ],
        'status' => null,
        'follow_up' => [
            'question' => 'Would you like a channel breakdown, or a category breakdown?',
            'options' => ['Channel breakdown', 'Category breakdown'],
        ],
    ];
}

function seedCardAnswerNames(int $tenantId): void
{
    resetAnalyticsFixtures();

    seedDimOutlets($tenantId, [
        ['source_outlet_id' => '140101', 'outlet_name' => 'Imago KK'],
        ['source_outlet_id' => '140102', 'outlet_name' => 'Nilai'],
        ['source_outlet_id' => '140103', 'outlet_name' => 'JB City Square'],
        ['source_outlet_id' => '140104', 'outlet_name' => 'JB City Square'],
    ]);
    seedDimProduct($tenantId, [
        'product_key' => 'prod-bur-001',
        'source_product_code' => 'BUR-001',
        'product_name' => 'Classic Beef Burger',
        'display_name' => '',
    ]);
}

test('a card answer is kept with the slide-in keys of the outlets and items it names', function () {
    seedCardAnswerNames((int) auth()->user()->tenant_id);

    Http::fake([
        'https://ai-engine.test/*' => Http::response([
            'status' => 'answer',
            'question' => null,
            'message' => null,
            'conversation_id' => 'conv-card',
            'answer' => engineCardAnswer(),
        ], 200),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('Which outlets are at the bottom of the ranking?')->assertOk();

    $reply = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($reply->status)->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->and($reply->content)->toBe(
            "Net Sales fell 29.0% in the week of 3 to 9 August, and five outlets sit at the bottom of the ranking.\n\n"
            ."- The lowest outlet, Imago KK, recorded Net Sales of RM 604.26, down 50.4%.\n"
            .'- Classic Beef Burger sold less at Nilai and JB City Square.',
        );

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('messages.1.answer', [
            'kind' => 'card',
            'status' => null,
            'point' => 'Net Sales fell 29.0% in the week of 3 to 9 August, and five outlets sit at the bottom of the ranking.',
            'text' => null,
            'why' => [
                'The lowest outlet, Imago KK, recorded Net Sales of RM 604.26, down 50.4%.',
                'Classic Beef Burger sold less at Nilai and JB City Square.',
            ],
            'evidence' => [
                ['kind' => 'outlet', 'name' => 'Imago KK', 'value' => null, 'key' => '140101'],
                ['kind' => 'outlet', 'name' => 'nilai', 'value' => 'RM 812.10', 'key' => '140102'],
                ['kind' => 'outlet', 'name' => 'JB City Square', 'value' => null, 'key' => null],
                ['kind' => 'item', 'name' => 'Classic Beef Burger', 'value' => null, 'key' => 'BUR-001'],
                ['kind' => 'item', 'name' => 'Gift Card RM50', 'value' => null, 'key' => null],
            ],
            'followUp' => [
                'question' => 'Would you like a channel breakdown, or a category breakdown?',
                'options' => ['Channel breakdown', 'Category breakdown'],
            ],
        ]);
});

test('a card answer never links another Tenant\'s outlet', function () {
    $tenantId = (int) auth()->user()->tenant_id;

    resetAnalyticsFixtures();
    seedDimOutlets($tenantId + 1, [['source_outlet_id' => '990101', 'outlet_name' => 'Imago KK']]);

    Http::fake([
        'https://ai-engine.test/*' => Http::response(['status' => 'answer', 'answer' => engineCardAnswer()], 200),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('Which outlets are at the bottom of the ranking?')->assertOk();

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('messages.1.answer.evidence.0.name', 'Imago KK')
        ->assertJsonPath('messages.1.answer.evidence.0.key', null);
});

test('a card answer that arrives on the stream\'s last event is kept as the reply', function () {
    seedCardAnswerNames((int) auth()->user()->tenant_id);

    $end = json_encode(['conversation_id' => 'conv-card', 'status' => 'answer', 'answer' => engineCardAnswer()]);

    Http::fake([
        'https://ai-engine.test/*' => Http::response(
            "event: message_start\ndata: {\"conversation_id\": \"conv-card\"}\n\n"
            ."event: message_end\ndata: {$end}\n\ndata: [DONE]\n\n",
            200,
            ['Content-Type' => 'text/event-stream; charset=UTF-8'],
        ),
    ]);

    $this->getJson(route('ask.chat'));

    askAndRunJob('Which outlets are at the bottom of the ranking?')->assertOk();

    $reply = ChatbotMessage::query()->where('role', ChatbotMessage::ROLE_ASSISTANT)->first();

    expect($reply->status)->toBe(ChatbotMessage::STATUS_COMPLETE)
        ->and($reply->content)->toStartWith('Net Sales fell 29.0%')
        ->and($reply->answer['kind'])->toBe('card')
        ->and($reply->answer['evidence'][0]['key'])->toBe('140101')
        ->and(ChatbotApiCall::query()->first()->response_payload['answer']['kind'])->toBe('card');
});

test('a plain text reply keeps no structured answer', function () {
    fakeAgentReply('Sales are up 12%.');

    $this->getJson(route('ask.chat'));

    askAndRunJob('How are sales trending?')->assertOk();

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('messages.1.content', 'Sales are up 12%.')
        ->assertJsonPath('messages.1.answer', null);
});

/**
 * A brief the AI Engine wrote for the Tenant, as Today's Brief shows it, written at 7:30am.
 */
function writeBriefFor(int $tenantId): DailyBrief
{
    $recorder = app(DailyBriefRecorder::class);
    $call = $recorder->start($tenantId, '2026-07-09', ['closing_date' => '2026-07-09']);

    $brief = $recorder->finish($call, true, 200, payload: [
        'headline' => 'Lunch is 18% below last Tuesday, mostly at Suria KLCC.',
        'items' => [
            ['text' => 'Refunds at Bangsar Village hit 4.8%', 'status' => 'Critical', 'context' => 'Refunds rose from 1.2%.'],
            ['text' => 'ShopeeFood down for a third week', 'status' => 'Monitor', 'context' => 'Orders fell three weeks running.'],
        ],
    ]);

    $call->update(['completed_at' => Carbon::parse('2026-07-10 07:30:00')]);

    return $brief->fresh(['items', 'apiCall']);
}

test('a question asked with the brief attached sends the engine the brief and quotes its headline', function () {
    fakeAgentReply('Worth a look.');
    $brief = writeBriefFor(auth()->user()->tenant_id);

    $this->getJson(route('ask.chat'));

    askAndRunJob('Is this worth acting on?', ['attachment' => ['brief_id' => $brief->id]])
        ->assertOk()
        ->assertJsonPath('messages.0.quote', [
            'writtenAt' => $brief->writtenAt()->toIso8601String(),
            'text' => 'Lunch is 18% below last Tuesday, mostly at Suria KLCC.',
        ]);

    Http::assertSent(fn ($request) => $request->data()['attachment'] === [
        'type' => 'brief',
        'closing_date' => '2026-07-09',
        'headline' => 'Lunch is 18% below last Tuesday, mostly at Suria KLCC.',
        'items' => [
            ['text' => 'Refunds at Bangsar Village hit 4.8%', 'status' => 'Critical'],
            ['text' => 'ShopeeFood down for a third week', 'status' => 'Monitor'],
        ],
    ]);

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('messages.0.quote.text', 'Lunch is 18% below last Tuesday, mostly at Suria KLCC.')
        ->assertJsonPath('messages.1.quote', null);
});

test('a question asked with one item attached sends the engine that item and quotes its line', function () {
    fakeAgentReply('Delivery prices changed.');
    $brief = writeBriefFor(auth()->user()->tenant_id);
    $item = $brief->items[1];

    $this->getJson(route('ask.chat'));

    askAndRunJob('Why is ShopeeFood dropping?', ['attachment' => ['brief_id' => $brief->id, 'item_id' => $item->id]])
        ->assertOk()
        ->assertJsonPath('messages.0.quote.text', 'ShopeeFood down for a third week');

    Http::assertSent(fn ($request) => $request->data()['attachment'] === [
        'type' => 'brief_item',
        'closing_date' => '2026-07-09',
        'headline' => null,
        'items' => [['text' => 'ShopeeFood down for a third week', 'status' => 'Monitor']],
    ]);
});

test('the quote keeps the brief as it was when asked, whatever is written later', function () {
    fakeAgentReply('Worth a look.');
    $brief = writeBriefFor(auth()->user()->tenant_id);

    $this->getJson(route('ask.chat'));
    askAndRunJob('Is this worth acting on?', ['attachment' => ['brief_id' => $brief->id]]);

    $brief->update(['headline' => 'A newer headline.']);
    $brief->delete();

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('messages.0.quote.text', 'Lunch is 18% below last Tuesday, mostly at Suria KLCC.');
});

test('a question is not sent with another Tenant\'s brief or an item from another brief', function () {
    Http::preventStrayRequests();
    Queue::fake([SendChatMessage::class]);

    $theirs = writeBriefFor(Tenant::factory()->create()->id);
    $ours = writeBriefFor(auth()->user()->tenant_id);

    $this->postJson(route('ask.store'), ['message' => 'Why?', 'attachment' => ['brief_id' => $theirs->id]])
        ->assertJsonValidationErrors('attachment');

    $this->postJson(route('ask.store'), [
        'message' => 'Why?',
        'attachment' => ['brief_id' => $ours->id, 'item_id' => $theirs->items[0]->id],
    ])->assertJsonValidationErrors('attachment');

    expect(ChatbotMessage::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a retried question is sent with its brief again', function () {
    Http::fake([
        'https://ai-engine.test/*' => Http::sequence()
            ->push('upstream failure', 502)
            ->push(['status' => 'answer', 'text' => 'Worth a look.']),
    ]);
    $brief = writeBriefFor(auth()->user()->tenant_id);

    $this->getJson(route('ask.chat'));
    askAndRunJob('Is this worth acting on?', ['attachment' => ['brief_id' => $brief->id]]);
    retryAndRunJob()->assertOk();

    $sent = Http::recorded()->map(fn ($pair) => $pair[0]->data()['attachment']['type'] ?? null)->all();

    expect($sent)->toBe(['brief', 'brief']);
});

/**
 * A past chat of the person's, its first question asked at $at.
 */
function pastChat(User $user, string $question, CarbonInterface $at, string $status = ChatbotChat::STATUS_ENDED, ?array $attachment = null): ChatbotChat
{
    $chat = ChatbotChat::query()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        'browser_session_id' => 'test',
        'status' => $status,
    ]);

    $chat->messages()->create(['role' => ChatbotMessage::ROLE_USER, 'content' => $question, 'attachment' => $attachment, 'status' => ChatbotMessage::STATUS_COMPLETE])
        ->forceFill(['created_at' => $at])->save();
    $chat->messages()->create(['role' => ChatbotMessage::ROLE_ASSISTANT, 'content' => 'An answer.', 'status' => ChatbotMessage::STATUS_COMPLETE])
        ->forceFill(['created_at' => $at->copy()->addMinute()])->save();

    return $chat;
}

test('each person has their own chat, not the Tenant\'s', function () {
    fakeAgentReply('Sales are up.');
    $me = auth()->user();

    $this->getJson(route('ask.chat'));
    askAndRunJob('How are sales?');

    $colleague = User::factory()->create(['tenant_id' => auth()->user()->tenant_id]);

    $this->actingAs($colleague)
        ->getJson(route('ask.chat'))
        ->assertJsonPath('messages', []);

    expect(ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$me->id, $colleague->id])->sort()->values()->all());
});

test('a chat is bound to its person, not their Tenant: moved to another, they keep History and ask about the new one', function () {
    fakeAgentReply('Sales are up.');
    $me = auth()->user();
    $past = pastChat($me, 'How did GrabFood do this week?', now()->subDay());
    $moved = Tenant::factory()->create();
    $me->update(['tenant_id' => $moved->id]);
    $this->actingAs($me->fresh());

    $this->getJson(route('ask.history'))->assertJsonPath('threads.0.id', $past->id);
    $this->postJson(route('ask.reopen', $past->id))->assertJsonPath('chat.id', $past->id);
    askAndRunJob('And this week?');

    $apiCall = ChatbotApiCall::query()->latest('id')->first();
    [, $jwtPayload] = explode('.', (string) $apiCall->bearer_token);
    $claims = json_decode(base64_decode(strtr($jwtPayload, '-_', '+/')), true);

    expect($past->fresh()->tenant_id)->toBe($moved->id)
        ->and($claims['tenant_id'])->toBe($moved->id);
});

test('history lists the person\'s chats of the last 30 days, the latest first, by first question or quoted brief', function () {
    $this->travelTo(Carbon::parse('2026-11-18 15:00:00'));
    $me = auth()->user();

    $older = pastChat($me, 'How did GrabFood do this week?', now()->subDays(3));
    $brief = pastChat($me, 'Is this worth acting on?', now()->subHours(2), attachment: [
        'type' => 'brief', 'closing_date' => '2026-11-17', 'headline' => 'Lunch is 18% below last Tuesday.',
        'items' => [], 'written_at' => '2026-11-18T07:30:00+08:00',
    ]);
    $current = pastChat($me, 'Which outlets are behind pace?', now()->subHour(), ChatbotChat::STATUS_ACTIVE);
    pastChat($me, 'Too old to keep', now()->subDays(31));
    pastChat(User::factory()->create(['tenant_id' => $me->tenant_id]), 'A colleague\'s question', now());
    ChatbotChat::query()->create(['tenant_id' => $me->tenant_id, 'user_id' => $me->id, 'browser_session_id' => 'test', 'status' => ChatbotChat::STATUS_ENDED]);

    $this->getJson(route('ask.history'))
        ->assertOk()
        ->assertJsonPath('keptDays', 30)
        ->assertJsonPath('threads', [
            ['id' => $current->id, 'label' => 'Which outlets are behind pace?', 'lastAt' => now()->subHour()->addMinute()->toIso8601String(), 'isCurrent' => true],
            ['id' => $brief->id, 'label' => 'Lunch is 18% below last Tuesday.', 'lastAt' => now()->subHours(2)->addMinute()->toIso8601String(), 'isCurrent' => false],
            ['id' => $older->id, 'label' => 'How did GrabFood do this week?', 'lastAt' => now()->subDays(3)->addMinute()->toIso8601String(), 'isCurrent' => false],
        ]);
});

test('a chat reopened from history becomes the active one and the one the person was in goes to history', function () {
    $me = auth()->user();
    $past = pastChat($me, 'How did GrabFood do this week?', now()->subDay());
    $current = pastChat($me, 'Which outlets are behind pace?', now()->subHour(), ChatbotChat::STATUS_ACTIVE);

    $this->postJson(route('ask.reopen', $past->id))
        ->assertOk()
        ->assertJsonPath('chat.id', $past->id)
        ->assertJsonPath('messages.0.content', 'How did GrabFood do this week?')
        ->assertJsonPath('chat.startedAt', $past->messages()->orderBy('id')->first()->created_at->toIso8601String());

    expect($past->fresh()->status)->toBe(ChatbotChat::STATUS_ACTIVE)
        ->and($past->fresh()->ended_at)->toBeNull()
        ->and($current->fresh()->status)->toBe(ChatbotChat::STATUS_ENDED);

    $this->getJson(route('ask.chat'))->assertJsonPath('chat.id', $past->id);
});

test('reopening keeps a reply still on its way in its own chat', function () {
    $me = auth()->user();
    $past = pastChat($me, 'How did GrabFood do this week?', now()->subDay());
    $current = pastChat($me, 'Which outlets are behind pace?', now()->subHour(), ChatbotChat::STATUS_ACTIVE);
    $pending = $current->messages()->create(['role' => ChatbotMessage::ROLE_ASSISTANT, 'content' => '', 'status' => ChatbotMessage::STATUS_PENDING]);

    $this->postJson(route('ask.reopen', $past->id))->assertOk();

    expect($pending->fresh()->status)->toBe(ChatbotMessage::STATUS_PENDING);
});

test('a colleague\'s chat, or one older than history keeps, cannot be reopened', function () {
    $me = auth()->user();
    $theirs = pastChat(User::factory()->create(['tenant_id' => $me->tenant_id]), 'Theirs', now()->subHour());
    $old = pastChat($me, 'Too old', now()->subDays(31));

    $this->postJson(route('ask.reopen', $theirs->id))->assertNotFound();
    $this->postJson(route('ask.reopen', $old->id))->assertNotFound();

    expect($theirs->fresh()->status)->toBe(ChatbotChat::STATUS_ENDED);
});

test('new chat sends the chat to history and starts an empty one', function () {
    fakeAgentReply('Sales are up.');

    $this->getJson(route('ask.chat'));
    askAndRunJob('How are sales?');
    $first = ChatbotChat::query()->where('status', ChatbotChat::STATUS_ACTIVE)->sole();

    $this->postJson(route('ask.clear'))->assertJsonPath('messages', []);

    $this->getJson(route('ask.history'))
        ->assertJsonCount(1, 'threads')
        ->assertJsonPath('threads.0.id', $first->id)
        ->assertJsonPath('threads.0.isCurrent', false);
});

<?php

use App\Data\Brief\BriefItemStatus;
use App\Exceptions\AiEngineException;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiEngine\AiEngineClient;
use App\Services\AiEngine\BriefAttachment;
use App\Services\Dashboard\DashboardFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * @return array<string, mixed>
 */
function decodeJwtPayload(string $token): array
{
    [, $payload] = explode('.', $token);
    $decoded = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

    return is_array($decoded) ? $decoded : [];
}

beforeEach(function () {
    config([
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
        'ai_engine.tenant_bearer.ttl_seconds' => 300,
    ]);
});

test('ai engine client posts question and filters to ask endpoint', function () {
    // The default period is the last 28 days to today: pin today to 12 August.
    $this->travelTo(Carbon::parse('2026-08-12 12:00:00', 'Asia/Kuala_Lumpur'));

    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.chat.path' => '/ask',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'answer',
            'text' => 'Sales are up 12%.',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $result = $client->completeChat('How are sales?', [], $filters);

    expect($result->answer)->toBe('Sales are up 12%.')
        ->and($result->status)->toBe('answer')
        ->and($result->payload['text'])->toBe('Sales are up 12%.')
        ->and($result->requestPayload)->toBe([
            'question' => 'How are sales?',
            'filters' => [
                'period' => ['start' => '2026-07-16', 'end' => '2026-08-12'],
                'default_categories' => [],
                'compare_period' => ['start' => '2026-06-18', 'end' => '2026-07-15'],
            ],
        ])
        ->and(json_decode($result->responseBody, true))->toBe([
            'status' => 'answer',
            'text' => 'Sales are up 12%.',
        ])
        ->and($result->bearerToken)->not->toBeNull()
        ->and(decodeJwtPayload((string) $result->bearerToken)['tenant_id'])->toBe(42);

    Http::assertSent(function ($request) use ($result) {
        $auth = $request->header('Authorization')[0] ?? '';
        $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
        $claims = decodeJwtPayload($token);

        return $request->url() === 'https://ai-engine.test/ask'
            && $token === $result->bearerToken
            && ($claims['tenant_id'] ?? null) === 42
            && $request->data() === [
                'question' => 'How are sales?',
                'filters' => [
                    'period' => ['start' => '2026-07-16', 'end' => '2026-08-12'],
                    'default_categories' => [],
                    'compare_period' => ['start' => '2026-06-18', 'end' => '2026-07-15'],
                ],
            ];
    });
});

test('ai engine client omits outlets and channels when unfiltered', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(
        outlets: ['outlet-1'],
        channels: ['grabfood'],
        tenantId: 42,
    );

    $client->completeChat('How are sales?', [], $filters);

    Http::assertSent(function ($request) {
        $data = $request->data();

        return $data['filters']['outlets'] === ['outlet-1']
            && $data['filters']['channels'] === ['grabfood'];
    });
});

test('ai engine client returns needs_clarification answer without throwing', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'needs_clarification',
            'question' => 'Which outlet did you mean?',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $result = $client->completeChat('How are sales?', [], $filters);

    expect($result->status)->toBe('needs_clarification')
        ->and($result->answer)->toBe('Which outlet did you mean?');
});

test('ai engine client throws when status is error', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'error',
            'message' => 'Something went wrong answering that question. Please try again.',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('Hello', [], $filters);
})->throws(AiEngineException::class, 'Something went wrong answering that question. Please try again.');

test('ai engine client falls back to generic message when error message is empty', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'error',
            'message' => '',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('Hello', [], $filters);
})->throws(AiEngineException::class, 'AI Engine returned an error.');

test('ai engine client captures request payload and response body on http failure', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response('Not Found', 404),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    try {
        $client->completeChat('Hello', [], $filters);
        $this->fail('Expected a AiEngineException to be thrown.');
    } catch (AiEngineException $exception) {
        expect($exception->statusCode)->toBe(404)
            ->and($exception->responseBody)->toBe('Not Found')
            ->and($exception->requestPayload['question'])->toBe('Hello')
            ->and($exception->bearerToken)->not->toBeNull()
            ->and(decodeJwtPayload((string) $exception->bearerToken)['tenant_id'])->toBe(42)
            ->and($exception->getMessage())->toBe('AI Engine request failed with status 404. Not Found');
    }
});

test('ai engine client omits conversation_id when none is given', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('How are sales?', [], $filters);

    Http::assertSent(function ($request) {
        return ! array_key_exists('conversation_id', $request->data());
    });
});

test('ai engine client sends conversation_id when provided', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('And Bangsar?', [], $filters, 'conv-123');

    Http::assertSent(function ($request) {
        return $request->data()['conversation_id'] === 'conv-123';
    });
});

test('ai engine client captures conversation_id from response', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'answer',
            'text' => 'ok',
            'conversation_id' => 'conv-456',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $result = $client->completeChat('How are sales?', [], $filters);

    expect($result->conversationId)->toBe('conv-456');
});

test('ai engine client throws when answer is empty', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'answer',
            'text' => '',
        ], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('Hello', [], $filters);
})->throws(AiEngineException::class, 'The AI Engine returned an empty answer.');

test('ai engine client includes authenticated user id in bearer token', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $this->actingAs($user);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: $tenant->id);

    $client->completeChat('How are sales?', [], $filters);

    Http::assertSent(function ($request) use ($user, $tenant) {
        $auth = $request->header('Authorization')[0] ?? '';
        $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
        $claims = decodeJwtPayload($token);

        return ($claims['tenant_id'] ?? null) === $tenant->id
            && ($claims['user_id'] ?? null) === $user->id
            && ($claims['sub'] ?? null) === $user->id;
    });
});

test('ai engine client includes passed user id in bearer token without auth', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('How are sales?', [], $filters, userId: 17);

    Http::assertSent(function ($request) {
        $auth = $request->header('Authorization')[0] ?? '';
        $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
        $claims = decodeJwtPayload($token);

        return ($claims['tenant_id'] ?? null) === 42
            && ($claims['user_id'] ?? null) === 17
            && ($claims['sub'] ?? null) === 17;
    });
});

test('ai engine client throws when signing secret is missing', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.tenant_bearer.signing_secret' => '',
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->completeChat('Hello', [], $filters);
})->throws(AiEngineException::class, 'AI Engine is not configured.');

test('ai engine client streams sse tokens and returns accumulated answer', function () {
    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.chat.path' => '/ask',
    ]);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(
            file_get_contents(base_path('tests/fixtures/ai-engine-stream.sse')),
            200,
            ['Content-Type' => 'text/event-stream; charset=UTF-8'],
        ),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);
    $deltas = [];

    $result = $client->streamChat(
        'How are sales?',
        [],
        $filters,
        function (string $content) use (&$deltas): void {
            $deltas[] = $content;
        },
    );

    expect($result->answer)->toBe('Sales are up 12%.')
        ->and($result->status)->toBe('answer')
        ->and($result->conversationId)->toBe('conv-fixture-1')
        ->and($deltas)->toBe(['Sales are ', 'Sales are up 12%.']);

    Http::assertSent(function ($request) {
        return ($request->header('Accept')[0] ?? '') === 'text/event-stream';
    });
});

test('ai engine client falls back to json when engine does not stream', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response([
            'status' => 'answer',
            'text' => 'Sales are up 12%.',
        ], 200, ['Content-Type' => 'application/json']),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);
    $deltas = [];

    $result = $client->streamChat(
        'How are sales?',
        [],
        $filters,
        function (string $content) use (&$deltas): void {
            $deltas[] = $content;
        },
    );

    expect($result->answer)->toBe('Sales are up 12%.')
        ->and($deltas)->toBe(['Sales are up 12%.']);
});

test('ai engine client throws on sse error event', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(
            "event: error\ndata: {\"message\":\"Engine failure\"}\n\n",
            200,
            ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $client = app(AiEngineClient::class);
    $filters = new DashboardFilters(tenantId: 42);

    $client->streamChat('Hello', [], $filters, static function (): void {});
})->throws(AiEngineException::class, 'Engine failure');

test('ai engine client attaches a brief item to the question', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $attachment = BriefAttachment::item('2026-07-09', 'Cancellations climbed to 1.78%', BriefItemStatus::Monitor);

    $result = app(AiEngineClient::class)->completeChat(
        'Why are cancellations climbing?',
        [],
        new DashboardFilters(tenantId: 42),
        attachment: $attachment,
    );

    expect($result->requestPayload['attachment'])->toBe([
        'type' => 'brief_item',
        'closing_date' => '2026-07-09',
        'headline' => null,
        'items' => [['text' => 'Cancellations climbed to 1.78%', 'status' => 'Monitor']],
    ]);

    Http::assertSent(fn ($request) => $request->data()['attachment'] === $result->requestPayload['attachment']);
});

test('an item kept with its brief\'s headline is sent without it', function () {
    $stored = [
        'type' => 'brief_item',
        'closing_date' => '2026-07-09',
        'headline' => 'Sales eased.',
        'items' => [['text' => 'Cancellations climbed to 1.78%', 'status' => 'Critical']],
        'written_at' => '2026-07-10T07:30:00+08:00',
    ];

    expect(BriefAttachment::fromStored($stored)->toPayload())->toBe([
        'type' => 'brief_item',
        'closing_date' => '2026-07-09',
        'headline' => null,
        'items' => [['text' => 'Cancellations climbed to 1.78%', 'status' => 'Critical']],
    ]);
});

test('ai engine client attaches the whole brief with its headline', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $attachment = BriefAttachment::brief('2026-07-09', 'Sales eased.', [
        ['text' => 'Net sales slipped', 'status' => BriefItemStatus::Monitor],
        ['text' => 'Delivery got faster', 'status' => BriefItemStatus::Favorable],
    ]);

    $result = app(AiEngineClient::class)->completeChat('Brief me', [], new DashboardFilters(tenantId: 42), attachment: $attachment);

    expect($result->requestPayload['attachment'])->toBe([
        'type' => 'brief',
        'closing_date' => '2026-07-09',
        'headline' => 'Sales eased.',
        'items' => [
            ['text' => 'Net sales slipped', 'status' => 'Monitor'],
            ['text' => 'Delivery got faster', 'status' => 'Favorable'],
        ],
    ]);
});

test('ai engine client sends no attachment by default', function () {
    config(['ai_engine.base_url' => 'https://ai-engine.test']);

    Http::fake([
        'https://ai-engine.test/ask' => Http::response(['status' => 'answer', 'text' => 'ok'], 200),
    ]);

    $result = app(AiEngineClient::class)->completeChat('How are sales?', [], new DashboardFilters(tenantId: 42));

    expect($result->requestPayload)->not->toHaveKey('attachment');
});

test('brief attachment rejects a closing date that is not Y-m-d', function () {
    BriefAttachment::item('09/07/2026', 'Net sales slipped', BriefItemStatus::Monitor);
})->throws(InvalidArgumentException::class);

<?php

use App\Data\Brief\BriefItemStatus;
use App\Models\DailyBrief;
use App\Models\DailyBriefApiCall;
use App\Models\Tenant;
use App\Services\AiEngine\DailyBriefRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{headline: string, items: list<array{text: string, status: string, context: string}>}
 */
function engineBrief(string $headline = 'Sales eased and service times are running longer than usual.'): array
{
    return [
        'headline' => $headline,
        'items' => [
            ['text' => 'Net sales slipped to RM 94,673.34', 'status' => 'Monitor', 'context' => 'Net Sales fell across 3 completed weeks.'],
            ['text' => 'Cancellations climbed to 1.78%', 'status' => 'Critical', 'context' => 'Cancellation Rate rose from 0.69% to 1.78%.'],
            ['text' => 'Delivery got faster', 'status' => 'Favourable', 'context' => 'Delivery Duration fell to 30 min.'],
        ],
    ];
}

function recordBrief(int $tenantId, string $closingDate, ?array $payload = null): ?DailyBrief
{
    $recorder = app(DailyBriefRecorder::class);
    $call = $recorder->start($tenantId, $closingDate, ['closing_date' => $closingDate]);

    return $recorder->finish($call, true, 200, payload: $payload ?? engineBrief());
}

test('a generated brief is saved with its items in order', function () {
    Tenant::factory()->create(['id' => 3]);

    $brief = recordBrief(3, '2026-07-09');

    expect($brief)->not->toBeNull()
        ->and($brief->tenant_id)->toBe(3)
        ->and($brief->closing_date->format('Y-m-d'))->toBe('2026-07-09')
        ->and($brief->headline)->toBe('Sales eased and service times are running longer than usual.')
        ->and($brief->items->pluck('position')->all())->toBe([0, 1, 2])
        ->and($brief->items->pluck('text')->all())->toBe([
            'Net sales slipped to RM 94,673.34',
            'Cancellations climbed to 1.78%',
            'Delivery got faster',
        ])
        ->and($brief->items[0]->status)->toBe(BriefItemStatus::Monitor)
        ->and($brief->items[2]->status)->toBe(BriefItemStatus::Favorable)
        ->and($brief->items[1]->context)->toBe('Cancellation Rate rose from 0.69% to 1.78%.');

    $call = $brief->apiCall;

    expect($call->success)->toBeTrue()
        ->and($call->status_code)->toBe(200)
        ->and($call->response_payload)->toBe(engineBrief())
        ->and($call->completed_at)->not->toBeNull();
});

test('only the latest brief is shown: the one written last, whatever day it is from', function () {
    Tenant::factory()->create(['id' => 3]);
    Tenant::factory()->create(['id' => 4]);

    $this->travelTo('2026-07-10 08:00:00');
    recordBrief(3, '2026-07-09', engineBrief('Wednesday'));

    $this->travel(1)->minutes();
    $latest = recordBrief(3, '2026-07-07', engineBrief('Monday, written last'));

    $this->travel(1)->minutes();
    recordBrief(4, '2026-07-10', engineBrief('Another tenant'));

    expect(DailyBrief::latestFor(3)?->id)->toBe($latest->id)
        ->and(DailyBrief::latestFor(3)?->headline)->toBe('Monday, written last')
        ->and(DailyBrief::latestFor(5))->toBeNull();
});

test('of briefs written in the same second, the one saved last is shown', function () {
    Tenant::factory()->create(['id' => 3]);

    $this->freezeTime();
    recordBrief(3, '2026-07-09', engineBrief('First run'));
    $latest = recordBrief(3, '2026-07-09', engineBrief('Regenerated'));

    expect(DailyBrief::latestFor(3)?->id)->toBe($latest->id);
});

test('a failed call is recorded without a brief', function () {
    Tenant::factory()->create(['id' => 3]);

    $recorder = app(DailyBriefRecorder::class);
    $call = $recorder->start(3, '2026-07-09', ['closing_date' => '2026-07-09'], DailyBriefApiCall::TRIGGER_SYNC);

    expect($recorder->finish($call, false, 422, 'One or more selected outlets could not be found.'))->toBeNull();

    $call->refresh();

    expect($call->success)->toBeFalse()
        ->and($call->trigger_type)->toBe('sync')
        ->and($call->status_code)->toBe(422)
        ->and($call->error_message)->toBe('One or more selected outlets could not be found.')
        ->and(DailyBrief::query()->count())->toBe(0);
});

test('a reply that is not a brief fails the call and never becomes the latest', function (array $payload) {
    Tenant::factory()->create(['id' => 3]);

    $previous = recordBrief(3, '2026-07-08');
    $recorder = app(DailyBriefRecorder::class);
    $call = $recorder->start(3, '2026-07-09', ['closing_date' => '2026-07-09']);

    expect($recorder->finish($call, true, 200, payload: $payload))->toBeNull()
        ->and($call->refresh()->success)->toBeFalse()
        ->and($call->error_message)->toBe('The AI Engine did not return a brief.')
        ->and($call->response_payload)->toBe($payload)
        ->and(DailyBrief::latestFor(3)?->id)->toBe($previous->id);
})->with([
    'no headline' => [['items' => []]],
    'unknown status' => [['headline' => 'H', 'items' => [['text' => 'T', 'status' => 'Normal', 'context' => 'C']]]],
    'item without context' => [['headline' => 'H', 'items' => [['text' => 'T', 'status' => 'Monitor']]]],
]);

test('a brief and its items attach to an Ask Beely question', function () {
    Tenant::factory()->create(['id' => 3]);

    $brief = recordBrief(3, '2026-07-09');

    expect($brief->toAttachment()->toPayload())->toBe([
        'type' => 'brief',
        'closing_date' => '2026-07-09',
        'headline' => 'Sales eased and service times are running longer than usual.',
        'items' => [
            ['text' => 'Net sales slipped to RM 94,673.34', 'status' => 'Monitor'],
            ['text' => 'Cancellations climbed to 1.78%', 'status' => 'Critical'],
            ['text' => 'Delivery got faster', 'status' => 'Favorable'],
        ],
    ])->and($brief->items[1]->toAttachment()->toPayload())->toBe([
        'type' => 'brief_item',
        'closing_date' => '2026-07-09',
        'headline' => null,
        'items' => [['text' => 'Cancellations climbed to 1.78%', 'status' => 'Critical']],
    ]);
});

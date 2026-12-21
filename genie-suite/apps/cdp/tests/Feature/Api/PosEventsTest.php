<?php

use App\Customer\Pos\PosEvent;
use App\Customer\Pos\PosEventStatus;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

beforeEach(fn () => fakeGeniePos());

/**
 * @return array<string, array{status: PosEventStatus, type: string}>
 */
function storedEvents(): array
{
    return CurrentTenant::run(3, fn () => PosEvent::query()->get()->mapWithKeys(fn (PosEvent $event) => [
        $event->event_id => ['status' => $event->status, 'type' => $event->event_type],
    ])->all());
}

test('each event of a batch gets a result, in the order sent, and the accepted ones are stored and processed', function () {
    $events = [orderCompleted(), orderCompleted(['pos_order_id' => 'ORD-2'])];

    posPost('events', ['events' => $events])
        ->assertStatus(202)
        ->assertExactJson(['results' => [
            ['index' => 0, 'event_id' => $events[0]['event_id'], 'status' => 'accepted'],
            ['index' => 1, 'event_id' => $events[1]['event_id'], 'status' => 'accepted'],
        ]]);

    expect(storedEvents())->toEqual([
        $events[0]['event_id'] => ['status' => PosEventStatus::Processed, 'type' => 'OrderCompleted'],
        $events[1]['event_id'] => ['status' => PosEventStatus::Processed, 'type' => 'OrderCompleted'],
    ]);
});

test('an event sent again is a duplicate, in a later batch or the same one', function () {
    $event = orderCompleted();
    posPost('events', ['events' => [$event]])->assertStatus(202);

    $upper = [...$event, 'event_id' => Str::upper($event['event_id'])];

    posPost('events', ['events' => [$event, orderCompleted(['pos_order_id' => 'ORD-2'], ['event_id' => $id = (string) Str::uuid()]), $upper, orderCompleted(['pos_order_id' => 'ORD-2'], ['event_id' => $id])]])
        ->assertStatus(202)
        ->assertJsonPath('results.*.status', ['duplicate', 'accepted', 'duplicate', 'duplicate'])
        ->assertJsonPath('results.2.event_id', $event['event_id']);

    expect(storedEvents())->toHaveCount(2);
});

test('a rejected event does not stop the rest of the batch', function () {
    $events = [
        orderCompleted(['totals' => ['gross' => 3180, 'currency' => 'MYR']]),
        orderCompleted(overrides: ['tenant_id' => '4']),
        orderCompleted(overrides: ['event_version' => 2]),
        posEvent('MemberErased', ['member_id' => (string) Str::uuid()]),
        ['event_type' => 'OrderCompleted'],
        'not an event',
        orderCompleted(),
    ];

    $results = posPost('events', ['events' => $events])->assertStatus(202)->json('results');

    expect($results)->sequence(
        fn ($result) => $result->toMatchArray(['index' => 0, 'event_id' => $events[0]['event_id'], 'status' => 'rejected', 'code' => 'schema_invalid'])
            ->and($result->value['errors'])->toHaveKey('/data/totals'),
        fn ($result) => $result->toMatchArray(['event_id' => $events[1]['event_id'], 'status' => 'rejected', 'code' => 'tenant_mismatch']),
        fn ($result) => $result->toMatchArray(['event_id' => $events[2]['event_id'], 'status' => 'rejected', 'code' => 'unsupported_event']),
        fn ($result) => $result->toMatchArray(['event_id' => $events[3]['event_id'], 'status' => 'rejected', 'code' => 'unsupported_event']),
        fn ($result) => $result->toMatchArray(['index' => 4, 'event_id' => null, 'status' => 'rejected', 'code' => 'schema_invalid']),
        fn ($result) => $result->toMatchArray(['index' => 5, 'event_id' => null, 'status' => 'rejected', 'code' => 'schema_invalid']),
        fn ($result) => $result->toBe(['index' => 6, 'event_id' => $events[6]['event_id'], 'status' => 'accepted']),
    );

    expect(storedEvents())->toHaveKeys([$events[6]['event_id']])->toHaveCount(1);
});

test('a batch whose events are all rejected stores nothing', function () {
    posPost('events', ['events' => [orderCompleted(overrides: ['tenant_id' => '4'])]])
        ->assertStatus(202)
        ->assertJsonPath('results.0.code', 'tenant_mismatch');

    expect(storedEvents())->toBe([]);
});

test('a batch holds 1 to 100 events', function (mixed $events) {
    posPost('events', ['events' => $events])->assertStatus(400)->assertJson(['code' => 'invalid_request']);
})->with([
    'none' => [[]],
    '101' => [fn () => array_map(fn () => orderCompleted(), range(1, 101))],
    'not a list' => [fn () => ['a' => orderCompleted()]],
    'not an array' => ['events'],
]);

test('100 events are taken in one batch', function () {
    $events = array_map(fn (int $n) => orderCompleted(['pos_order_id' => "ORD-{$n}"]), range(1, 100));

    posPost('events', ['events' => $events])->assertStatus(202)->assertJsonCount(100, 'results');

    expect(storedEvents())->toHaveCount(100);
});

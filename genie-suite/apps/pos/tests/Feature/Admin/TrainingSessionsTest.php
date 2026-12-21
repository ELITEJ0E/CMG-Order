<?php

use App\Domain\Staff\Role;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;
use Tests\Unit\Domain\Sync\SyncCases;

/*
 * The Back Office's read of training (B15, B15r): an outlet's training sessions, newest first, with who trained, on
 * whose approval, at which counter and device, and when. Practice orders stay on the tablet, so nothing of what was rung
 * is here. Sessions are made through sync, as a device sends them.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter, ['name' => 'Counter 1 tablet']);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
});

/**
 * A training session on the test device at the sequence, started by Aisyah with Farid's approval, then ended unless
 * `$end` is false: the session's ID and the next sequence.
 *
 * @return array{session: string, next: int}
 */
function practised(int $sequence, bool $end = true): array
{
    $sessionId = (string) Str::uuid7();
    $commands = [trainingStarted($sequence++, $sessionId, ['staff_id' => test()->farid->id, 'permission' => 'start_training_mode'])];
    if ($end) {
        $commands[] = trainingEnded($sequence++, $sessionId);
    }
    sendCommands(test()->token, $commands)->assertOk()->assertJsonPath('results.*.status', array_fill(0, count($commands), 'accepted'));

    return ['session' => $sessionId, 'next' => $sequence];
}

test('the list: each session\'s document, its device, counter and people by name', function () {
    $first = practised(1);
    $this->travelTo(now()->addHour());
    $second = practised($first['next'], end: false);

    $sessions = admin('GET', "outlets/{$this->outlet->id}/training-sessions")->assertOk()->assertJsonPath('next_cursor', null)->json('training_sessions');

    expect(array_column($sessions, 'id'))->toBe([$second['session'], $first['session']])
        ->and($sessions[1])->toMatchArray([
            'device_id' => $this->device->id,
            'started_by' => $this->aisyah->id,
            'approved_by' => $this->farid->id,
            'ended_by' => $this->aisyah->id,
            'device' => ['id' => $this->device->id, 'name' => 'Counter 1 tablet', 'revoked' => false],
            'counter' => ['id' => $this->counter->id, 'number' => 1, 'name' => 'Counter 1'],
            'started_by_name' => 'Aisyah Rahman',
            'approved_by_name' => 'Farid Hassan',
            'ended_by_name' => 'Aisyah Rahman',
        ])
        // Nothing of what was rung: practice orders stay on the tablet (B15r).
        ->and(array_intersect_key($sessions[1], array_flip(['orders', 'sold', 'open_orders'])))->toBe([])
        ->and($sessions[0])->toMatchArray(['ended_at' => null, 'ended_by' => null, 'ended_by_name' => null])
        ->and(SyncCases::schemaErrors(array_diff_key($sessions[1], array_flip(['device', 'counter', 'started_by_name', 'approved_by_name', 'ended_by_name'])), 'training-session.schema.json'))->toBe([]);
});

test('a session of a device since revoked stays open on the record, and says the device is revoked', function () {
    $session = practised(1, end: false);
    admin('DELETE', "devices/{$this->device->id}")->assertOk();

    expect(admin('GET', "outlets/{$this->outlet->id}/training-sessions")->assertOk()->json('training_sessions.0'))
        ->toMatchArray(['id' => $session['session'], 'ended_at' => null, 'device' => ['id' => $this->device->id, 'name' => 'Counter 1 tablet', 'revoked' => true]]);
});

test('from and to keep the sessions started on those dates, in the outlet\'s time zone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 23:30:00', 'Asia/Kuala_Lumpur'));
    $eighth = practised(1);
    $this->travelTo(CarbonImmutable::parse('2026-12-09 00:30:00', 'Asia/Kuala_Lumpur'));
    $ninth = practised($eighth['next']);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00:00', 'Asia/Kuala_Lumpur'));
    $tenth = practised($ninth['next']);

    $ids = fn (array $query): array => array_column(admin('GET', "outlets/{$this->outlet->id}/training-sessions?".http_build_query($query))->assertOk()->json('training_sessions'), 'id');

    expect($ids(['from' => '2026-12-09']))->toBe([$tenth['session'], $ninth['session']])
        ->and($ids(['to' => '2026-12-09']))->toBe([$ninth['session'], $eighth['session']])
        ->and($ids(['from' => '2026-12-09', 'to' => '2026-12-09']))->toBe([$ninth['session']]);
});

test('limit pages through every session once, newest first; a cursor not given by this list is invalid_cursor', function () {
    $sequence = 1;
    $sessions = [];
    foreach (range(1, 3) as $hour) {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur')->addHours($hour));
        $practice = practised($sequence);
        $sessions[] = $practice['session'];
        $sequence = $practice['next'];
    }

    $read = [];
    $cursor = null;
    do {
        $page = admin('GET', "outlets/{$this->outlet->id}/training-sessions?".http_build_query(array_filter(['limit' => 2, 'cursor' => $cursor])))->assertOk()->json();
        array_push($read, ...array_column($page['training_sessions'], 'id'));
        $cursor = $page['next_cursor'];
    } while ($cursor !== null);

    expect($read)->toBe(array_reverse($sessions));
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/training-sessions?cursor=nonsense"), 422, 'invalid_cursor');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/training-sessions?limit=101"), 422, 'validation_failed');
});

test('another Tenant\'s outlet is not found, and another outlet or Tenant reads none of the sessions', function () {
    practised(1);
    $klcc = outlet(3, ['code' => 'KLCC']);
    $kopiLane = outlet(4);

    assertProblem(admin('GET', "outlets/{$this->outlet->id}/training-sessions", tenantId: 4), 404, 'not_found');
    expect(admin('GET', "outlets/{$klcc->id}/training-sessions")->assertOk()->json('training_sessions'))->toBe([])
        ->and(admin('GET', "outlets/{$kopiLane->id}/training-sessions", tenantId: 4)->assertOk()->json('training_sessions'))->toBe([]);
});

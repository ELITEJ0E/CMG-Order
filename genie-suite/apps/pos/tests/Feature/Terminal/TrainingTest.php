<?php

use App\Domain\Order\OrderDocument;
use App\Domain\Staff\Role;
use App\Models\Change;
use App\Models\Device;
use App\Models\Item;
use App\Models\Order;
use App\Models\TrainingSession;
use App\Sync\OrderStore;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Training mode through sync (B15, B15r): a device's training session, on the outlet's feed for every device, and the
 * mode it puts the device in, which touches nothing real. Practice orders stay on the tablet: the server refuses any
 * `OrderOpened` naming a session. The reducers' rules are the shared cases (resources/contracts/sync/cases/training.json
 * and training-mode.json). Wedges are RM11.80.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp'])]);
    $this->cdp = fakeCdp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    $this->counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [$this->device, $this->token] = pairedDevice($this->counter);
    [$this->device2, $this->token2] = pairedDevice($this->counter2, ['name' => 'Counter 2 tablet']);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $this->t3 = floorTable($this->outlet, 'T3');
    $this->t4 = floorTable($this->outlet, 'T4');
});

/** The device (the test device unless another token is given) into training mode, started by Farid at the sequence: the session's ID. */
function trainingOn(int $sequence = 1, ?string $token = null): string
{
    $sessionId = (string) Str::uuid7();
    trainingAccepted([[...trainingStarted($sequence, $sessionId), 'staff_id' => test()->farid->id]], $token);

    return $sessionId;
}

/** Sends the commands from the device (the test device unless another token is given), each accepted. */
function trainingAccepted(array $commands, ?string $token = null): TestResponse
{
    return sendCommands($token ?? test()->token, $commands)->assertOk()->assertJsonPath('results.*.status', array_fill(0, count($commands), 'accepted'));
}

/** The one command sent from the device, refused: its code. */
function trainingRefused(array $command, ?string $token = null): string
{
    $response = sendCommands($token ?? test()->token, [$command])->assertOk();
    expect(statuses($response))->toBe(['rejected']);

    return $response->json('results.0.code');
}

/** The feed's changes for the device after the cursor: `[type, id]` each. */
function trainingFeed(string $token, string $cursor): array
{
    return array_map(fn (array $change) => [$change['type'], $change['id']], readChanges($token, $cursor)->assertOk()->json('changes'));
}

test('a cashier starts training with a manager\'s approval: the session and the device\'s mode, on the outlet\'s feed for every device; ended, the mode is cleared', function () {
    $cursor = readChanges($this->token)->json('next_cursor');
    $cursor2 = readChanges($this->token2)->json('next_cursor');
    $sessionId = (string) Str::uuid7();

    trainingAccepted([trainingStarted(1, $sessionId, ['staff_id' => $this->farid->id, 'permission' => 'start_training_mode'])]);

    $session = CurrentTenant::run(3, fn () => TrainingSession::query()->sole());
    expect([$session->id, $session->started_by, $session->approved_by, $session->flagged, $session->ended_at])->toBe([$sessionId, $this->aisyah->id, $this->farid->id, false, null])
        ->and($session->document['device_id'])->toBe($this->device->id)
        ->and(CurrentTenant::run(3, fn () => Device::query()->findOrFail($this->device->id)->training_session_id))->toBe($sessionId)
        ->and(trainingFeed($this->token, $cursor))->toBe([['training_session', $sessionId]])
        ->and(trainingFeed($this->token2, $cursor2))->toBe([['training_session', $sessionId]]);

    $started = readChanges($this->token2, $cursor2)->json('next_cursor');
    trainingAccepted([trainingEnded(2, $sessionId)]);

    $session->refresh();
    $ended = readChanges($this->token2, $started)->assertOk()->json('changes');
    expect([$session->ended_by, $session->revision])->toBe([$this->aisyah->id, 2])
        ->and(CurrentTenant::run(3, fn () => Device::query()->findOrFail($this->device->id)->training_session_id))->toBeNull()
        ->and(array_map(fn (array $change) => [$change['type'], $change['id'], $change['document']['ended_by']], $ended))->toBe([['training_session', $sessionId, $this->aisyah->id]]);
});

test('a cashier starts training without a manager: applied, flagged approval_missing', function () {
    trainingAccepted([trainingStarted(1)]);

    $session = CurrentTenant::run(3, fn () => TrainingSession::query()->sole());
    expect($session->flagged)->toBeTrue()
        ->and($session->approved_by)->toBeNull()
        ->and($session->document['flags'][0]['code'])->toBe('approval_missing');
});

test('an OrderOpened naming a training session is training_mode, from the device in it and from one not in training: no order, no change, the sequence taken', function () {
    $sessionId = trainingOn();
    $cursor = readChanges($this->token)->json('next_cursor');
    [$mine, $theirs] = [(string) Str::uuid7(), (string) Str::uuid7()];

    expect(trainingRefused(openWith(2, $mine, [soldLine($this->wedges)], 1, trainingSessionId: $sessionId)[0]))->toBe('training_mode')
        ->and(trainingRefused(openWith(1, $theirs, [soldLine($this->wedges)], 1, trainingSessionId: $sessionId)[0], $this->token2))->toBe('training_mode')
        ->and(CurrentTenant::run(3, fn () => Order::query()->count()))->toBe(0)
        ->and(Change::query()->withoutGlobalScopes()->where('record_type', 'order')->count())->toBe(0)
        ->and(readChanges($this->token, $cursor)->assertOk()->json('changes'))->toBe([])
        ->and(CurrentTenant::run(3, fn () => Device::query()->whereKey([$this->device->id, $this->device2->id])->orderBy('name')->pluck('last_sequence', 'id')->all()))
        ->toEqual([$this->device->id => 2, $this->device2->id => 1]);

    // A later command on the practice order names one the server never stored.
    expect(trainingRefused(envelope(3, 'OrderHeld', ['order_id' => $mine])))->toBe('order_not_found');
});

test('every device\'s snapshot holds the outlet\'s open training sessions, no ended one; the training device touches no real order, drawer or business day, but clocks in', function () {
    $real = (string) Str::uuid7();
    trainingAccepted(openWith(1, $real, [soldLine($this->wedges)], 1), $this->token2);
    $ended = trainingOn(3, $this->token2);
    trainingAccepted([trainingEnded(4, $ended)], $this->token2);
    $sessionId = trainingOn();

    foreach ([$this->token, $this->token2] as $token) {
        $snapshot = collect(readChanges($token)->assertOk()->json('changes'));
        expect($snapshot->where('type', 'training_session')->pluck('id')->all())->toBe([$sessionId])
            ->and($snapshot->where('type', 'order')->pluck('id')->all())->toBe([$real]);
    }

    expect(trainingRefused(envelope(2, 'OrderHeld', ['order_id' => $real])))->toBe('training_mode')
        ->and(trainingRefused(openWith(3, (string) Str::uuid7(), [soldLine($this->wedges)], 2)[0]))->toBe('training_mode')
        ->and(trainingRefused([...envelope(4, 'DrawerOpened', ['drawer_session_id' => (string) Str::uuid7(), 'opening_float' => 20000]), 'staff_id' => $this->farid->id]))->toBe('training_mode')
        ->and(trainingRefused([...envelope(5, 'BusinessDayOpened', ['business_date' => '2026-12-11']), 'staff_id' => $this->farid->id]))->toBe('training_mode');

    trainingAccepted([envelope(6, 'StaffClockedIn', ['clock_entry_id' => (string) Str::uuid7()])]);
});

test('the member lookup and sign-up are training_mode from a device in training', function () {
    trainingOn();

    assertProblem(terminal('GET', 'members/lookup?phone='.urlencode('+60123456789'), $this->token), 409, 'training_mode');
    assertProblem(terminal('POST', 'members', $this->token, ['phone' => '012-345 6789', 'staff_id' => $this->aisyah->id]), 409, 'training_mode');
    expect($this->cdp->calls())->toBe([]);
});

test('from the training device the floor, 86, a table\'s lease and the close are training_mode; from another device they pass', function () {
    trainingOn();
    $catalog = terminal('GET', 'catalog', $this->token2)->assertOk()->json();
    $area = $catalog['areas'][0];
    $floor = ['staff_id' => $this->farid->id, 'approval' => null, 'floor_version' => $catalog['floor_version'], 'areas' => [
        [...$area, 'tables' => array_values(array_filter($area['tables'], fn (array $table) => $table['id'] !== $this->t4->id))],
    ]];
    $close = fn (string $token) => terminal('POST', 'business-days/2026-12-10/close', $token, ['staff_id' => $this->farid->id, 'reason' => 'Drawer counted tomorrow'], ['Idempotency-Key' => (string) Str::uuid7()]);

    assertProblem(terminal('PUT', 'floor', $this->token, $floor), 409, 'training_mode');
    assertProblem(terminal('PUT', "availability/{$this->wedges->id}", $this->token, ['staff_id' => $this->farid->id, 'pos' => false]), 409, 'training_mode');
    assertProblem(terminal('PUT', "tables/{$this->t3->id}/lease", $this->token, ['staff_id' => $this->aisyah->id]), 409, 'training_mode');
    assertProblem($close($this->token), 409, 'training_mode');

    terminal('PUT', 'floor', $this->token2, $floor)->assertOk();
    terminal('PUT', "availability/{$this->wedges->id}", $this->token2, ['staff_id' => $this->farid->id, 'pos' => false])->assertOk();
    terminal('PUT', "tables/{$this->t3->id}/lease", $this->token2, ['staff_id' => $this->aisyah->id])->assertOk();
    $close($this->token2)->assertCreated();
});

test('the store keeps no order with a training session: a tripwire behind the reducer\'s refusal', function () {
    $orderId = (string) Str::uuid7();
    trainingAccepted(openWith(1, $orderId, [soldLine($this->wedges)]));
    $document = CurrentTenant::run(3, fn () => Order::query()->findOrFail($orderId)->document);
    $practice = OrderDocument::fromArray([...$document, 'id' => (string) Str::uuid7(), 'training_session_id' => (string) Str::uuid7()]);

    expect(fn () => app(OrderStore::class)->save($practice, null, 3, 99))->toThrow(LogicException::class, 'practice orders stay on the tablet')
        ->and(CurrentTenant::run(3, fn () => Order::query()->pluck('id')->all()))->toBe([$orderId]);
});

<?php

use App\Devices\Pairing;
use App\Models\Change;
use App\Models\Counter;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderFlag;
use App\Models\OrderLine;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;

/*
 * Sync (ADR-050): POST /sync/commands takes a device's commands in sequence order, each applied with the shared
 * reducer (its rules are the cases in resources/contracts/sync/cases); GET /sync/changes is the outlet's change feed.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides'], ['code' => 'BURGERS', 'name' => 'Burgers']],
        'modifier_groups' => [[
            'code' => 'MOD-002', 'name' => 'Extra Protein', 'full_name' => 'Extra Protein', 'min' => 0, 'max' => 1, 'slot' => 2,
            'options' => [['code' => 'MOD-002-01', 'name' => 'Add Beef Patty', 'price' => 590]],
        ]],
        'items' => [
            ['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180],
            ['code' => 'BUR-001', 'category' => 'BURGERS', 'name' => 'Classic Beef Burger', 'price' => 1720, 'modifier_groups' => [['group' => 'MOD-002']]],
        ],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->burger = CurrentTenant::run(3, fn () => Item::query()->with('modifierGroupLinks.modifierGroup.options')->where('code', 'BUR-001')->sole());
});

test('a batch is applied in order, each command on its own, and the order kept as the reducer answered it', function () {
    $orderId = (string) Str::uuid7();
    $line = soldLine($this->wedges, 2);

    $response = sendCommands($this->token, openWith(1, $orderId, [$line]))->assertOk();

    expect(statuses($response))->toBe(['accepted', 'accepted'])
        ->and($response->json('results.0'))->toBe(['command_id' => $response->json('results.0.command_id'), 'sequence' => 1, 'status' => 'accepted', 'code' => null, 'message' => null])
        ->and($response->json('next_sequence'))->toBe(3);

    CurrentTenant::run(3, function () use ($orderId, $line) {
        $order = Order::query()->findOrFail($orderId);

        expect($order->only('display_number', 'number', 'gross', 'tax', 'total', 'revision', 'flagged'))
            ->toBe(['display_number' => 'T1-0421', 'number' => 421, 'gross' => 2360, 'tax' => 142, 'total' => 2502, 'revision' => 2, 'flagged' => false])
            ->and($order->status->value)->toBe('open')
            ->and($order->device_id)->toBe($this->device->id)
            ->and($order->document['lines'][0])->toMatchArray(['id' => $line['line_id'], 'quantity' => 2, 'unit_price' => 1180])
            ->and($order->document['server_bill'])->toBe($order->document['bill'])
            ->and(OrderLine::query()->where('order_id', $orderId)->sole()->only('id', 'item_code', 'quantity', 'unit_price'))
            ->toBe(['id' => $line['line_id'], 'item_code' => 'SID-003', 'quantity' => 2, 'unit_price' => 1180])
            ->and(DeviceCommand::query()->orderBy('sequence')->pluck('status')->map->value->all())->toBe(['accepted', 'accepted'])
            ->and(Device::query()->findOrFail($this->device->id)->last_sequence)->toBe(2)
            ->and(Change::query()->orderBy('number')->pluck('number')->all())->toBe([1, 2]);
    });
});

test('a command sent again is answered as the first time and applied once', function () {
    $orderId = (string) Str::uuid7();
    $batch = [...openWith(1, $orderId, [soldLine($this->wedges)]), envelope(3, 'OrderResumed', ['order_id' => $orderId])];
    sendCommands($this->token, $batch)->assertOk();

    $again = sendCommands($this->token, $batch)->assertOk();

    expect(statuses($again))->toBe(['duplicate', 'duplicate', 'duplicate'])
        ->and($again->json('results.*.original_status'))->toBe(['accepted', 'accepted', 'rejected'])
        ->and($again->json('results.2.code'))->toBe('illegal_transition')
        ->and($again->json('next_sequence'))->toBe(4)
        ->and(CurrentTenant::run(3, fn () => [Change::query()->count(), Order::query()->sole()->revision]))->toBe([2, 2]);
});

test('a sequence number another command used is a sequence_conflict, and nothing is applied', function () {
    sendCommands($this->token, [envelope(1, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 421])]);

    $response = sendCommands($this->token, [envelope(1, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 422])])->assertOk();

    expect(statuses($response))->toBe(['sequence_conflict'])
        ->and($response->json('results.0.code'))->toBe('sequence_conflict')
        ->and($response->json('next_sequence'))->toBe(2)
        ->and(CurrentTenant::run(3, fn () => Order::query()->count()))->toBe(1);
});

test('a gap stops the batch, and what came before it stays applied', function () {
    $orderId = (string) Str::uuid7();
    [$open] = openWith(1, $orderId, []);

    $response = sendCommands($this->token, [
        $open,
        envelope(3, 'OrderHeld', ['order_id' => $orderId]),
        envelope(4, 'OrderResumed', ['order_id' => $orderId]),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted', 'sequence_gap'])
        ->and($response->json('results.1.sequence'))->toBe(3)
        ->and($response->json('next_sequence'))->toBe(2)
        ->and(CurrentTenant::run(3, fn () => Order::query()->sole()->status->value))->toBe('open');
});

test('a rejected command uses its sequence number, keeps its code, and the next is taken', function () {
    $orderId = (string) Str::uuid7();

    $response = sendCommands($this->token, [
        envelope(1, 'OrderHeld', ['order_id' => $orderId]),
        ...openWith(2, $orderId, [soldLine($this->wedges, 0)]),
    ])->assertOk();

    expect(statuses($response))->toBe(['rejected', 'accepted', 'rejected'])
        ->and($response->json('results.0.code'))->toBe('order_not_found')
        ->and($response->json('results.2'))->toMatchArray(['code' => 'invalid_command', 'problems' => ['payload.lines.0.quantity' => 'must be an integer from 1 to 999']])
        ->and($response->json('next_sequence'))->toBe(4);

    CurrentTenant::run(3, function () use ($orderId) {
        $rejected = DeviceCommand::query()->where('sequence', 3)->sole();

        expect($rejected->only('type', 'code', 'order_id', 'problems'))
            ->toBe(['type' => 'LinesAdded', 'code' => 'invalid_command', 'order_id' => $orderId, 'problems' => ['payload.lines.0.quantity' => 'must be an integer from 1 to 999']])
            ->and($rejected->envelope['payload']['lines'][0]['quantity'])->toBe(0)
            ->and(Order::query()->sole()->revision)->toBe(1);
    });
});

test('a command ID another command has is command_id_conflict, and uses no sequence number', function () {
    [, $otherToken] = pairedDevice(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]), ['name' => 'Counter 2 tablet']);
    $taken = envelope(1, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 1]);
    sendCommands($otherToken, [$taken])->assertOk();

    $response = sendCommands($this->token, [[...$taken, 'payload' => ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 421]]])->assertOk();

    expect(statuses($response))->toBe(['rejected'])
        ->and($response->json('results.0.code'))->toBe('command_id_conflict')
        ->and($response->json('next_sequence'))->toBe(1);
});

test('another outlet\'s order is not found, as one that does not exist', function () {
    $airport = outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2']);
    [, $airportToken] = pairedDevice(counter($airport));
    CurrentTenant::run(3, fn () => $this->aisyah->assignOutlets([$this->outlet->id, $airport->id]));
    $orderId = (string) Str::uuid7();
    sendCommands($airportToken, openWith(1, $orderId, [soldLine($this->wedges)]))->assertOk();

    $response = sendCommands($this->token, [envelope(1, 'OrderCancelled', ['order_id' => $orderId, 'reason' => 'Duplicate order'])]);

    expect($response->json('results.0.code'))->toBe('order_not_found')
        ->and(CurrentTenant::run(3, fn () => Order::query()->sole()->status->value))->toBe('open');
});

test('another Tenant\'s order is not found, and its ID cannot be opened again', function () {
    $kopiLane = outlet(4, ['code' => 'KL1', 'name' => 'Kopi Lane Bangsar']);
    [, $kopiToken] = pairedDevice(counter($kopiLane));
    $barista = staffMember($kopiLane, ['code' => 'KL-0001']);
    $orderId = (string) Str::uuid7();
    sendCommands($kopiToken, [[...envelope(1, 'OrderOpened', ['order_id' => $orderId, 'type' => 'takeaway', 'number' => 1]), 'staff_id' => $barista->id]])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    $response = sendCommands($this->token, [
        envelope(1, 'OrderNoteSet', ['order_id' => $orderId, 'note' => 'Mine now']),
        envelope(2, 'OrderOpened', ['order_id' => $orderId, 'type' => 'takeaway', 'number' => 421]),
    ]);

    expect($response->json('results.*.code'))->toBe(['order_not_found', 'order_exists'])
        ->and(readChanges($this->token)->json('changes.*.type'))->toBe(['business_day'])
        ->and(CurrentTenant::run(4, fn () => Order::query()->sole()->note))->toBe('');
});

test('a batch is 1 to 100 commands, ascending, with distinct IDs', function (Closure $commands, string $field) {
    assertProblem(sendCommands($this->token, $commands()), 422, 'validation_failed')->assertJsonValidationErrors([$field]);
    expect(CurrentTenant::run(3, fn () => DeviceCommand::query()->count()))->toBe(0);
})->with([
    'none' => [fn () => [], 'commands'],
    '101' => [fn () => array_map(fn (int $sequence) => envelope($sequence, 'OrderHeld', ['order_id' => (string) Str::uuid7()]), range(1, 101)), 'commands'],
    'out of order' => [fn () => [envelope(2, 'OrderHeld', ['order_id' => (string) Str::uuid7()]), envelope(1, 'OrderHeld', ['order_id' => (string) Str::uuid7()])], 'commands.1.sequence'],
    'one ID twice' => [fn () => [envelope(1, 'OrderHeld', ['order_id' => (string) Str::uuid7()], commandId: $id = (string) Str::uuid7()), envelope(2, 'OrderHeld', ['order_id' => (string) Str::uuid7()], commandId: $id)], 'commands.0.command_id'],
    'no command ID' => [fn () => [['sequence' => 1]], 'commands.0.command_id'],
]);

test('commands need a device, and no Idempotency-Key', function () {
    assertProblem(sendCommands('posd_wrong', [envelope(1, 'OrderHeld', ['order_id' => (string) Str::uuid7()])]), 401, 'invalid_device_token');

    sendCommands($this->token, [envelope(1, 'OrderHeld', ['order_id' => (string) Str::uuid7()])])->assertOk();
});

test('a stale price, a bill that differs and a duplicate number are applied and flagged', function () {
    $first = (string) Str::uuid7();
    $second = (string) Str::uuid7();
    sendCommands($this->token, openWith(1, $first, [soldLine($this->wedges)]));

    $response = sendCommands($this->token, openWith(3, $second, [soldLine($this->wedges, price: 1100)], number: 421, bill: takeawayBill(1000)))->assertOk();

    expect(statuses($response))->toBe(['accepted', 'accepted']);

    CurrentTenant::run(3, function () use ($first, $second) {
        $order = Order::query()->findOrFail($second);

        expect(OrderFlag::query()->where('order_id', $second)->orderBy('id')->get()->map(fn (OrderFlag $flag) => $flag->code->value)->all())
            ->toBe(['number_duplicate', 'price_differs', 'bill_differs'])
            ->and(OrderFlag::query()->where('code', 'number_duplicate')->sole()->detail)->toBe(['number' => 421, 'order_id' => $first])
            ->and($order->flagged)->toBeTrue()
            ->and($order->only('gross', 'total'))->toBe(['gross' => 1000, 'total' => 1060])
            ->and($order->document['server_bill'])->toEqual(takeawayBill(1100))
            ->and($order->document['lines'][0]['item_price'])->toBe(1100)
            ->and(Order::query()->findOrFail($first)->flagged)->toBeFalse();
    });
});

test('an option the catalogue holds now is checked: price and rules', function () {
    $patty = $this->burger->modifierGroupLinks[0]->modifierGroup->options[0];
    $option = ['group_id' => $patty->modifier_group_id, 'option_id' => $patty->id, 'name' => 'Add Beef Patty', 'price' => 500, 'quantity' => 2];

    sendCommands($this->token, openWith(1, $orderId = (string) Str::uuid7(), [soldLine($this->burger, options: [$option])], bill: takeawayBill(2720)))->assertOk();

    expect(CurrentTenant::run(3, fn () => OrderFlag::query()->orderBy('id')->get()->map(fn (OrderFlag $flag) => [$flag->code->value, $flag->detail['option_id'] ?? null])->all()))
        ->toBe([['price_differs', $patty->id], ['options_invalid', null]]);
});

test('a deactivated staff member\'s command is applied and flagged; an unknown one is refused', function () {
    $hafiz = staffMember($this->outlet, ['code' => 'HH-0150', 'name' => 'Hafiz', 'short_name' => 'Hafiz']);
    CurrentTenant::run(3, fn () => $hafiz->forceFill(['active' => false])->save());

    $response = sendCommands($this->token, [
        [...envelope(1, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 421]), 'staff_id' => $hafiz->id],
        [...envelope(2, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 422]), 'staff_id' => (string) Str::uuid()],
    ]);

    expect(statuses($response))->toBe(['accepted', 'rejected'])
        ->and($response->json('results.1.code'))->toBe('staff_not_found')
        ->and(CurrentTenant::run(3, fn () => OrderFlag::query()->sole()->code->value))->toBe('staff_inactive');
});

test('a device starts from a snapshot of the outlet\'s open business day and its open and held orders, then reads the changes after it', function () {
    $open = (string) Str::uuid7();
    $held = (string) Str::uuid7();
    $cancelled = (string) Str::uuid7();
    sendCommands($this->token, [
        ...openWith(1, $open, [soldLine($this->wedges)]),
        ...openWith(3, $held, [soldLine($this->wedges)], 422),
        envelope(5, 'OrderHeld', ['order_id' => $held]),
        ...openWith(6, $cancelled, [soldLine($this->wedges)], 423),
        envelope(8, 'OrderCancelled', ['order_id' => $cancelled, 'reason' => 'Customer changed mind']),
    ])->assertOk();

    $snapshot = readChanges($this->token)->assertOk();

    expect($snapshot->json('snapshot'))->toBeTrue()
        ->and($snapshot->json('has_more'))->toBeFalse()
        ->and($snapshot->json('changes.*.type'))->toBe(['business_day', 'order', 'order'])
        ->and($snapshot->json('changes.0.document'))->toMatchArray(['business_date' => businessToday(), 'status' => 'open'])
        ->and(array_slice($snapshot->json('changes.*.id'), 1))->toEqualCanonicalizing([$open, $held])
        ->and(collect($snapshot->json('changes'))->firstWhere('id', $held)['document'])
        ->toBe(CurrentTenant::run(3, fn () => Order::query()->findOrFail($held)->document));

    sendCommands($this->token, [envelope(9, 'OrderResumed', ['order_id' => $held])])->assertOk();
    $changes = readChanges($this->token, $snapshot->json('next_cursor'))->assertOk();

    expect($changes->json('snapshot'))->toBeFalse()
        ->and($changes->json('changes'))->toHaveCount(1)
        ->and($changes->json('changes.0.document'))->toMatchArray(['id' => $held, 'status' => 'open', 'revision' => 4]);

    $after = readChanges($this->token, $changes->json('next_cursor'))->assertOk();

    expect($after->json('changes'))->toBe([])
        ->and($after->json('next_cursor'))->toBe($changes->json('next_cursor'))
        ->and($after->json('has_more'))->toBeFalse();
});

test('the feed pages', function () {
    $cursor = readChanges($this->token)->json('next_cursor');
    $orderId = (string) Str::uuid7();
    sendCommands($this->token, [...openWith(1, $orderId, [soldLine($this->wedges)]), envelope(3, 'OrderNoteSet', ['order_id' => $orderId, 'note' => 'No ice'])]);

    $page = readChanges($this->token, $cursor, 2)->assertOk();
    $next = readChanges($this->token, $page->json('next_cursor'), 2)->assertOk();

    expect($page->json('changes.*.document.revision'))->toBe([1, 2])
        ->and($page->json('has_more'))->toBeTrue()
        ->and($next->json('changes.*.document.revision'))->toBe([3])
        ->and($next->json('has_more'))->toBeFalse();
});

test('two devices of an outlet see each other\'s orders; another outlet\'s never', function () {
    [, $secondToken] = pairedDevice(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]), ['name' => 'Counter 2 tablet']);
    [, $airportToken] = pairedDevice(counter(outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2'])));
    $cursor = readChanges($secondToken)->json('next_cursor');
    $airportCursor = readChanges($airportToken)->json('next_cursor');

    sendCommands($this->token, openWith(1, $orderId = (string) Str::uuid7(), [soldLine($this->wedges)]));
    sendCommands($secondToken, openWith(1, $theirs = (string) Str::uuid7(), [soldLine($this->wedges)]));

    expect(readChanges($secondToken, $cursor)->json('changes.*.id'))->toBe([$orderId, $orderId, $theirs, $theirs])
        ->and(collect(readChanges($this->token)->json('changes'))->where('type', 'order')->pluck('document.display_number')->all())->toEqualCanonicalizing(['T1-0421', 'T2-0421'])
        ->and(readChanges($airportToken, $airportCursor)->json('changes'))->toBe([])
        ->and(readChanges($airportToken)->json('changes'))->toBe([]);
});

test('a cursor of another outlet or none of the feed\'s is invalid_cursor', function (Closure $cursor) {
    assertProblem(readChanges($this->token, $cursor()), 422, 'invalid_cursor');
})->with([
    'another outlet\'s' => [fn () => readChanges(pairedDevice(counter(outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2'])))[1])->json('next_cursor')],
    'garbage' => [fn () => 'not-a-cursor'],
]);

test('a cursor whose changes were pruned is cursor_expired, and the device starts again from a snapshot', function () {
    $cursor = readChanges($this->token)->json('next_cursor');
    sendCommands($this->token, openWith(1, (string) Str::uuid7(), [soldLine($this->wedges)]));

    $this->travel(Change::KEEP_DAYS + 1)->days();
    $this->artisan('model:prune', ['--model' => [Change::class]])->assertSuccessful();
    sendCommands($this->token, [envelope(3, 'OrderOpened', ['order_id' => (string) Str::uuid7(), 'type' => 'takeaway', 'number' => 422])]);

    assertProblem(readChanges($this->token, $cursor), 410, 'cursor_expired');
    // Both open orders, and both days: the first still open, the second opened by the order filed under it.
    expect(readChanges($this->token)->json('changes.*.type'))->toBe(['business_day', 'business_day', 'order', 'order']);
});

test('a cursor past the feed\'s head (a server restored from a backup) is cursor_expired too', function () {
    assertProblem(readChanges($this->token, rtrim(strtr(base64_encode("v1:{$this->outlet->id}:99"), '+/', '-_'), '=')), 410, 'cursor_expired');
});

test('a command keeps its strings as sent: empty and untrimmed', function () {
    $line = [...soldLine($this->wedges), 'note' => ' no salt '];
    sendCommands($this->token, [...openWith(1, $orderId = (string) Str::uuid7(), [$line]), envelope(3, 'OrderNoteSet', ['order_id' => $orderId, 'note' => ''])])
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted']);

    expect(CurrentTenant::run(3, fn () => Order::query()->sole()->document['lines'][0]['note']))->toBe(' no salt ');
});

test('every answer carries the catalogue\'s version, which changes when the catalogue does', function () {
    $version = terminal('GET', 'catalog', $this->token)->json('version');
    $cursor = readChanges($this->token)->assertJsonPath('catalog_version', $version)->json('next_cursor');

    CurrentTenant::run(3, fn () => $this->wedges->forceFill(['price' => 1200])->save());

    expect(readChanges($this->token, $cursor)->json('catalog_version'))
        ->not->toBe($version)
        ->toBe(terminal('GET', 'catalog', $this->token)->json('version'));
});

test('a device learns its counter\'s last order number and its own last sequence, and a device paired anew carries on', function () {
    sendCommands($this->token, [
        ...openWith(1, (string) Str::uuid7(), [soldLine($this->wedges)], 421),
        ...openWith(3, (string) Str::uuid7(), [soldLine($this->wedges)], 422),
    ]);

    terminal('GET', 'device', $this->token)
        ->assertJsonPath('counter.last_order_number', 422)
        ->assertJsonPath('device.last_sequence', 4);

    CurrentTenant::run(3, fn () => Device::query()->findOrFail($this->device->id)->revoke());
    $code = CurrentTenant::run(3, fn () => app(Pairing::class)->issue(Counter::query()->findOrFail($this->counter->id))->code);

    pair($code)->assertCreated()
        ->assertJsonPath('counter.last_order_number', 422)
        ->assertJsonPath('device.last_sequence', 0);
});

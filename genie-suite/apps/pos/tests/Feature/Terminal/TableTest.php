<?php

use App\Domain\Staff\Role;
use App\Models\DeviceCommand;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderLine;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;

/*
 * Tables and dine-in through sync (B9): a table seated, sent to the kitchen in rounds, a sent line voided, paid and
 * cleared; a takeaway seated and moved; two devices seating one table offline; two tables merged. The reducer's rules
 * are the shared cases (resources/contracts/sync/cases: tables, rounds, merge).
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    $this->counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [$this->device, $this->token] = pairedDevice($this->counter);
    [$this->device2, $this->token2] = pairedDevice($this->counter2, ['name' => 'Counter 2 tablet']);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides'], ['code' => 'PASTA', 'name' => 'Pasta']],
        'items' => [
            ['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180],
            ['code' => 'PAS-001', 'category' => 'PASTA', 'name' => 'Aglio Olio', 'price' => 2470],
        ],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->aglio = CurrentTenant::run(3, fn () => Item::query()->where('code', 'PAS-001')->sole());
    $this->t3 = floorTable($this->outlet, 'T3');
    $this->t4 = floorTable($this->outlet, 'T4');
});

/** A line as sold, with its ID. */
function tableLine(Item $item, int $quantity = 1): array
{
    return ['line_id' => (string) Str::uuid7(), ...soldLine($item, $quantity)];
}

function orderRecord(string $id): Order
{
    return CurrentTenant::run(3, fn () => Order::query()->findOrFail($id));
}

test('a table is seated, sent in a round, a sent line voided by a manager, paid, and leaves the floor', function () {
    $orderId = (string) Str::uuid7();
    $wedges = tableLine($this->wedges, 2);
    $aglio = tableLine($this->aglio);
    $roundId = (string) Str::uuid7();

    sendCommands($this->token, [
        ...dineInWith(1, $orderId, $this->t3->id, [$wedges, $aglio]),
        envelope(3, 'RoundSent', ['order_id' => $orderId, 'round_id' => $roundId, 'line_ids' => [$wedges['line_id'], $aglio['line_id']]]),
        envelope(4, 'BillPrinted', ['order_id' => $orderId]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted', 'accepted']);

    $order = orderRecord($orderId);
    expect([$order->table_id, $order->guests, $order->seated_at?->toJSON(), $order->bill_printed_by])->toBe([$this->t3->id, 4, $order->opened_at->toJSON(), $this->aisyah->id])
        ->and($order->document['rounds'])->toHaveCount(1)
        ->and(CurrentTenant::run(3, fn () => OrderLine::query()->where('order_id', $orderId)->pluck('round_id')->unique()->all()))->toBe([$roundId]);

    // The aglio olio goes back: voided with Farid's PIN; the bill drops it, and the table is seated again.
    $bill = dineInBill(2360);
    sendCommands($this->token, [
        envelope(5, 'LineVoided', ['order_id' => $orderId, 'line_id' => $aglio['line_id'], 'reason' => 'Customer changed mind', 'bill' => $bill], approval: ['staff_id' => $this->farid->id, 'permission' => 'void_sent_line']),
        paymentTaken(6, $orderId, 'card', $bill['total']),
        envelope(7, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted']);

    $order = orderRecord($orderId);
    $voided = CurrentTenant::run(3, fn () => OrderLine::query()->where(['order_id' => $orderId, 'id' => $aglio['line_id']])->sole());
    expect([$order->status->value, $order->total, $order->flagged, $order->bill_printed_at])->toBe(['completed', $bill['total'], false, null])
        ->and([$voided->status->value, $voided->void_reason])->toBe(['voided', 'Customer changed mind'])
        // The kitchen has the round still (B12a): the paid table stays in the snapshot until the round is collected.
        ->and(readChanges($this->token)->json('changes.*.type'))->toContain('order');

    sendCommands($this->token, [envelope(8, 'RoundStatusSet', ['order_id' => $orderId, 'round_id' => $roundId, 'status' => 'collected'])])
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted']);
    expect(readChanges($this->token)->json('changes.*.type'))->not->toContain('order');

    $checks = terminal('GET', 'business-days/'.businessToday().'/end-of-day', $this->token)->assertOk()->json('checks');
    expect($checks[0])->toMatchArray(['code' => 'orders_cleared', 'passed' => true, 'count' => 0]);
});

test('a takeaway ticket is seated at a table in place, then moved to another', function () {
    $orderId = (string) Str::uuid7();
    $wedges = tableLine($this->wedges);

    sendCommands($this->token, [
        ...openWith(1, $orderId, [$wedges]),
        envelope(3, 'OrderSeated', ['order_id' => $orderId, 'table_id' => $this->t3->id, 'guests' => 4, 'bill' => dineInBill(1180)]),
        envelope(4, 'OrderMoved', ['order_id' => $orderId, 'table_id' => $this->t4->id]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted', 'accepted']);

    $order = orderRecord($orderId);
    expect([$order->type->value, $order->number, $order->table_id, $order->guests, $order->total, $order->flagged])
        ->toBe(['dine_in', 421, $this->t4->id, 4, dineInBill(1180)['total'], false]);
});

test('two devices seat one table offline: both orders are kept, the later flagged table_occupied', function () {
    [$first, $second] = [(string) Str::uuid7(), (string) Str::uuid7()];

    sendCommands($this->token, dineInWith(1, $first, $this->t3->id, [tableLine($this->wedges)]))->assertOk();
    sendCommands($this->token2, dineInWith(1, $second, $this->t3->id, [tableLine($this->wedges)], guests: 2, number: 1))
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted', 'accepted']);

    expect(orderRecord($first)->flagged)->toBeFalse()
        ->and(orderRecord($second)->document['flags'])->toEqual([[
            'code' => 'table_occupied',
            'detail' => ['table_id' => $this->t3->id, 'order_id' => $first],
            'command_id' => orderRecord($second)->document['flags'][0]['command_id'],
        ]])
        ->and(collect(readChanges($this->token)->json('changes'))->where('type', 'order')->pluck('id')->sort()->values()->all())->toBe(collect([$first, $second])->sort()->values()->all());
});

test('two tables merge: both orders on the feed, the source closed as merged, its history ending with the merge', function () {
    [$t3Order, $t4Order] = [(string) Str::uuid7(), (string) Str::uuid7()];
    $wedges = tableLine($this->wedges);
    $aglio = tableLine($this->aglio);

    sendCommands($this->token, [
        ...dineInWith(1, $t3Order, $this->t3->id, [$wedges], number: 1),
        envelope(3, 'OrderNoteSet', ['order_id' => $t3Order, 'note' => 'Nut allergy']),
    ])->assertOk();
    sendCommands($this->token2, dineInWith(1, $t4Order, $this->t4->id, [$aglio], guests: 2, number: 1))->assertOk();
    $cursor = readChanges($this->token)->json('next_cursor');

    $merge = envelope(4, 'OrdersMerged', ['order_id' => $t4Order, 'source_order_id' => $t3Order, 'bill' => dineInBill(3650)]);
    sendCommands($this->token, [$merge])->assertOk()->assertJsonPath('results.0.status', 'accepted');

    $changes = readChanges($this->token, $cursor)->json('changes');
    $into = orderRecord($t4Order);
    $from = orderRecord($t3Order);
    expect(array_column($changes, 'id'))->toBe([$t3Order, $t4Order])
        ->and([$from->status->value, $from->merged_into, $from->total, $from->closed_business_date])->toBe(['merged', $t4Order, 0, null])
        ->and(array_column($into->document['lines'], 'id'))->toBe([$aglio['line_id'], $wedges['line_id']])
        ->and([$into->guests, $into->note, $into->total, $into->flagged])->toBe([6, 'Nut allergy', dineInBill(3650)['total'], false])
        ->and(CurrentTenant::run(3, fn () => OrderLine::query()->where('order_id', $t3Order)->count()))->toBe(0)
        ->and(CurrentTenant::run(3, fn () => DeviceCommand::query()->findOrFail($merge['command_id'])->order_id))->toBe($t4Order);

    // Each order's ledger lists the merge, at the revision it made on that order.
    $sourceLedger = terminal('GET', "orders/{$t3Order}", $this->token)->assertOk()->json('ledger');
    $targetLedger = terminal('GET', "orders/{$t4Order}", $this->token)->assertOk()->json('ledger');
    expect(array_column($sourceLedger, 'type'))->toBe(['OrderOpened', 'LinesAdded', 'OrderNoteSet', 'OrdersMerged'])
        ->and(array_column($sourceLedger, 'revision'))->toBe([1, 2, 3, 4])
        ->and(array_column($targetLedger, 'type'))->toBe(['OrderOpened', 'LinesAdded', 'OrdersMerged'])
        ->and(array_column($targetLedger, 'revision'))->toBe([1, 2, 3])
        ->and(terminal('GET', 'orders?status=merged', $this->token)->json('orders'))->sequence(
            fn ($order) => $order->toMatchArray(['id' => $t3Order, 'status' => 'merged', 'table_name' => 'T3', 'total' => 0]),
        );
});

test('a merge with a part-paid table is refused, and changes neither order', function () {
    [$t3Order, $t4Order] = [(string) Str::uuid7(), (string) Str::uuid7()];

    sendCommands($this->token, [
        ...dineInWith(1, $t3Order, $this->t3->id, [tableLine($this->wedges)], number: 1),
        ...dineInWith(3, $t4Order, $this->t4->id, [tableLine($this->aglio)], number: 2),
        paymentTaken(5, $t3Order, 'card', 500),
    ])->assertOk();
    $revisions = [orderRecord($t3Order)->revision, orderRecord($t4Order)->revision];

    sendCommands($this->token, [envelope(6, 'OrdersMerged', ['order_id' => $t4Order, 'source_order_id' => $t3Order, 'bill' => dineInBill(3650)])])
        ->assertOk()
        ->assertJsonPath('results.0.code', 'order_has_payment');

    expect([orderRecord($t3Order)->revision, orderRecord($t4Order)->revision])->toBe($revisions);
});

<?php

use App\Events\FeedAdvanced;
use App\Models\CdpOutboxRow;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderLine;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
 * The kitchen through sync (B12a): a takeaway's round sent with its payment, rounds moved on the Queue from any device,
 * Ready serving the lines, and the snapshot holding every order still in the kitchen. The reducer's rules are the
 * shared cases (resources/contracts/sync/cases/kitchen.json). Hungry House has the CDP, so a sale queues its event.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp'])]);
    $this->cdp = fakeCdp();
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    $this->counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [$this->device, $this->token] = pairedDevice($this->counter);
    [$this->device2, $this->token2] = pairedDevice($this->counter2, ['name' => 'Counter 2 tablet']);
    $this->aisyah = staffMember($this->outlet);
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
});

function kitchenOrder(string $id): Order
{
    return CurrentTenant::run(3, fn () => Order::query()->findOrFail($id));
}

/** @return list<string> the orders in a snapshot of the device's outlet */
function snapshotOrders(string $token): array
{
    return collect(readChanges($token)->json('changes'))->where('type', 'order')->pluck('id')->values()->all();
}

/**
 * A takeaway of two wedges paid by card, its round sent with the payment, and completed, from the sequence on: as T6's
 * Pay sends it.
 *
 * @return array{order: string, round: string, line: string, commands: list<array<string, mixed>>}
 */
function paidTakeaway(int $sequence): array
{
    $orderId = (string) Str::uuid7();
    $roundId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, 2);
    $bill = takeawayBill(2360);

    return ['order' => $orderId, 'round' => $roundId, 'line' => $line['line_id'], 'commands' => [
        ...openWith($sequence, $orderId, [$line]),
        paymentTaken($sequence + 2, $orderId, 'card', $bill['total']),
        roundSent($sequence + 3, $orderId, [$line['line_id']], $roundId),
        envelope($sequence + 4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ]];
}

test('a paid takeaway stays in the snapshot while the kitchen makes it, and leaves once collected', function () {
    $sale = paidTakeaway(1);
    expect(statuses(sendCommands($this->token, $sale['commands'])->assertOk()))->toBe(array_fill(0, 5, 'accepted'));

    $order = kitchenOrder($sale['order']);
    expect([$order->status->value, $order->in_kitchen])->toBe(['completed', true])
        ->and($order->document['rounds'][0])->toMatchArray(['id' => $sale['round'], 'status' => 'new', 'status_at' => $order->document['rounds'][0]['sent_at']])
        ->and(snapshotOrders($this->token2))->toBe([$sale['order']]);

    sendCommands($this->token, [
        roundStatusSet(6, $sale['order'], $sale['round'], 'preparing'),
        roundStatusSet(7, $sale['order'], $sale['round'], 'ready'),
    ])->assertOk();
    expect(snapshotOrders($this->token2))->toBe([$sale['order']]);

    sendCommands($this->token, [roundStatusSet(8, $sale['order'], $sale['round'], 'collected')])->assertOk();
    expect(kitchenOrder($sale['order'])->in_kitchen)->toBeFalse()
        ->and(snapshotOrders($this->token2))->toBe([]);

    // The Undo puts it back on the board.
    sendCommands($this->token, [envelope(9, 'RoundUncollected', ['order_id' => $sale['order'], 'round_id' => $sale['round']])])
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted']);
    expect(kitchenOrder($sale['order'])->document['rounds'][0]['status'])->toBe('ready')
        ->and(snapshotOrders($this->token2))->toBe([$sale['order']]);
});

test('Ready serves the round\'s lines, in the order\'s lines and its document; the table\'s other round is left', function () {
    $orderId = (string) Str::uuid7();
    $wedges = ['line_id' => (string) Str::uuid7(), ...soldLine($this->wedges)];
    $aglio = ['line_id' => (string) Str::uuid7(), ...soldLine($this->aglio)];
    [$first, $second] = [(string) Str::uuid7(), (string) Str::uuid7()];

    expect(statuses(sendCommands($this->token, [
        ...dineInWith(1, $orderId, $this->t3->id, [$wedges, $aglio]),
        roundSent(3, $orderId, [$wedges['line_id']], $first),
        roundSent(4, $orderId, [$aglio['line_id']], $second),
        roundStatusSet(5, $orderId, $first, 'ready'),
    ])->assertOk()))->toBe(array_fill(0, 5, 'accepted'));

    $order = kitchenOrder($orderId);
    $lines = CurrentTenant::run(3, fn () => OrderLine::query()->where('order_id', $orderId)->orderBy('position')->get());
    expect($lines->map(fn (OrderLine $line) => [$line->id, $line->status->value])->all())->toBe([[$wedges['line_id'], 'served'], [$aglio['line_id'], 'sent']])
        ->and(array_column($order->document['lines'], 'status'))->toBe(['served', 'sent'])
        ->and(array_column($order->document['rounds'], 'status'))->toBe(['ready', 'new'])
        ->and([$order->status->value, $order->total, $order->in_kitchen])->toBe(['open', dineInBill(3650)['total'], true]);
});

test('another device\'s stale move is accepted and changes nothing', function () {
    $sale = paidTakeaway(1);
    sendCommands($this->token, [...$sale['commands'], roundStatusSet(6, $sale['order'], $sale['round'], 'ready')])->assertOk();
    $before = kitchenOrder($sale['order'])->document;

    // Counter 2 was away and pressed Start on the card it had.
    sendCommands($this->token2, [roundStatusSet(1, $sale['order'], $sale['round'], 'preparing')])
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted']);

    $after = kitchenOrder($sale['order'])->document;
    expect($after['rounds'])->toBe($before['rounds'])
        ->and($after['lines'])->toBe($before['lines'])
        ->and($after['revision'])->toBe($before['revision'] + 1);
});

test('a kitchen move on a completed order queues nothing for the CDP', function () {
    $sale = paidTakeaway(1);
    sendCommands($this->token, $sale['commands'])->assertOk();
    $rows = CdpOutboxRow::query()->withoutGlobalScopes()->count();
    expect($rows)->toBe(1);

    sendCommands($this->token, [
        roundStatusSet(6, $sale['order'], $sale['round'], 'ready'),
        roundStatusSet(7, $sale['order'], $sale['round'], 'collected'),
        envelope(8, 'RoundUncollected', ['order_id' => $sale['order'], 'round_id' => $sale['round']]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted']);

    expect(CdpOutboxRow::query()->withoutGlobalScopes()->count())->toBe($rows);
});

test('a merge keeps the source\'s round statuses; a cancel takes the order out of the kitchen', function () {
    $t4 = floorTable($this->outlet, 'T4');
    [$target, $source] = [(string) Str::uuid7(), (string) Str::uuid7()];
    $wedges = ['line_id' => (string) Str::uuid7(), ...soldLine($this->wedges)];
    $aglio = ['line_id' => (string) Str::uuid7(), ...soldLine($this->aglio)];
    $round = (string) Str::uuid7();

    sendCommands($this->token, [
        ...dineInWith(1, $target, $this->t3->id, [$wedges], number: 1),
        ...dineInWith(3, $source, $t4->id, [$aglio], number: 2),
        roundSent(5, $source, [$aglio['line_id']], $round),
        roundStatusSet(6, $source, $round, 'ready'),
        envelope(7, 'OrdersMerged', ['order_id' => $target, 'source_order_id' => $source, 'bill' => dineInBill(3650)]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 7, 'accepted'));

    $merged = kitchenOrder($target);
    expect($merged->document['rounds'])->toHaveCount(1)
        ->and($merged->document['rounds'][0])->toMatchArray(['id' => $round, 'status' => 'ready'])
        ->and(array_column($merged->document['lines'], 'status'))->toBe(['unsent', 'served'])
        ->and($merged->in_kitchen)->toBeTrue()
        ->and(kitchenOrder($source)->in_kitchen)->toBeFalse();

    // Cancelled with its round still on the board (flagged sent_lines_cancelled): off the board, and refused moves.
    sendCommands($this->token, [envelope(8, 'OrderCancelled', ['order_id' => $target, 'reason' => 'Customer left'])])->assertOk();
    expect(kitchenOrder($target)->in_kitchen)->toBeFalse()
        ->and(snapshotOrders($this->token))->toBe([]);

    $refused = sendCommands($this->token, [roundStatusSet(9, $target, $round, 'collected')])->assertOk();
    expect($refused->json('results.0'))->toMatchArray(['status' => 'rejected', 'code' => 'order_closed']);
});

test('a batch of kitchen moves nudges the outlet\'s devices once', function () {
    $sale = paidTakeaway(1);
    sendCommands($this->token, $sale['commands'])->assertOk();
    Event::fake([FeedAdvanced::class]);

    sendCommands($this->token, [
        roundStatusSet(6, $sale['order'], $sale['round'], 'preparing'),
        roundStatusSet(7, $sale['order'], $sale['round'], 'ready'),
        roundStatusSet(8, $sale['order'], $sale['round'], 'collected'),
    ])->assertOk();

    Event::assertDispatchedTimes(FeedAdvanced::class, 1);
    Event::assertDispatched(FeedAdvanced::class, fn (FeedAdvanced $event) => $event->outletId === $this->outlet->id);
});

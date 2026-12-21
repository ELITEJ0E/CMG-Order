<?php

use App\Domain\Staff\Role;
use App\Models\DrawerSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ReceiptEmail;
use App\Receipts\ReceiptEmailStatus;
use App\Receipts\ReceiptMail;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
 * Split bills through sync (B10): a table split equally, by item and by amount, each part paid on its own tender and
 * the order completed; the lock while the order holds a payment, and a part paid back at the checkout; two devices; a
 * part's own receipt. The reducer's rules are the shared cases (resources/contracts/sync/cases/split.json). Figures
 * below are worked by hand: wedges are RM11.80 and aglio olio RM24.70; a dine-in bill pays 10 % service charge, then
 * 6 % SST on the net and the service charge, each half-up; a takeaway 6 % SST only; cash rounds to 5 sen.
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
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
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

/**
 * T3's order: 2 wedges and 2 aglio olio, RM73.00, + RM7.30 service charge + RM4.82 SST = RM85.12. Two commands from
 * the sequence on.
 */
function splitTable(int $sequence, string $orderId): array
{
    return dineInWith($sequence, $orderId, test()->t3->id, [soldLine(test()->wedges, 2), soldLine(test()->aglio, 2)]);
}

function splitOrder(string $id): Order
{
    return CurrentTenant::run(3, fn () => Order::query()->findOrFail($id));
}

function drawerCash(): array
{
    return CurrentTenant::run(3, fn () => DrawerSession::query()->findOrFail(test()->drawerId)->only('cash_sales', 'cash_refunds', 'expected'));
}

/** PaymentRefunded of the whole payment, by Aisyah with Farid's approval for `refund`. */
function paidBack(int $sequence, string $orderId, array $payment): array
{
    return envelope($sequence, 'PaymentRefunded', [
        'order_id' => $orderId,
        'refund_id' => (string) Str::uuid7(),
        'payment_id' => $payment['payload']['payment_id'],
        'tender' => $payment['payload']['tender'],
        'amount' => $payment['payload']['amount'],
        'rounding' => $payment['payload']['rounding'],
        'reason' => 'Paid by the wrong card',
    ], approval: ['staff_id' => test()->farid->id, 'permission' => 'refund']);
}

test('T3 split equally by 3, each guest on another tender, then completed: the split and parts on the feed, the cash part in the drawer', function () {
    $orderId = (string) Str::uuid7();
    $bill = dineInBill(7300);
    // RM85.12 by 3: RM28.37, RM28.37 and RM28.38, the last taking the sen left.
    $parts = equalParts($bill['total'], 3);
    expect(array_column($parts, 'amount'))->toBe([2837, 2837, 2838]);
    // Guest 1 in cash: RM28.37 rounds to RM28.35 (-2), from RM30.00.
    $cash = paymentTaken(4, $orderId, 'cash', 2837, -2, 3000, ['part_id' => $parts[0]['part_id'], 'receipt_token' => receiptToken()]);
    $card = paymentTaken(5, $orderId, 'card', 2837, more: ['part_id' => $parts[1]['part_id']]);
    $duitnow = paymentTaken(6, $orderId, 'duitnow', 2838, more: ['part_id' => $parts[2]['part_id']]);
    $cursor = readChanges($this->token)->json('next_cursor');

    sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'equal', $parts),
        $cash,
        $card,
        $duitnow,
        envelope(7, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 7, 'accepted'));

    $order = splitOrder($orderId);
    $document = collect(readChanges($this->token, $cursor)->json('changes'))->where('type', 'order')->last()['document'];
    expect([$order->status->value, $order->flagged])->toBe(['completed', false])
        ->and($document['split'])->toMatchArray(['mode' => 'equal', 'set_by' => $this->aisyah->id])
        ->and(array_column($document['split']['parts'], 'amount'))->toBe([2837, 2837, 2838])
        ->and(array_column($document['payments'], 'part_id'))->toBe(array_column($parts, 'part_id'))
        ->and($document['payments'][0]['receipt_token'])->toBe($cash['payload']['receipt_token'])
        ->and(CurrentTenant::run(3, fn () => Payment::query()->where('order_id', $orderId)->orderBy('taken_at')->orderBy('id')->pluck('part_id')->all()))
        ->toEqualCanonicalizing(array_column($parts, 'part_id'))
        // RM200 float + RM28.35 of guest 1's cash.
        ->and(drawerCash())->toBe(['cash_sales' => 2835, 'cash_refunds' => 0, 'expected' => 22835]);
});

test('T3 split by item, the 2 wedges shared: check 1 in cash, check 2 by card, completed with no flag', function () {
    $orderId = (string) Str::uuid7();
    $wedges = soldLine($this->wedges, 2);
    $aglio = soldLine($this->aglio);
    // Its own line, not merged into the 2 wedges: no cheese.
    $wedge = [...soldLine($this->wedges), 'note' => 'No cheese'];
    // RM60.10, + RM6.01 service charge + RM3.97 SST = RM70.08. Check 1: a wedge of the 2 (half, RM11.80) and the
    // aglio olio, RM36.50; check 2: the other wedge of the 2 and the single wedge, RM23.60. The service charge by
    // their nets, 601 × 3650 / 6010 = 365.02 → 365 and 236; the SST by net and service charge, 397 × 4015 / 6611 =
    // 241.1 → 241 and 156. Check 1 is RM42.56, check 2 RM27.52.
    $share = fn (array $line, int $gross) => ['line_id' => $line['line_id'], 'weight' => 1, 'gross' => $gross, 'discount' => 0, 'net' => $gross];
    $checks = [
        ['part_id' => (string) Str::uuid7(), 'amount' => 4256, 'lines' => [$share($wedges, 1180), $share($aglio, 2470)], 'bill' => ['gross' => 3650, 'discount' => 0, 'net' => 3650, 'service_charge' => 365, 'tax' => 241, 'total' => 4256]],
        ['part_id' => (string) Str::uuid7(), 'amount' => 2752, 'lines' => [$share($wedges, 1180), $share($wedge, 1180)], 'bill' => ['gross' => 2360, 'discount' => 0, 'net' => 2360, 'service_charge' => 236, 'tax' => 156, 'total' => 2752]],
    ];

    sendCommands($this->token, [
        ...dineInWith(1, $orderId, $this->t3->id, [$wedges, $aglio, $wedge]),
        splitSet(3, $orderId, 'item', $checks),
        // Check 1 in cash: RM42.56 rounds to RM42.55 (-1), from RM50.00: RM7.45 change.
        paymentTaken(4, $orderId, 'cash', 4256, -1, 5000, ['part_id' => $checks[0]['part_id']]),
        paymentTaken(5, $orderId, 'card', 2752, more: ['part_id' => $checks[1]['part_id']]),
        envelope(6, 'OrderCompleted', ['order_id' => $orderId, 'bill' => dineInBill(6010), 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 6, 'accepted'));

    $order = splitOrder($orderId);
    expect([$order->status->value, $order->flagged])->toBe(['completed', false])
        ->and($order->document['split']['parts'][0]['bill']['total'])->toBe(4256)
        ->and($order->document['payments'][0]['change'])->toBe(745)
        ->and(drawerCash()['cash_sales'])->toBe(4255);
});

test('T3 split by amount: RM50.00 by card, then the rest, completed with no flag', function () {
    $orderId = (string) Str::uuid7();

    sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'amount', []),
        paymentTaken(4, $orderId, 'card', 5000),
        // RM85.12 − RM50.00 = RM35.12.
        paymentTaken(5, $orderId, 'card', 3512),
        envelope(6, 'OrderCompleted', ['order_id' => $orderId, 'bill' => dineInBill(7300), 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 6, 'accepted'));

    $order = splitOrder($orderId);
    expect([$order->status->value, $order->flagged, $order->document['split']['mode'], $order->document['split']['parts']])
        ->toBe(['completed', false, 'amount', []]);
});

test('once a part is paid the split and the lines are fixed: Change split and a line added are refused', function () {
    $orderId = (string) Str::uuid7();
    $parts = equalParts(dineInBill(7300)['total'], 2);

    $response = sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'equal', $parts),
        paymentTaken(4, $orderId, 'card', $parts[0]['amount'], more: ['part_id' => $parts[0]['part_id']]),
        splitSet(5, $orderId, 'equal', equalParts(dineInBill(7300)['total'], 3)),
        envelope(6, 'LinesAdded', ['order_id' => $orderId, 'lines' => [soldLine($this->wedges)], 'bill' => dineInBill(8480)]),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted', 'accepted', 'accepted', 'accepted', 'rejected', 'rejected'])
        ->and($response->json('results.4.code'))->toBe('order_has_payment')
        ->and($response->json('results.5.code'))->toBe('order_has_payment')
        ->and(array_column(splitOrder($orderId)->document['split']['parts'], 'id'))->toBe(array_column($parts, 'part_id'));
});

test('a part paid back at the checkout: out of the drawer, a payment refund in the day, paid again and completed with no flag', function () {
    $orderId = (string) Str::uuid7();
    $bill = dineInBill(7300);
    $parts = equalParts($bill['total'], 2);
    // Guest 1 in cash: RM42.56 rounds to RM42.55, from RM50.00.
    $cash = paymentTaken(4, $orderId, 'cash', 4256, -1, 5000, ['part_id' => $parts[0]['part_id']]);

    sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'equal', $parts),
        $cash,
        // The guest wanted to pay by card after all: the cash goes back, with Farid's approval.
        paidBack(5, $orderId, $cash),
        paymentTaken(6, $orderId, 'card', 4256, more: ['part_id' => $parts[0]['part_id']]),
        paymentTaken(7, $orderId, 'card', 4256, more: ['part_id' => $parts[1]['part_id']]),
        envelope(8, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 8, 'accepted'));

    $order = splitOrder($orderId);
    $refunds = terminal('GET', 'reports/summary?date='.businessToday(), $this->token)->assertOk()->json('refunds');
    expect([$order->status->value, $order->flagged, $order->refunded])->toBe(['completed', false, 4255])
        ->and($order->document['refunds'][0])->toMatchArray(['kind' => 'payment', 'approved_by' => $this->farid->id, 'drawer_session_id' => $this->drawerId])
        // RM200 + RM42.55 taken − RM42.55 paid back.
        ->and(drawerCash())->toBe(['cash_sales' => 4255, 'cash_refunds' => 4255, 'expected' => 20000])
        ->and([$refunds['count'], $refunds['total'], $refunds['sales']['total']])->toBe([1, 4255, 0]);
});

test('with every payment paid back, a split takeaway is cancelled', function () {
    $orderId = (string) Str::uuid7();
    // 2 wedges: RM23.60 + RM1.42 SST = RM25.02, by 2: RM12.51 each.
    $parts = equalParts(2502, 2);
    $card = paymentTaken(4, $orderId, 'card', 1251, more: ['part_id' => $parts[0]['part_id']]);

    sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        splitSet(3, $orderId, 'equal', $parts),
        $card,
        paidBack(5, $orderId, $card),
        envelope(6, 'OrderCancelled', ['order_id' => $orderId, 'reason' => 'Customer changed mind']),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 6, 'accepted'));

    expect(splitOrder($orderId)->status->value)->toBe('cancelled');
});

test('a payment naming a part of a split another device cleared is kept, flagged split_part_unknown', function () {
    $orderId = (string) Str::uuid7();
    $splitId = (string) Str::uuid7();
    $parts = equalParts(dineInBill(7300)['total'], 2);

    sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'equal', $parts, $splitId),
        envelope(4, 'SplitCleared', ['order_id' => $orderId, 'split_id' => $splitId]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 4, 'accepted'));
    // Counter 2 saw the split before it was cleared, and took guest 1's part offline.
    $payment = paymentTaken(1, $orderId, 'card', $parts[0]['amount'], more: ['part_id' => $parts[0]['part_id']]);
    sendCommands($this->token2, [$payment])->assertOk()->assertJsonPath('results.*.status', ['accepted']);

    $order = splitOrder($orderId);
    expect($order->document['split'])->toBeNull()
        ->and($order->document['payments'][0]['part_id'])->toBe($parts[0]['part_id'])
        ->and($order->document['flags'])->toEqual([[
            'code' => 'split_part_unknown',
            'detail' => ['payment_id' => $payment['payload']['payment_id'], 'part_id' => $parts[0]['part_id']],
            'command_id' => $payment['command_id'],
        ]]);
});

test('a part\'s receipt: its e-receipt page while the order is open, emailed with its payment, and SplitSet in the ledger', function () {
    Mail::fake();
    $orderId = (string) Str::uuid7();
    $parts = equalParts(dineInBill(7300)['total'], 2);
    $token = receiptToken();
    $payment = paymentTaken(4, $orderId, 'card', $parts[0]['amount'], more: ['part_id' => $parts[0]['part_id'], 'receipt_token' => $token]);
    $address = 'aminah.tan@example.com';

    sendCommands($this->token, [
        ...splitTable(1, $orderId),
        splitSet(3, $orderId, 'equal', $parts),
        $payment,
        receiptRequested(5, $orderId, 'email', $payment['payload']['payment_id'], $address),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 5, 'accepted'));

    $this->get("r/{$token}")->assertOk()->assertSeeInOrder(['Guest 1 of 2', 'RM42.56', 'Card', 'RM42.56']);
    $this->get('r/'.receiptToken())->assertNotFound();

    Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $mail) => $mail->hasTo($address)
        && $mail->receipt['part'] === ['split_id' => splitOrder($orderId)->document['split']['id'], 'mode' => 'equal', 'number' => 1, 'parts' => 2, 'amount' => 4256]
        && $mail->receipt['paid'] === 4256);
    $email = CurrentTenant::run(3, fn () => ReceiptEmail::query()->sole());
    expect([$email->payment_id, $email->status, $email->address])->toBe([$payment['payload']['payment_id'], ReceiptEmailStatus::Sent, null])
        ->and(splitOrder($orderId)->document['receipts'][0]['payment_id'])->toBe($payment['payload']['payment_id']);

    $ledger = terminal('GET', "orders/{$orderId}", $this->token)->assertOk()->json('ledger');
    expect(array_column($ledger, 'type'))->toBe(['OrderOpened', 'LinesAdded', 'SplitSet', 'PaymentTaken', 'ReceiptRequested']);
});

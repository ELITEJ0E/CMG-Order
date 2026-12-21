<?php

use App\Domain\Staff\Role;
use App\Models\Item;
use App\Models\Order;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;

/*
 * The order history (B8): GET /orders and GET /orders/{id} on the terminal API, and the same reads per outlet on the
 * admin API. A page lists the outlet's orders newest first by a keyset cursor; an order comes with its ledger, every
 * command applied to it in order, with the flags each raised.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    $this->counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [$this->device, $this->token] = pairedDevice($this->counter);
    [$this->device2, $this->token2] = pairedDevice($this->counter2, ['name' => 'Counter 2 tablet']);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides'], ['code' => 'PASTA', 'name' => 'Pasta']],
        'items' => [
            ['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180],
            ['code' => 'PAS-001', 'category' => 'PASTA', 'name' => 'Aglio Olio', 'price' => 2470],
        ],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->aglio = CurrentTenant::run(3, fn () => Item::query()->where('code', 'PAS-001')->sole());
});

/**
 * The morning's orders, ten minutes apart from 09:00 (opened_at 01:00Z on), by display number:
 * - T1-0001: a wedge, RM12.51, paid in cash (RM12.50) and completed;
 * - T1-0002: 2 wedges, RM25.02 by card, completed, then a wedge refunded by Aisyah without a manager (flagged);
 * - T1-0003: an Aglio Olio, voided with Farid's approval;
 * - T2-0001: a wedge by DuitNow at counter 2, completed;
 * - T1-0004: a wedge, cancelled.
 *
 * @return array<string, string> the orders' IDs by display number; their lines' IDs go in `$this->lines`
 */
function morningOrders(): array
{
    $test = test();
    $ids = $lines = $payments = [];
    $at = fn (int $minutes) => $test->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur')->addMinutes($minutes));
    $sold = function (int $sequence, string $display, int $number, int $quantity, string $tender, int $rounding = 0) use (&$ids, &$lines, &$payments, $test): array {
        $ids[$display] = $orderId = (string) Str::uuid7();
        $line = soldLine($test->wedges, $quantity);
        $bill = takeawayBill(1180 * $quantity);
        $lines[$display] = $line['line_id'];

        return [
            ...openWith($sequence, $orderId, [$line], $number),
            $payments[$display] = paymentTaken($sequence + 2, $orderId, $tender, $bill['total'], $rounding, $tender === 'cash' ? 2000 : null),
            envelope($sequence + 3, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
        ];
    };

    $at(0);
    sendCommands($test->token, $sold(1, 'T1-0001', 1, 1, 'cash', -1))->assertOk();
    $at(10);
    sendCommands($test->token, $sold(5, 'T1-0002', 2, 2, 'card'))->assertOk();
    $at(20);
    $ids['T1-0003'] = (string) Str::uuid7();
    sendCommands($test->token, [
        ...openWith(9, $ids['T1-0003'], [soldLine($test->aglio)], 3),
        envelope(11, 'OrderVoided', ['order_id' => $ids['T1-0003'], 'reason' => 'Customer left'], approval: ['staff_id' => $test->farid->id, 'permission' => 'void_unpaid_order']),
    ])->assertOk();
    $at(30);
    sendCommands($test->token2, $sold(1, 'T2-0001', 1, 1, 'duitnow'))->assertOk();
    $at(40);
    $ids['T1-0004'] = (string) Str::uuid7();
    sendCommands($test->token, [
        ...openWith(12, $ids['T1-0004'], [soldLine($test->wedges)], 4),
        envelope(14, 'OrderCancelled', ['order_id' => $ids['T1-0004'], 'reason' => 'Customer changed mind']),
    ])->assertOk();
    $at(50);
    // Counter 2 refunds a wedge of T1-0002 to the card: RM11.80 + RM0.71 SST, by Aisyah without an approval.
    sendCommands($test->token2, [envelope(5, 'OrderRefunded', [
        'order_id' => $ids['T1-0002'],
        'refund_id' => (string) Str::uuid7(),
        'lines' => [['line_id' => $lines['T1-0002'], 'quantity' => 1]],
        'bill' => ['gross' => 1180, 'discount' => 0, 'net' => 1180, 'service_charge' => 0, 'tax' => 71, 'total' => 1251],
        'payments' => [['payment_id' => $payments['T1-0002']['payload']['payment_id'], 'tender' => 'card', 'amount' => 1251, 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
    ])])->assertOk();
    $test->lines = $lines;

    return $ids;
}

/** @return list<string> the display numbers of a page's orders */
function displayNumbers(array $page): array
{
    return array_column($page['orders'], 'display_number');
}

test('the history lists the outlet\'s orders newest first, with their items, tenders and flags', function () {
    $ids = morningOrders();

    $page = terminal('GET', 'orders', $this->token)->assertOk()->json();

    expect(displayNumbers($page))->toBe(['T1-0004', 'T2-0001', 'T1-0003', 'T1-0002', 'T1-0001'])
        ->and($page['next_cursor'])->toBeNull()
        ->and($page['orders'][3])->toBe([
            'id' => $ids['T1-0002'],
            'number' => 2,
            'display_number' => 'T1-0002',
            'type' => 'takeaway',
            'status' => 'partially_refunded',
            'business_date' => '2026-12-10',
            'counter_id' => $this->counter->id,
            'table_name' => null,
            'opened_at' => '2026-12-10T01:10:00.000Z',
            'closed_at' => '2026-12-10T01:10:00.000Z',
            'total' => 2502,
            'paid' => 2502,
            'refunded' => 1251,
            'tenders' => ['card'],
            'items' => [['name' => 'Cheesy Potato Wedges', 'quantity' => 2]],
            'flags' => 1,
        ])
        ->and(array_column($page['orders'], 'status'))->toBe(['cancelled', 'completed', 'voided', 'partially_refunded', 'completed'])
        ->and(array_column($page['orders'], 'tenders'))->toBe([[], ['duitnow'], [], ['card'], ['cash']])
        ->and(array_column($page['orders'], 'flags'))->toBe([0, 0, 0, 1, 0])
        ->and($page['orders'][2]['items'])->toBe([['name' => 'Aglio Olio', 'quantity' => 1]]);
});

test('the history filters by day, status, tender, counter and a search', function (Closure $query, array $expected) {
    morningOrders();

    $page = terminal('GET', 'orders?'.http_build_query($query->call(test())), $this->token)->assertOk()->json();

    expect(displayNumbers($page))->toBe($expected);
})->with([
    'the business day' => [fn () => ['business_date' => '2026-12-10'], ['T1-0004', 'T2-0001', 'T1-0003', 'T1-0002', 'T1-0001']],
    'another business day' => [fn () => ['business_date' => '2026-12-11'], []],
    'the calendar date' => [fn () => ['date' => '2026-12-10'], ['T1-0004', 'T2-0001', 'T1-0003', 'T1-0002', 'T1-0001']],
    'the calendar date before' => [fn () => ['date' => '2026-12-09'], []],
    'paid' => [fn () => ['status' => 'completed'], ['T2-0001', 'T1-0001']],
    'refunded' => [fn () => ['status' => 'partially_refunded,refunded'], ['T1-0002']],
    'voided or cancelled' => [fn () => ['status' => 'voided, cancelled'], ['T1-0004', 'T1-0003']],
    'a tender' => [fn () => ['tender' => 'card'], ['T1-0002']],
    'cash' => [fn () => ['tender' => 'cash', 'status' => 'completed'], ['T1-0001']],
    'a counter' => [fn () => ['counter' => $this->counter2->id], ['T2-0001']],
    'the display number' => [fn () => ['q' => '0003'], ['T1-0003']],
    'part of the display number' => [fn () => ['q' => 't2-'], ['T2-0001']],
    'an item, case ignored' => [fn () => ['q' => 'aglio'], ['T1-0003']],
    'a search with a wildcard in it' => [fn () => ['q' => '%'], []],
    'filters together' => [fn () => ['counter' => $this->counter->id, 'status' => 'completed,partially_refunded', 'q' => 'wedges'], ['T1-0002', 'T1-0001']],
]);

test('the history pages by a cursor: orders synced meanwhile neither repeat nor go missing', function () {
    morningOrders();

    $first = terminal('GET', 'orders?limit=2', $this->token)->assertOk()->json();
    expect(displayNumbers($first))->toBe(['T1-0004', 'T2-0001'])
        ->and($first['next_cursor'])->toBeString();

    // A new order comes in before the next page.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Kuala_Lumpur'));
    sendCommands($this->token, openWith(15, (string) Str::uuid7(), [soldLine($this->wedges)], 5))->assertOk();

    $second = terminal('GET', 'orders?'.http_build_query(['limit' => 2, 'cursor' => $first['next_cursor']]), $this->token)->assertOk()->json();
    $third = terminal('GET', 'orders?'.http_build_query(['limit' => 2, 'cursor' => $second['next_cursor']]), $this->token)->assertOk()->json();

    expect(displayNumbers($second))->toBe(['T1-0003', 'T1-0002'])
        ->and(displayNumbers($third))->toBe(['T1-0001'])
        ->and($third['next_cursor'])->toBeNull()
        ->and(displayNumbers(terminal('GET', 'orders?limit=2', $this->token)->json()))->toBe(['T1-0005', 'T1-0004']);
});

test('a bad filter or cursor is refused', function (string $query, string $code, ?string $field) {
    $response = assertProblem(terminal('GET', 'orders?'.$query, $this->token), 422, $code);

    if ($field !== null) {
        expect($response->json('errors'))->toHaveKey($field);
    }
})->with([
    'a cursor no page gave' => ['cursor=not-a-cursor', 'invalid_cursor', null],
    'a cursor of the wrong shape' => ['cursor='.rtrim(strtr(base64_encode('["2026-12-10", "x"]'), '+/', '-_'), '='), 'invalid_cursor', null],
    'a status that is none' => ['status=paid', 'validation_failed', 'status'],
    'a tender that is none' => ['tender=cheque', 'validation_failed', 'tender'],
    'a counter that is not a UUID' => ['counter=1', 'validation_failed', 'counter'],
    'a date not Y-m-d' => ['date=10-12-2026', 'validation_failed', 'date'],
    'a business day not Y-m-d' => ['business_date=2026-12', 'validation_failed', 'business_date'],
    'a page too long' => ['limit=101', 'validation_failed', 'limit'],
    'a page of none' => ['limit=0', 'validation_failed', 'limit'],
    'a search too long' => ['q='.str_repeat('a', 51), 'validation_failed', 'q'],
]);

test('an order comes with its ledger: every command applied, in order, with who, the approver, the reason and its flags', function () {
    $ids = morningOrders();

    $detail = terminal('GET', "orders/{$ids['T1-0002']}", $this->token)->assertOk()->json();
    $order = CurrentTenant::run(3, fn () => Order::query()->findOrFail($ids['T1-0002']));
    $ledger = $detail['ledger'];

    expect($detail['order'])->toBe($order->document)
        ->and(array_column($ledger, 'type'))->toBe(['OrderOpened', 'LinesAdded', 'PaymentTaken', 'OrderCompleted', 'OrderRefunded'])
        ->and(array_column($ledger, 'revision'))->toBe([1, 2, 3, 4, 5])
        ->and(array_column($ledger, 'device_id'))->toBe([...array_fill(0, 4, $this->device->id), $this->device2->id])
        ->and(array_column($ledger, 'flags'))->toBe([[], [], [], [], [['code' => 'approval_missing', 'detail' => ['permission' => 'refund']]]])
        ->and(collect($ledger[4])->except('command_id', 'payload')->all())->toBe([
            'type' => 'OrderRefunded',
            'revision' => 5,
            'occurred_at' => '2026-12-10T01:50:00.000Z',
            'received_at' => '2026-12-10T01:50:00.000Z',
            'device_id' => $this->device2->id,
            'staff_id' => $this->aisyah->id,
            'approval' => null,
            'reason' => 'Order prepared wrongly',
            'flags' => [['code' => 'approval_missing', 'detail' => ['permission' => 'refund']]],
        ])
        ->and($ledger[4]['payload']['lines'])->toBe([['line_id' => $this->lines['T1-0002'], 'quantity' => 1]])
        ->and($ledger[0]['reason'])->toBeNull();

    $void = terminal('GET', "orders/{$ids['T1-0003']}", $this->token)->assertOk()->json('ledger');
    expect(array_column($void, 'type'))->toBe(['OrderOpened', 'LinesAdded', 'OrderVoided'])
        ->and($void[2])->toMatchArray([
            'staff_id' => $this->aisyah->id,
            'approval' => ['staff_id' => $this->farid->id, 'permission' => 'void_unpaid_order'],
            'reason' => 'Customer left',
            'flags' => [],
        ]);
});

test('another outlet\'s orders are its own; another Tenant\'s are never reached', function () {
    $ids = morningOrders();
    $klia = outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2']);
    [, $airportToken] = pairedDevice($kliaCounter = counter($klia));
    [, $kopiToken] = pairedDevice(counter(outlet(4, ['code' => 'KL1', 'name' => 'Kopi Lane Bangsar'])));

    expect(terminal('GET', 'orders', $airportToken)->assertOk()->json())->toBe(['orders' => [], 'next_cursor' => null])
        ->and(terminal('GET', 'orders', $kopiToken)->assertOk()->json('orders'))->toBe([]);
    assertProblem(terminal('GET', "orders/{$ids['T1-0001']}", $airportToken), 404, 'not_found');
    assertProblem(terminal('GET', "orders/{$ids['T1-0001']}", $kopiToken), 404, 'not_found');
    assertProblem(terminal('GET', 'orders/'.Str::uuid7(), $this->token), 404, 'not_found');
    assertProblem(terminal('GET', 'orders/T1-0001', $this->token), 404, 'not_found');
    // Another outlet's counter is not a filter of this one.
    assertProblem(terminal('GET', 'orders?counter='.$kliaCounter->id, $this->token), 422, 'validation_failed');
});

test('the Back Office reads an outlet\'s history and an order\'s ledger, the same as the till', function () {
    $ids = morningOrders();
    $klia = outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2']);

    expect(admin('GET', "outlets/{$this->outlet->id}/orders")->assertOk()->json())->toBe(terminal('GET', 'orders', $this->token)->json())
        ->and(admin('GET', "outlets/{$this->outlet->id}/orders?status=voided")->json('orders.*.display_number'))->toBe(['T1-0003'])
        // The Back Office's adds the consolidated invoice covering the sale (B14c).
        ->and(admin('GET', "outlets/{$this->outlet->id}/orders/{$ids['T1-0002']}")->assertOk()->json())
        ->toBe([...terminal('GET', "orders/{$ids['T1-0002']}", $this->token)->json(), 'consolidated_in' => null])
        ->and(admin('GET', "outlets/{$klia->id}/orders")->assertOk()->json('orders'))->toBe([]);
    assertProblem(admin('GET', "outlets/{$klia->id}/orders/{$ids['T1-0002']}"), 404, 'not_found');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/orders?counter=".counter($klia)->id), 422, 'validation_failed');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/orders?cursor=nope"), 422, 'invalid_cursor');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/orders", tenantId: 4), 404, 'not_found');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/orders/{$ids['T1-0002']}", tenantId: 4), 404, 'not_found');
});

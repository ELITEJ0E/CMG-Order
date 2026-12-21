<?php

use App\Domain\Refund\RefundKind;
use App\Domain\Staff\Role;
use App\Domain\Sync\FlagCode;
use App\Models\Change;
use App\Models\DrawerSession;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderFlag;
use App\Models\Refund;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Voids and refunds through sync (B8): OrderVoided, OrderRefunded and PaymentRefunded as a device sends them; the
 * refunds stored, the drawer's cash paid back, and the refunds in the day's summary and Z-reports, filed under the day
 * they were made on. The reducer's rules are the shared cases in resources/contracts/sync/cases (refunds.json, the
 * voids in status.json). Figures below are worked by hand: wedges are RM11.80, a takeaway pays 6 % SST and no service
 * charge, and a cash amount rounds to 5 sen.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

/**
 * A takeaway of `$quantity` wedges, numbered, paid in full by the tender (cash rounded to 5 sen) and completed: four
 * commands from the sequence on, with the order's, its line's and its payment's IDs.
 *
 * @return array{order: string, line: string, payment: string, commands: list<array<string, mixed>>}
 */
function wedgesPaid(int $sequence, int $quantity, string $tender, int $number, ?string $businessDate = null): array
{
    $orderId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity);
    $bill = takeawayBill(1180 * $quantity);
    $rounding = $tender === 'cash' ? intdiv($bill['total'] + 2, 5) * 5 - $bill['total'] : 0;
    $payment = paymentTaken($sequence + 2, $orderId, $tender, $bill['total'], $rounding, $tender === 'cash' ? 10000 : null);
    $dated = fn (array $command) => $businessDate === null ? $command : ['payload' => [...$command['payload'], 'business_date' => $businessDate]] + $command;

    return [
        'order' => $orderId,
        'line' => $line['line_id'],
        'payment' => $payment['payload']['payment_id'],
        'commands' => array_map($dated, [
            ...openWith($sequence, $orderId, [$line], $number),
            $payment,
            envelope($sequence + 3, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
        ]),
    ];
}

/**
 * OrderRefunded of the line's units, paid back by the one part, by Farid (a manager, who holds `refund`) unless
 * another staff member is given.
 *
 * @param  array{gross: int, discount: int, net: int, service_charge: int, tax: int, total: int}  $bill
 * @param  array{payment_id: string, tender: string, amount: int, rounding: int}  $part
 */
function lineRefunded(int $sequence, array $sale, int $quantity, array $bill, array $part, ?string $staffId = null, ?array $approval = null, ?string $businessDate = null, ?string $refundId = null): array
{
    return envelope($sequence, 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => $refundId ?? (string) Str::uuid7(),
        'lines' => [['line_id' => $sale['line'], 'quantity' => $quantity]],
        'bill' => $bill,
        'payments' => [$part],
        'reason' => 'Order prepared wrongly',
        'business_date' => $businessDate,
    ], $staffId ?? test()->farid->id, approval: $approval);
}

/** The bill of a refund of wedges with no service charge: its gross and SST share. */
function refundBill(int $gross, int $tax): array
{
    return ['gross' => $gross, 'discount' => 0, 'net' => $gross, 'service_charge' => 0, 'tax' => $tax, 'total' => $gross + $tax];
}

function daySummary(string $token, string $date): TestResponse
{
    return terminal('GET', 'reports/summary?date='.$date, $token)->assertOk();
}

test('a void, refunds by line and whole, and cash for a card sale: stored, on the order, and out of the drawer', function () {
    $cash = wedgesPaid(1, 3, 'cash', 1);
    $card = wedgesPaid(5, 1, 'card', 2);
    $voided = (string) Str::uuid7();
    $first = (string) Str::uuid7();

    $response = sendCommands($this->token, [
        // 3 wedges: RM35.40 + RM2.12 SST = RM37.52, RM37.50 in cash.
        ...$cash['commands'],
        // 1 wedge: RM11.80 + RM0.71 = RM12.51 by card.
        ...$card['commands'],
        // An order the kitchen has, voided by Aisyah with Farid's approval.
        ...openWith(9, $voided, [soldLine($this->wedges)], 3),
        envelope(11, 'OrderVoided', ['order_id' => $voided, 'reason' => 'Customer left'], approval: ['staff_id' => $this->farid->id, 'permission' => 'void_unpaid_order']),
        // 1 of the 3 wedges back: RM11.80 and its SST share, 212 × 1/3 = 70.67 → 71 by largest remainder: RM12.51,
        // RM12.50 in cash.
        lineRefunded(12, $cash, 1, refundBill(1180, 71), ['payment_id' => $cash['payment'], 'tender' => 'cash', 'amount' => 1251, 'rounding' => -1], refundId: $first),
        // The other 2: the rest of the bill, 3752 − 1251 = 2501 (SST 212 − 71 = 141), RM25.00 in cash.
        lineRefunded(13, $cash, 2, refundBill(2360, 141), ['payment_id' => $cash['payment'], 'tender' => 'cash', 'amount' => 2501, 'rounding' => -1]),
        // The card sale paid back in cash, by Aisyah with Farid's approval: RM12.50.
        lineRefunded(14, $card, 1, refundBill(1180, 71), ['payment_id' => $card['payment'], 'tender' => 'cash', 'amount' => 1251, 'rounding' => -1], $this->aisyah->id, ['staff_id' => $this->farid->id, 'permission' => 'refund']),
    ])->assertOk();

    expect(array_unique(statuses($response)))->toBe(['accepted'])
        ->and(CurrentTenant::run(3, fn () => OrderFlag::query()->count()))->toBe(0);

    $orders = CurrentTenant::run(3, fn () => Order::query()->get()->keyBy('id'));
    expect($orders[$cash['order']]->status->value)->toBe('refunded')
        ->and($orders[$cash['order']]->refunded)->toBe(3750)
        ->and($orders[$card['order']]->status->value)->toBe('refunded')
        ->and($orders[$card['order']]->refunded)->toBe(1250)
        ->and($orders[$voided]->status->value)->toBe('voided')
        ->and($orders[$voided]->void_reason)->toBe('Customer left')
        ->and($orders[$voided]->document['void_reason'])->toBe('Customer left')
        ->and($orders[$cash['order']]->document['refunds'])->toHaveCount(2)
        ->and($orders[$cash['order']]->document['refunds'][0])->toMatchArray([
            'id' => $first,
            'kind' => 'sale',
            'lines' => [['line_id' => $cash['line'], 'quantity' => 1]],
            'bill' => refundBill(1180, 71),
            'payments' => [['payment_id' => $cash['payment'], 'tender' => 'cash', 'amount' => 1251, 'rounding' => -1]],
            'staff_id' => $this->farid->id,
            'approved_by' => null,
            'business_date' => '2026-12-10',
            'counter_id' => $this->counter->id,
            'drawer_session_id' => $this->drawerId,
        ]);

    $refund = CurrentTenant::run(3, fn () => Refund::query()->where('id', $first)->sole());
    expect($refund->kind)->toBe(RefundKind::Sale)
        ->and([$refund->gross, $refund->tax, $refund->total, $refund->amount, $refund->rounding, $refund->refunded])->toBe([1180, 71, 1251, 1251, -1, 1250])
        ->and($refund->business_date->toDateString())->toBe('2026-12-10')
        ->and($refund->drawer_session_id)->toBe($this->drawerId)
        ->and($refund->change_number)->toBeGreaterThan(0)
        ->and(CurrentTenant::run(3, fn () => Refund::query()->count()))->toBe(3)
        ->and(CurrentTenant::run(3, fn () => Refund::query()->where('order_id', $card['order'])->sole()->approved_by))->toBe($this->farid->id);

    // RM200 + RM37.50 of cash sales − RM12.50 − RM25.00 − RM12.50 paid back.
    $drawer = CurrentTenant::run(3, fn () => DrawerSession::query()->findOrFail($this->drawerId));
    expect([$drawer->cash_sales, $drawer->cash_refunds, $drawer->expected])->toBe([3750, 5000, 18750])
        ->and($drawer->document['cash_refunds'])->toBe(5000);

    $summary = daySummary($this->token, '2026-12-10')->json();
    expect($summary['sales'])->toBe(['gross' => 4720, 'discount' => 0, 'net' => 4720, 'service_charge' => 0, 'tax' => 283, 'total' => 5003])
        ->and($summary['orders'])->toBe(['completed' => 2, 'cancelled' => 0, 'voided' => 1, 'refunded' => 2])
        ->and($summary['refunds'])->toBe([
            'count' => 3,
            'amount' => 5003,
            'rounding' => -3,
            'total' => 5000,
            'sales' => ['gross' => 4720, 'discount' => 0, 'net' => 4720, 'service_charge' => 0, 'tax' => 283, 'total' => 5003],
            'tenders' => [
                ['tender' => 'cash', 'count' => 3, 'refunded' => 5000],
                ['tender' => 'card', 'count' => 0, 'refunded' => 0],
                ['tender' => 'duitnow', 'count' => 0, 'refunded' => 0],
                ['tender' => 'ewallet', 'count' => 0, 'refunded' => 0],
            ],
        ])
        ->and($summary['drawers'][0])->toMatchArray(['cash_sales' => 3750, 'cash_refunds' => 5000, 'expected' => 18750])
        ->and($summary['cash']['expected'])->toBe(18750);

    // The refunded order is on the feed with its refunds.
    $change = CurrentTenant::run(3, fn () => Change::query()->where('record_id', $card['order'])->orderByDesc('number')->first());
    expect($change->document['id'])->toBe($card['order'])
        ->and($change->document['status'])->toBe('refunded')
        ->and($change->document['refunds'][0]['approved_by'])->toBe($this->farid->id);
});

test('a refund without a manager is applied and flagged; one that cannot apply is refused', function () {
    $sale = wedgesPaid(1, 2, 'card', 1);
    $refundId = (string) Str::uuid7();

    $response = sendCommands($this->token, [
        ...$sale['commands'],
        // 2 wedges: RM23.60 + RM1.42 = RM25.02 by card; one back by Aisyah, no approval: RM11.80 + RM0.71.
        lineRefunded(5, $sale, 1, refundBill(1180, 71), ['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => 1251, 'rounding' => 0], $this->aisyah->id, refundId: $refundId),
        // 2 more units than are left.
        lineRefunded(6, $sale, 2, refundBill(2360, 142), ['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => 2502, 'rounding' => 0]),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted', 'accepted', 'accepted', 'accepted', 'accepted', 'rejected'])
        ->and($response->json('results.5.code'))->toBe('refund_exceeds_paid');

    $order = CurrentTenant::run(3, fn () => Order::query()->findOrFail($sale['order']));
    expect($order->status->value)->toBe('partially_refunded')
        ->and($order->refunded)->toBe(1251)
        ->and(CurrentTenant::run(3, fn () => OrderFlag::query()->sole()->only('code', 'detail')))
        ->toBe(['code' => FlagCode::ApprovalMissing, 'detail' => ['permission' => 'refund']])
        // A card refund leaves the drawer as it was.
        ->and(CurrentTenant::run(3, fn () => DrawerSession::query()->findOrFail($this->drawerId)->cash_refunds))->toBe(0);
});

test('a cash payment on a cancelled order is paid back on its own, out of the drawer', function () {
    $orderId = (string) Str::uuid7();
    $payment = paymentTaken(4, $orderId, 'cash', 1251, -1, 2000);
    $refundId = (string) Str::uuid7();

    $response = sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges)], 1),
        envelope(3, 'OrderCancelled', ['order_id' => $orderId, 'reason' => 'Customer changed mind']),
        // Another till took the money before it saw the cancel.
        $payment,
        envelope(5, 'PaymentRefunded', [
            'order_id' => $orderId,
            'refund_id' => $refundId,
            'payment_id' => $payment['payload']['payment_id'],
            'tender' => 'cash',
            'amount' => 1251,
            'rounding' => -1,
            'reason' => 'Paid in error',
        ], $this->farid->id),
    ])->assertOk();

    expect(array_unique(statuses($response)))->toBe(['accepted']);

    $order = CurrentTenant::run(3, fn () => Order::query()->findOrFail($orderId));
    $refund = CurrentTenant::run(3, fn () => Refund::query()->sole());
    expect($order->status->value)->toBe('cancelled')
        ->and($order->refunded)->toBe(1250)
        ->and($refund->kind)->toBe(RefundKind::Payment)
        ->and([$refund->lines, $refund->gross, $refund->total, $refund->amount, $refund->rounding, $refund->refunded])->toBe([[], null, null, 1251, -1, 1250])
        // RM200 + RM12.50 taken − RM12.50 paid back.
        ->and(CurrentTenant::run(3, fn () => DrawerSession::query()->findOrFail($this->drawerId)->only('cash_sales', 'cash_refunds', 'expected')))
        ->toBe(['cash_sales' => 1250, 'cash_refunds' => 1250, 'expected' => 20000]);

    $refunds = daySummary($this->token, '2026-12-10')->json('refunds');
    expect([$refunds['count'], $refunds['total'], $refunds['sales']['total']])->toBe([1, 1250, 0])
        ->and(daySummary($this->token, '2026-12-10')->json('orders.refunded'))->toBe(0);
});

test('a refund on a later business day is filed under that day: its summary and Z-report, not the sale\'s', function () {
    $sale = wedgesPaid(1, 1, 'cash', 1);
    // The wedge sold in cash, RM12.50, and the drawer counted at the close: RM200 + RM12.50.
    sendCommands($this->token, [
        ...$sale['commands'],
        envelope(5, 'DrawerCounted', ['drawer_session_id' => $this->drawerId, 'counted' => 21250, 'reason' => null], $this->farid->id),
    ])->assertOk();
    terminal('POST', 'business-days/2026-12-10/close', $this->token, ['staff_id' => $this->farid->id], ['Idempotency-Key' => (string) Str::uuid7()])->assertCreated();

    // The next day, a new drawer at the counter; the wedge comes back, RM12.50 in cash.
    $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00:00', 'Asia/Kuala_Lumpur'));
    openBusinessDay($this->outlet, $this->aisyah, '2026-12-11');
    $drawer = openCashDrawer($this->device, $this->aisyah, 10000, '2026-12-11');
    $response = sendCommands($this->token, [
        lineRefunded(6, $sale, 1, refundBill(1180, 71), ['payment_id' => $sale['payment'], 'tender' => 'cash', 'amount' => 1251, 'rounding' => -1], businessDate: '2026-12-11'),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted'])
        ->and(CurrentTenant::run(3, fn () => OrderFlag::query()->count()))->toBe(0)
        ->and(CurrentTenant::run(3, fn () => Refund::query()->sole()->drawer_session_id))->toBe($drawer);

    $before = daySummary($this->token, '2026-12-10')->json();
    $after = daySummary($this->token, '2026-12-11')->json();
    expect($before['refunds']['count'])->toBe(0)
        ->and($before['sales']['total'])->toBe(1251)
        ->and($before['orders']['completed'])->toBe(1)
        ->and($after['refunds']['count'])->toBe(1)
        ->and($after['refunds']['total'])->toBe(1250)
        ->and($after['sales']['total'])->toBe(0)
        ->and($after['orders'])->toBe(['completed' => 0, 'cancelled' => 0, 'voided' => 0, 'refunded' => 1])
        ->and(array_column($after['drawers'], 'expected'))->toBe([8750])
        // The first day's Z-report never changes: no supplementary one.
        ->and(terminal('GET', 'business-days/2026-12-10/z-reports', $this->token)->json('data'))->toHaveCount(1);

    $z = terminal('POST', 'business-days/2026-12-11/close', $this->token, ['staff_id' => $this->farid->id, 'reason' => 'Drawer counted tomorrow'], ['Idempotency-Key' => (string) Str::uuid7()])
        ->assertCreated()
        ->json();
    expect($z['summary']['refunds'])->toBe($after['refunds']);
});

test('a refund under a closed business day is applied, flagged, and counted in a supplementary Z-report', function () {
    $sale = wedgesPaid(1, 2, 'card', 1);
    sendCommands($this->token, $sale['commands'])->assertOk();
    $first = terminal('POST', 'business-days/2026-12-10/close', $this->token, ['staff_id' => $this->farid->id, 'reason' => 'Drawer counted tomorrow'], ['Idempotency-Key' => (string) Str::uuid7()])
        ->assertCreated()
        ->json();

    // A device offline since before the close refunds a wedge under the day: RM12.51 back to the card.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 23:30:00', 'Asia/Kuala_Lumpur'));
    $refundId = (string) Str::uuid7();
    $response = sendCommands($this->token, [
        lineRefunded(5, $sale, 1, refundBill(1180, 71), ['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => 1251, 'rounding' => 0], refundId: $refundId),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted'])
        ->and(CurrentTenant::run(3, fn () => OrderFlag::query()->sole()->only('code', 'detail')))
        ->toBe(['code' => FlagCode::AfterDayClose, 'detail' => ['refund_id' => $refundId, 'business_date' => '2026-12-10']]);

    $reports = terminal('GET', 'business-days/2026-12-10/z-reports', $this->token)->assertOk()->json('data');
    expect($reports)->toHaveCount(2)
        ->and($reports[0])->toBe($first)
        ->and($reports[1]['number'])->toBe('Z-20261210-02')
        ->and($reports[1]['summary']['refunds']['count'])->toBe(1)
        ->and($reports[1]['summary']['refunds']['tenders'][1])->toBe(['tender' => 'card', 'count' => 1, 'refunded' => 1251])
        ->and($reports[1]['summary']['sales']['total'])->toBe(0)
        ->and($first['summary']['refunds']['count'])->toBe(0);
});

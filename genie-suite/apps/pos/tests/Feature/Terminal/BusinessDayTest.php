<?php

use App\Domain\Staff\Role;
use App\Models\BusinessDay;
use App\Models\Item;
use App\Models\Order;
use App\Models\ZReport;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;

/*
 * The business day (B7): opened on a device (BusinessDayOpened), traded under by every counter, its drawers counted,
 * and closed over the API, which issues its Z-report. Records that reach a closed day go in a supplementary one.
 * Figures below are worked by hand: wedges are RM11.80, a takeaway pays 6 % SST and no service charge.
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
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

/** A command by Farid, the outlet manager. */
function byManager(array $command): array
{
    return [...$command, 'staff_id' => test()->farid->id];
}

function drawerOpened(int $sequence, string $drawerId, int $float): array
{
    return byManager(envelope($sequence, 'DrawerOpened', ['drawer_session_id' => $drawerId, 'opening_float' => $float]));
}

function drawerCounted(int $sequence, string $drawerId, int $counted, ?string $reason = null): array
{
    return byManager(envelope($sequence, 'DrawerCounted', ['drawer_session_id' => $drawerId, 'counted' => $counted, 'reason' => $reason]));
}

/** The order of `$quantity` wedges, numbered, paid by the tender and completed: four commands from the sequence on. */
function wedgesSold(int $sequence, int $number, int $quantity, string $tender, int $rounding = 0, ?int $received = null, ?string $orderId = null): array
{
    $orderId ??= (string) Str::uuid7();
    $bill = takeawayBill(1180 * $quantity);

    return [
        ...openWith($sequence, $orderId, [soldLine(test()->wedges, $quantity)], $number),
        paymentTaken($sequence + 2, $orderId, $tender, $bill['total'], $rounding, $received),
        envelope($sequence + 3, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ];
}

test('a full day at two counters closes with a Z-report that adds up', function () {
    $drawer1 = (string) Str::uuid7();
    $drawer2 = (string) Str::uuid7();
    $cancelled = (string) Str::uuid7();

    // Counter 1: a float of RM200; 2 wedges (RM23.60 + RM1.42 SST = RM25.02) in cash, rounded to RM25.00; 1 wedge
    // (RM11.80 + RM0.71 = RM12.51) by card; RM10 picked up; counted RM214.90 of the RM215.00 expected.
    $counter1 = sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        drawerOpened(2, $drawer1, 20000),
        ...wedgesSold(3, 1, 2, 'cash', -2, 5000),
        ...wedgesSold(7, 2, 1, 'card'),
        byManager(envelope(11, 'CashPickedUp', ['drawer_session_id' => $drawer1, 'amount' => 1000, 'reason' => 'To the safe'])),
        drawerCounted(12, $drawer1, 21490, 'Coins short'),
    ])->assertOk();
    // Counter 2: opens the day again (nothing changes), a float of RM100; 3 wedges (RM35.40 + RM2.12 = RM37.52) by
    // DuitNow; an order cancelled; counted exact.
    $counter2 = sendCommands($this->token2, [
        envelope(1, 'BusinessDayOpened', []),
        drawerOpened(2, $drawer2, 10000),
        ...wedgesSold(3, 1, 3, 'duitnow'),
        ...openWith(7, $cancelled, [soldLine($this->wedges)], 2),
        envelope(9, 'OrderCancelled', ['order_id' => $cancelled, 'reason' => 'Customer changed mind']),
        drawerCounted(10, $drawer2, 10000),
    ])->assertOk();

    expect(array_unique([...statuses($counter1), ...statuses($counter2)]))->toBe(['accepted']);

    $cursor = readChanges($this->token)->json('next_cursor');
    $response = closeBusinessDay($this->token, '2026-12-10', $this->farid->id)->assertCreated();

    $z = $response->json();
    expect(Str::isUuid($z['id']))->toBeTrue()
        ->and(collect($z)->except('id', 'issued_at', 'checks', 'summary')->all())->toBe([
            'number' => 'Z-20261210-01',
            'sequence' => 1,
            'supplementary_of' => null,
            'outlet' => ['id' => $this->outlet->id, 'name' => 'Mid Valley Megamall'],
            'business_date' => '2026-12-10',
            'closed_by' => $this->farid->id,
            'approval' => null,
            'reason' => null,
        ])
        ->and($z['issued_at'])->toBe('2026-12-10T01:00:00.000Z')
        ->and(array_map(fn (array $check) => [$check['code'], $check['passed'], $check['count'], $check['total']], $z['checks']))->toBe([
            ['orders_cleared', true, 0, 0],
            ['kitchen_cleared', true, 0, null],
            ['drawers_counted', true, 0, 0],
            ['staff_clocked_out', true, 0, null],
            ['cash_pickups', true, 1, 1000],
            ['card_settlement', true, 0, null],
        ]);

    $counter = fn (int $number) => ['id' => $number === 1 ? $this->counter->id : $this->counter2->id, 'number' => $number, 'name' => "Counter {$number}"];
    expect($z['summary'])->toBe([
        'business_date' => '2026-12-10',
        'counter' => null,
        // 2360 + 1180 + 3540 = 7080; SST 142 + 71 + 212 = 425; total 2502 + 1251 + 3752 = 7505.
        'sales' => ['gross' => 7080, 'discount' => 0, 'net' => 7080, 'service_charge' => 0, 'tax' => 425, 'total' => 7505],
        'orders' => ['completed' => 3, 'cancelled' => 1, 'voided' => 0, 'refunded' => 0],
        // Collected 7505 - 2 of cash rounding.
        'payments' => ['count' => 3, 'amount' => 7505, 'rounding' => -2, 'collected' => 7503],
        'tenders' => [
            ['tender' => 'cash', 'count' => 1, 'collected' => 2500, 'online' => 2500, 'offline' => 0],
            ['tender' => 'card', 'count' => 1, 'collected' => 1251, 'online' => 1251, 'offline' => 0],
            ['tender' => 'duitnow', 'count' => 1, 'collected' => 3752, 'online' => 3752, 'offline' => 0],
            ['tender' => 'ewallet', 'count' => 0, 'collected' => 0, 'online' => 0, 'offline' => 0],
        ],
        'refunds' => [
            'count' => 0, 'amount' => 0, 'rounding' => 0, 'total' => 0,
            'sales' => ['gross' => 0, 'discount' => 0, 'net' => 0, 'service_charge' => 0, 'tax' => 0, 'total' => 0],
            'tenders' => [
                ['tender' => 'cash', 'count' => 0, 'refunded' => 0],
                ['tender' => 'card', 'count' => 0, 'refunded' => 0],
                ['tender' => 'duitnow', 'count' => 0, 'refunded' => 0],
                ['tender' => 'ewallet', 'count' => 0, 'refunded' => 0],
            ],
        ],
        'drawers' => [
            // 20000 + 2500 - 1000 = 21500; counted 21490.
            ['drawer_session_id' => $drawer1, 'counter' => $counter(1), 'status' => 'counted', 'opening_float' => 20000, 'floats_added' => 0, 'cash_sales' => 2500, 'cash_refunds' => 0, 'pickups' => 1000, 'expected' => 21500, 'counted' => 21490, 'variance' => -10, 'variance_reason' => 'Coins short'],
            ['drawer_session_id' => $drawer2, 'counter' => $counter(2), 'status' => 'counted', 'opening_float' => 10000, 'floats_added' => 0, 'cash_sales' => 0, 'cash_refunds' => 0, 'pickups' => 0, 'expected' => 10000, 'counted' => 10000, 'variance' => 0, 'variance_reason' => null],
        ],
        'cash' => ['expected' => 31500, 'counted' => 31490, 'variance' => -10, 'uncounted' => 0],
        'flagged_orders' => [],
    ]);

    // The day is closed on the feed, and the device carries on to the next.
    $change = collect(readChanges($this->token, $cursor)->json('changes'))->sole();
    expect($change['type'])->toBe('business_day')
        ->and($change['document'])->toMatchArray(['business_date' => '2026-12-10', 'status' => 'closed', 'closed_by' => $this->farid->id])
        ->and(terminal('GET', 'device', $this->token)->json('business_day'))->toMatchArray(['business_date' => '2026-12-10', 'status' => 'closed'])
        ->and(terminal('GET', 'business-days/2026-12-10/z-reports', $this->token2)->assertOk()->json('data'))->toBe([$z]);

    // Each counter's summary adds up to the day's.
    $one = terminal('GET', 'reports/summary?'.http_build_query(['date' => '2026-12-10', 'counter' => $this->counter->id]), $this->token)->assertOk()->json();
    $two = terminal('GET', 'reports/summary?'.http_build_query(['date' => '2026-12-10', 'counter' => $this->counter2->id]), $this->token)->assertOk()->json();
    expect($one['counter'])->toBe($counter(1))
        ->and([$one['sales']['total'], $two['sales']['total']])->toBe([3753, 3752])
        ->and([$one['orders']['cancelled'], $two['orders']['cancelled']])->toBe([0, 1])
        ->and([$one['payments']['collected'], $two['payments']['collected']])->toBe([3751, 3752])
        ->and(array_column($one['drawers'], 'drawer_session_id'))->toBe([$drawer1])
        ->and(terminal('GET', 'reports/summary?date=2026-12-10', $this->token)->json())->toBe($z['summary']);
});

test('the end of day lists what blocks the close; a close without a reason is refused, then closed with one', function () {
    $drawerId = (string) Str::uuid7();
    $open = (string) Str::uuid7();
    $clockEntry = (string) Str::uuid7();
    sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        drawerOpened(2, $drawerId, 20000),
        envelope(3, 'StaffClockedIn', ['clock_entry_id' => $clockEntry]),
        ...openWith(4, $open, [soldLine($this->wedges, 2)], 1),
    ])->assertOk();

    $endOfDay = terminal('GET', 'business-days/2026-12-10/end-of-day', $this->token)->assertOk()->json();

    expect($endOfDay['business_date'])->toBe('2026-12-10')
        ->and($endOfDay['status'])->toBe('open')
        ->and($endOfDay['checks'][0])->toBe(['code' => 'orders_cleared', 'blocking' => true, 'passed' => false, 'count' => 1, 'total' => 2502, 'items' => [
            ['order_id' => $open, 'display_number' => 'T1-0001', 'status' => 'open', 'total' => 2502],
        ], 'note' => null])
        ->and($endOfDay['checks'][1])->toBe(['code' => 'kitchen_cleared', 'blocking' => true, 'passed' => true, 'count' => 0, 'total' => null, 'items' => [], 'note' => null])
        ->and($endOfDay['checks'][2])->toMatchArray(['code' => 'drawers_counted', 'passed' => false, 'count' => 1, 'total' => 20000])
        ->and($endOfDay['checks'][2]['items'][0])->toMatchArray(['drawer_session_id' => $drawerId, 'expected' => 20000])
        ->and($endOfDay['checks'][3])->toMatchArray(['code' => 'staff_clocked_out', 'passed' => false, 'count' => 1])
        ->and($endOfDay['checks'][3]['items'][0])->toMatchArray(['clock_entry_id' => $clockEntry, 'staff_id' => $this->aisyah->id, 'name' => 'Aisyah R.'])
        ->and($endOfDay['summary']['orders']['completed'])->toBe(0);

    $blocked = assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->farid->id), 409, 'end_of_day_blocked');
    expect(array_column($blocked->json('checks'), 'code'))->toBe(['orders_cleared', 'drawers_counted', 'staff_clocked_out'])
        ->and(CurrentTenant::run(3, fn () => [BusinessDay::query()->sole()->status->value, ZReport::query()->count()]))->toBe(['open', 0]);

    $z = closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Kitchen closed early'])->assertCreated()->json();

    // The drawer still open is in no Z-report yet; the open order is not a sale.
    expect($z['reason'])->toBe('Kitchen closed early')
        ->and(array_column($z['checks'], 'passed'))->toBe([false, true, false, false, true, true])
        ->and($z['summary']['drawers'])->toBe([])
        ->and($z['summary']['sales']['total'])->toBe(0);
});

test('a close needs a manager: their own, or as an approval', function () {
    sendCommands($this->token, [byManager(envelope(1, 'BusinessDayOpened', []))])->assertOk();
    $kitchen = staffMember($this->outlet, ['code' => 'HH-0200', 'role' => Role::KitchenCrew]);
    $elsewhere = staffMember(outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2']), ['code' => 'HH-0300', 'role' => Role::OutletManager]);
    $approval = fn (string $staffId) => ['approval' => ['staff_id' => $staffId, 'permission' => 'close_business_day']];

    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->aisyah->id), 403, 'manager_approval_required');
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->aisyah->id, $approval($kitchen->id)), 403, 'manager_approval_required');
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->aisyah->id, $approval($elsewhere->id)), 403, 'manager_approval_required');
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->aisyah->id, $approval((string) Str::uuid())), 403, 'manager_approval_required');
    CurrentTenant::run(3, fn () => $this->farid->forceFill(['active' => false])->save());
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->farid->id), 403, 'manager_approval_required');
    CurrentTenant::run(3, fn () => $this->farid->forceFill(['active' => true])->save());

    expect(CurrentTenant::run(3, fn () => BusinessDay::query()->sole()->status->value))->toBe('open');

    $z = closeBusinessDay($this->token, '2026-12-10', $this->aisyah->id, $approval($this->farid->id))->assertCreated()->json();

    expect($z['closed_by'])->toBe($this->aisyah->id)
        ->and($z['approval'])->toBe(['staff_id' => $this->farid->id, 'permission' => 'close_business_day']);
});

test('a close answered twice with its key is the same Z-report; a second close is day_already_closed', function () {
    sendCommands($this->token, [byManager(envelope(1, 'BusinessDayOpened', []))])->assertOk();
    $key = (string) Str::uuid7();

    $first = closeBusinessDay($this->token, '2026-12-10', $this->farid->id, idempotencyKey: $key)->assertCreated();
    $again = closeBusinessDay($this->token, '2026-12-10', $this->farid->id, idempotencyKey: $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($again->json())->toBe($first->json())
        ->and(CurrentTenant::run(3, fn () => ZReport::query()->count()))->toBe(1);
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->farid->id), 409, 'day_already_closed');
    assertProblem(terminal('POST', 'business-days/2026-12-10/close', $this->token, ['staff_id' => $this->farid->id]), 400, 'invalid_request');
});

test('a paid takeaway still in the kitchen blocks the close until its round is collected, or a manager closes with a reason', function () {
    $orderId = (string) Str::uuid7();
    $roundId = (string) Str::uuid7();
    $line = soldLine($this->wedges, 2);
    $bill = takeawayBill(2360);
    sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        ...openWith(2, $orderId, [$line], 1),
        paymentTaken(4, $orderId, 'card', $bill['total']),
        envelope(5, 'RoundSent', ['order_id' => $orderId, 'round_id' => $roundId, 'line_ids' => [$line['line_id']]]),
        envelope(6, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
        envelope(7, 'RoundStatusSet', ['order_id' => $orderId, 'round_id' => $roundId, 'status' => 'preparing']),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 7, 'accepted'));

    $checks = terminal('GET', 'business-days/2026-12-10/end-of-day', $this->token)->assertOk()->json('checks');
    expect(array_column($checks, 'code'))->toBe(['orders_cleared', 'kitchen_cleared', 'drawers_counted', 'staff_clocked_out', 'cash_pickups', 'card_settlement'])
        ->and($checks[0]['passed'])->toBeTrue()
        ->and($checks[1])->toBe(['code' => 'kitchen_cleared', 'blocking' => true, 'passed' => false, 'count' => 1, 'total' => null, 'items' => [
            ['order_id' => $orderId, 'display_number' => 'T1-0001', 'round_id' => $roundId, 'status' => 'preparing'],
        ], 'note' => null]);

    $blocked = assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->farid->id), 409, 'end_of_day_blocked');
    expect(array_column($blocked->json('checks'), 'code'))->toBe(['kitchen_cleared']);

    // Collected: the kitchen is clear.
    sendCommands($this->token, [envelope(8, 'RoundStatusSet', ['order_id' => $orderId, 'round_id' => $roundId, 'status' => 'collected'])])->assertOk();
    expect(terminal('GET', 'business-days/2026-12-10/end-of-day', $this->token)->json('checks.1'))->toMatchArray(['code' => 'kitchen_cleared', 'passed' => true, 'count' => 0, 'items' => []]);

    // The Undo puts it back on the board; a manager closes all the same, with a reason.
    sendCommands($this->token, [envelope(9, 'RoundUncollected', ['order_id' => $orderId, 'round_id' => $roundId])])->assertOk();
    $z = closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Order left at the pass'])->assertCreated()->json();
    expect($z['reason'])->toBe('Order left at the pass')
        ->and($z['checks'][1])->toMatchArray(['code' => 'kitchen_cleared', 'passed' => false, 'count' => 1])
        ->and($z['checks'][1]['items'][0])->toMatchArray(['round_id' => $roundId, 'status' => 'ready']);
});

test('a day never opened is day_not_open; a date no calendar has is not found', function () {
    assertProblem(closeBusinessDay($this->token, '2026-12-10', $this->farid->id), 404, 'day_not_open');
    assertProblem(terminal('GET', 'business-days/2026-12-10/end-of-day', $this->token), 404, 'day_not_open');
    assertProblem(terminal('GET', 'business-days/2026-12-10/z-reports', $this->token), 404, 'day_not_open');
    assertProblem(terminal('GET', 'business-days/2026-02-30/end-of-day', $this->token), 404, 'not_found');
    assertProblem(terminal('GET', 'business-days/yesterday/end-of-day', $this->token), 404, 'not_found');
});

test('a late sale under a closed day is applied, flagged, and counted in a supplementary Z-report; the first never changes', function () {
    sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        ...wedgesSold(2, 1, 1, 'card'),
    ])->assertOk();
    $first = closeBusinessDay($this->token, '2026-12-10', $this->farid->id)->assertCreated()->json();

    // Counter 2 was offline all evening: its sale, 2 wedges in cash (RM25.02, rounded to RM25.00), comes after.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 23:30:00', 'Asia/Kuala_Lumpur'));
    $late = (string) Str::uuid7();
    $response = sendCommands($this->token2, wedgesSold(1, 1, 2, 'cash', -2, 3000, $late))->assertOk();

    expect(statuses($response))->toBe(array_fill(0, 4, 'accepted'));

    $reports = terminal('GET', 'business-days/2026-12-10/z-reports', $this->token)->assertOk()->json('data');
    $second = $reports[1];

    expect($reports)->toHaveCount(2)
        ->and($reports[0])->toBe($first)
        ->and(collect($second)->only('number', 'sequence', 'supplementary_of', 'closed_by', 'approval', 'reason', 'checks')->all())->toBe([
            'number' => 'Z-20261210-02',
            'sequence' => 2,
            'supplementary_of' => 'Z-20261210-01',
            'closed_by' => null,
            'approval' => null,
            'reason' => null,
            'checks' => [],
        ])
        ->and($second['summary']['sales']['total'])->toBe(2502)
        ->and($second['summary']['payments'])->toBe(['count' => 1, 'amount' => 2502, 'rounding' => -2, 'collected' => 2500])
        // No drawer was open at counter 2, so the cash is flagged too.
        ->and($second['summary']['flagged_orders'])->toBe([
            ['order_id' => $late, 'display_number' => 'T2-0001', 'status' => 'completed', 'flags' => ['after_day_close', 'cash_without_drawer']],
        ])
        ->and($first['summary']['sales']['total'])->toBe(1251)
        ->and(CurrentTenant::run(3, fn () => Order::query()->findOrFail($late)->document['flags'][0]))
        ->toMatchArray(['code' => 'after_day_close', 'detail' => ['business_date' => '2026-12-10']]);

    // A command that brings nothing new to the day's figures issues no report.
    sendCommands($this->token2, [receiptRequested(5, $late, 'print')])->assertOk();
    expect(CurrentTenant::run(3, fn () => ZReport::query()->count()))->toBe(2);
});

test('a drawer counted after the close is counted in the supplementary Z-report', function () {
    $drawerId = (string) Str::uuid7();
    sendCommands($this->token, [byManager(envelope(1, 'BusinessDayOpened', [])), drawerOpened(2, $drawerId, 20000)])->assertOk();
    closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Drawer counted after'])->assertCreated();

    sendCommands($this->token, [drawerCounted(3, $drawerId, 20000)])->assertOk();

    $second = terminal('GET', 'business-days/2026-12-10/z-reports', $this->token)->json('data.1');
    expect($second['number'])->toBe('Z-20261210-02')
        ->and($second['summary']['drawers'][0])->toMatchArray(['drawer_session_id' => $drawerId, 'expected' => 20000, 'counted' => 20000, 'variance' => 0])
        ->and($second['summary']['cash'])->toBe(['expected' => 20000, 'counted' => 20000, 'variance' => 0, 'uncounted' => 0]);
});

test('order numbers start again each business day', function () {
    sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        ...openWith(2, (string) Str::uuid7(), [soldLine($this->wedges)], 1),
        ...openWith(4, (string) Str::uuid7(), [soldLine($this->wedges)], 2),
    ])->assertOk();
    closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Open orders carried'])->assertCreated();

    expect(terminal('GET', 'device', $this->token)->json())->toMatchArray([
        'business_day' => ['id' => BusinessDay::query()->withoutGlobalScopes()->sole()->id, 'business_date' => '2026-12-10', 'status' => 'closed'],
    ])->and(terminal('GET', 'device', $this->token)->json('counter.last_order_number'))->toBe(2);

    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00:00', 'Asia/Kuala_Lumpur'));
    $next = (string) Str::uuid7();
    sendCommands($this->token, [
        byManager(envelope(6, 'BusinessDayOpened', [])),
        ...openWith(7, $next, [soldLine($this->wedges)], 1),
    ])->assertOk();

    expect(CurrentTenant::run(3, fn () => Order::query()->findOrFail($next)->only('display_number', 'business_date', 'flagged')))
        ->toMatchArray(['display_number' => 'T1-0001', 'flagged' => false])
        ->and(terminal('GET', 'device', $this->token)->json('business_day'))->toMatchArray(['business_date' => '2026-12-11', 'status' => 'open'])
        ->and(terminal('GET', 'device', $this->token)->json('counter.last_order_number'))->toBe(1);
});

test('a sale under a day the outlet never opened opens it, flagged', function () {
    sendCommands($this->token, openWith(1, (string) Str::uuid7(), [soldLine($this->wedges)], 1))->assertOk();

    $day = CurrentTenant::run(3, fn () => BusinessDay::query()->sole());
    expect($day->date())->toBe('2026-12-10')
        ->and($day->status->value)->toBe('open')
        ->and($day->document['flags'])->toBe([['code' => 'day_opened_by_record', 'detail' => ['command_type' => 'OrderOpened'], 'command_id' => $day->document['flags'][0]['command_id']]])
        ->and(readChanges($this->token)->json('changes.*.type'))->toBe(['business_day', 'order']);
});

test('another outlet\'s day, reports and counters are its own; another Tenant\'s never reached', function () {
    sendCommands($this->token, [byManager(envelope(1, 'BusinessDayOpened', [])), ...wedgesSold(2, 1, 1, 'card')])->assertOk();
    closeBusinessDay($this->token, '2026-12-10', $this->farid->id)->assertCreated();
    [, $airportToken] = pairedDevice(counter($klia = outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2'])));
    $kopiLane = outlet(4, ['code' => 'KL1', 'name' => 'Kopi Lane Bangsar']);
    [, $kopiToken] = pairedDevice(counter($kopiLane));

    assertProblem(terminal('GET', 'business-days/2026-12-10/z-reports', $airportToken), 404, 'day_not_open');
    assertProblem(terminal('GET', 'business-days/2026-12-10/end-of-day', $kopiToken), 404, 'day_not_open');
    assertProblem(terminal('GET', 'reports/summary?'.http_build_query(['date' => '2026-12-10', 'counter' => $this->counter->id]), $airportToken), 422, 'validation_failed');
    expect(terminal('GET', 'reports/summary?date=2026-12-10', $airportToken)->assertOk()->json('sales.total'))->toBe(0)
        ->and(terminal('GET', 'reports/summary?date=2026-12-10', $kopiToken)->json('orders.completed'))->toBe(0)
        ->and(admin('GET', "outlets/{$klia->id}/business-days")->assertOk()->json('data'))->toBe([]);
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/business-days", tenantId: 4), 404, 'not_found');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/business-days/2026-12-10/z-reports", tenantId: 4), 404, 'not_found');
});

test('the Back Office reads an outlet\'s business days, their Z-reports and drawer sessions', function () {
    $drawerId = (string) Str::uuid7();
    sendCommands($this->token, [
        byManager(envelope(1, 'BusinessDayOpened', [])),
        drawerOpened(2, $drawerId, 20000),
        envelope(3, 'FloatAdded', ['drawer_session_id' => $drawerId, 'amount' => 5000, 'reason' => 'Short of small notes']),
        drawerCounted(4, $drawerId, 25000),
    ])->assertOk();
    $z = closeBusinessDay($this->token, '2026-12-10', $this->farid->id)->assertCreated()->json();
    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00:00', 'Asia/Kuala_Lumpur'));
    sendCommands($this->token, [byManager(envelope(5, 'BusinessDayOpened', []))])->assertOk();

    expect(admin('GET', "outlets/{$this->outlet->id}/business-days")->assertOk()->json('data.*.business_date'))->toBe(['2026-12-11', '2026-12-10'])
        ->and(admin('GET', "outlets/{$this->outlet->id}/business-days?before=2026-12-11")->json('data.*.status'))->toBe(['closed'])
        ->and(admin('GET', "outlets/{$this->outlet->id}/business-days?limit=1")->json('data.*.business_date'))->toBe(['2026-12-11'])
        ->and(admin('GET', "outlets/{$this->outlet->id}/business-days/2026-12-10/z-reports")->assertOk()->json('data'))->toBe([$z])
        ->and(admin('GET', "outlets/{$this->outlet->id}/business-days/2026-12-11/z-reports")->json('data'))->toBe([]);

    $drawer = admin('GET', "outlets/{$this->outlet->id}/business-days/2026-12-10/drawer-sessions")->assertOk()->json('data.0');
    expect($drawer)->toMatchArray(['id' => $drawerId, 'counter_id' => $this->counter->id, 'status' => 'counted', 'expected' => 25000, 'counted' => 25000, 'variance' => 0])
        ->and(array_column($drawer['movements'], 'kind'))->toBe(['opening_float', 'float_added', 'count'])
        // Aisyah added the float without a manager.
        ->and(array_column($drawer['flags'], 'code'))->toBe(['approval_missing']);
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/business-days/2026-12-09/drawer-sessions"), 404, 'not_found');
});

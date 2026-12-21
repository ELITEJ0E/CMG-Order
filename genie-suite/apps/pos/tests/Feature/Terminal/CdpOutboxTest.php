<?php

use App\Domain\Staff\Role;
use App\Models\CdpOutboxRow;
use App\Models\Change;
use App\Models\DeviceCommand;
use App\Models\Item;
use App\Models\MemberCapture;
use App\Models\Order;
use App\Outbox\OutboxStatus;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\CdpContract;
use Tests\Support\FakeCdp;

/*
 * The events for the CDP (B11): queued with the order after each accepted command for a Tenant with the CDP, sent by
 * DeliverCdpEvents in order, retried by row, parked while the CDP refuses the Tenant, and given up after 7 days. A
 * capture's phone and consent live in member_captures only until the CDP has the order. Every event sent is held to
 * the CDP's own schemas (apps/cdp, read in place).
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->cdp = fakeCdp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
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
});

afterEach(function () {
    foreach ($this->cdp->events() as $event) {
        CdpContract::assertEvent($event);
    }
});

/**
 * A takeaway of `$quantity` wedges (RM11.80 each, 6 % SST) paid by card and completed, `$between` sent after it
 * opens: the commands from the sequence on, with the order's, its line's and its payment's IDs.
 *
 * @param  list<Closure(int, string): array<string, mixed>>  $between  each given its sequence and the order's ID
 * @return array{order: string, line: string, payment: string, bill: array<string, int>, commands: list<array<string, mixed>>, next: int}
 */
function cardSale(int $sequence, int $quantity = 2, array $between = [], int $number = 421): array
{
    $orderId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity);
    $bill = takeawayBill(1180 * $quantity);
    $commands = openWith($sequence, $orderId, [$line], $number);
    $next = $sequence + 2;
    foreach ($between as $command) {
        $commands[] = $command($next++, $orderId);
    }
    $payment = paymentTaken($next++, $orderId, 'card', $bill['total']);
    $commands[] = $payment;
    $commands[] = envelope($next++, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]);

    return ['order' => $orderId, 'line' => $line['line_id'], 'payment' => $payment['payload']['payment_id'], 'bill' => $bill, 'commands' => $commands, 'next' => $next];
}

/** @return list<CdpOutboxRow> */
function outboxRows(): array
{
    return CdpOutboxRow::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
}

/** The sweep the scheduler runs every minute. */
function sweepOutbox(): void
{
    test()->artisan('pos:cdp-outbox')->assertSuccessful();
}

test('a sale with a linked member is sent once completed, and the order holds the member\'s ID', function () {
    $sale = cardSale(1, between: [fn (int $sequence, string $orderId) => memberLinked($sequence, $orderId)]);
    $cursor = readChanges($this->token)->json('next_cursor');

    expect(statuses(sendCommands($this->token, $sale['commands'])->assertOk()))->toBe(array_fill(0, 5, 'accepted'));

    [$row] = outboxRows();
    $order = CurrentTenant::run(3, fn () => Order::query()->findOrFail($sale['order']));
    expect([$row->event_type, $row->status, $row->order_version, $row->attempts])->toBe(['OrderCompleted', OutboxStatus::Delivered, $order->revision, 0])
        ->and($order->member_id)->toBe(FakeCdp::MEMBER_ID)
        ->and($order->document['member'])->toMatchArray(['member_id' => FakeCdp::MEMBER_ID, 'captured' => false, 'linked_by' => $this->aisyah->id])
        ->and(collect(readChanges($this->token, $cursor)->json('changes'))->where('id', $sale['order'])->last()['document']['member']['member_id'])->toBe(FakeCdp::MEMBER_ID);

    [$event] = $this->cdp->events();
    expect($event)->toMatchArray([
        'event_id' => $row->event_id,
        'event_type' => 'OrderCompleted',
        'event_version' => 1,
        'tenant_id' => '3',
        'producer' => 'genie-pos',
    ])
        ->and($event['data'])->toMatchArray([
            'pos_order_id' => $sale['order'],
            'order_version' => $order->revision,
            'outlet_id' => $this->outlet->id,
            'business_date' => '2026-12-10',
            'captured_offline' => false,
            'channel' => 'pos',
            'order_type' => 'takeaway',
            'member' => ['member_id' => FakeCdp::MEMBER_ID],
            'totals' => ['gross' => 2360, 'promotion_discount' => 0, 'service_charge' => 0, 'tax' => 142, 'collected' => 2502, 'currency' => 'MYR'],
            'payments' => [['method' => 'card', 'provider' => null, 'amount' => 2502]],
        ]);

    $call = $this->cdp->calls('events')[0];
    expect($call->header('Genie-Tenant-Id'))->toBe(['3'])
        ->and($call->header('Idempotency-Key')[0])->toStartWith('pos-events:')
        ->and(Str::isUuid($call->header('Genie-Request-Id')[0]))->toBeTrue();
});

test('a walk-in sale is sent too, with no member', function () {
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();

    expect($this->cdp->events()[0]['data']['member'])->toBeNull();
});

test('a payment\'s provider reaches the CDP as its name as sold, not its code (B4b)', function () {
    $orderId = (string) Str::uuid7();
    $bill = takeawayBill(2360);

    sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        paymentTaken(3, $orderId, 'ewallet', $bill['total'], more: ['provider' => 'tng_ewallet', 'provider_name' => "Touch 'n Go eWallet", 'reference' => 'TXN-88213097']),
        envelope(4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk();

    expect($this->cdp->events()[0]['data']['payments'])->toEqual([['method' => 'ewallet', 'provider' => "Touch 'n Go eWallet", 'amount' => 2502]]);
});

test('a capture sends the phone and consent with the sale, then forgets them; no command keeps them', function () {
    $sale = cardSale(1, between: [fn (int $sequence, string $orderId) => memberCaptured($sequence, $orderId, '+60123456789', ['sms' => true, 'email' => false, 'whatsapp' => true], 'Aina', 'aina@example.com')]);
    $refused = memberCaptured($sale['next'], (string) Str::uuid7(), '+60198765432');

    $response = sendCommands($this->token, [...$sale['commands'], $refused])->assertOk();

    expect(statuses($response))->toBe([...array_fill(0, 5, 'accepted'), 'rejected']);
    [$event] = $this->cdp->events();
    expect($event['data']['captured_offline'])->toBeTrue()
        ->and($event['data']['member'])->toBe([
            'phone' => '+60123456789',
            'first_name' => 'Aina',
            'email' => 'aina@example.com',
            'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true],
            'asked_by' => ['pos_staff_id' => $this->aisyah->id],
        ])
        ->and(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(outboxRows()[0]->payload['member'])->toBe(['capture' => $sale['commands'][2]['command_id']]);

    $stored = DeviceCommand::query()->withoutGlobalScopes()->where('type', 'MemberCaptured')->get()->map(fn (DeviceCommand $command) => $command->envelope['payload']);
    expect($stored)->toHaveCount(2)
        ->and($stored->every(fn (array $payload) => $payload['phone'] === null && $payload['first_name'] === null && $payload['email'] === null))->toBeTrue()
        ->and($stored->first()['consent'])->toBe(['sms' => true, 'email' => false, 'whatsapp' => true])
        ->and(json_encode(DB::table('orders')->pluck('document')))->not->toContain('60123456789')
        ->and(json_encode(Change::query()->withoutGlobalScopes()->pluck('document')))->not->toContain('60123456789');
});

test('a capture is kept, encrypted, until the order completes', function () {
    $orderId = (string) Str::uuid7();
    sendCommands($this->token, [...openWith(1, $orderId, [soldLine($this->wedges)]), memberCaptured(3, $orderId)])->assertOk();

    $capture = CurrentTenant::run(3, fn () => MemberCapture::query()->sole());
    expect([$capture->order_id, $capture->phone, $capture->first_name, $capture->asked_by])->toBe([$orderId, '+60123456789', 'Aina', $this->aisyah->id])
        ->and(DB::table('member_captures')->value('phone'))->not->toContain('60123456789')
        ->and(outboxRows())->toBe([])
        ->and($this->cdp->calls())->toBe([]);
});

test('a member linked after the sale re-sends it at a later version, until the business day closes', function () {
    $sale = cardSale(1);
    sendCommands($this->token, $sale['commands'])->assertOk();

    sendCommands($this->token, [memberLinked($sale['next'], $sale['order'])])->assertOk()->assertJsonPath('results.0.status', 'accepted');

    [$first, $second] = $this->cdp->events();
    expect($second['data']['order_version'])->toBeGreaterThan($first['data']['order_version'])
        ->and($first['data']['member'])->toBeNull()
        ->and($second['data']['member'])->toBe(['member_id' => FakeCdp::MEMBER_ID])
        ->and($second['event_id'])->not->toBe($first['event_id']);

    sendCommands($this->token, [envelope($sale['next'] + 1, 'DrawerCounted', ['drawer_session_id' => $this->drawerId, 'counted' => 20000, 'reason' => null], $this->farid->id)])->assertOk();
    terminal('POST', 'business-days/2026-12-10/close', $this->token, ['staff_id' => $this->farid->id], ['Idempotency-Key' => (string) Str::uuid7()])->assertCreated();

    sendCommands($this->token, [memberLinked($sale['next'] + 2, $sale['order'], (string) Str::uuid())])
        ->assertOk()
        ->assertJsonPath('results.0.code', 'member_window_closed');
    expect($this->cdp->events())->toHaveCount(2);
});

test('a reprint after the sale sends nothing again', function () {
    $sale = cardSale(1);
    sendCommands($this->token, $sale['commands'])->assertOk();

    sendCommands($this->token, [receiptRequested($sale['next'], $sale['order'], 'print')])->assertOk()->assertJsonPath('results.0.status', 'accepted');

    expect(outboxRows())->toHaveCount(1)->and($this->cdp->calls('events'))->toHaveCount(1);
});

test('a line refund is sent as OrderRefunded, and a payment paid back after the sale re-sends the sale', function () {
    $orderId = (string) Str::uuid7();
    $line = soldLine($this->wedges, 3);
    $bill = takeawayBill(3540);
    $card = paymentTaken(3, $orderId, 'card', $bill['total']);
    $extra = paymentTaken(4, $orderId, 'card', 1000);
    $refundId = (string) Str::uuid7();
    sendCommands($this->token, [
        ...openWith(1, $orderId, [$line]),
        // RM37.52 by card, and RM10 more on another card by mistake.
        $card,
        $extra,
        envelope(5, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
        // The RM10 paid back: the sale held less than it did.
        envelope(6, 'PaymentRefunded', ['order_id' => $orderId, 'refund_id' => (string) Str::uuid7(), 'payment_id' => $extra['payload']['payment_id'], 'tender' => 'card', 'amount' => 1000, 'rounding' => 0, 'reason' => 'Paid in error'], $this->farid->id),
        // 2 of the 3 wedges back: RM23.60 and 212 × 2/3 = 141.33 → 141 of the SST.
        envelope(7, 'OrderRefunded', [
            'order_id' => $orderId,
            'refund_id' => $refundId,
            'lines' => [['line_id' => $line['line_id'], 'quantity' => 2]],
            'bill' => ['gross' => 2360, 'discount' => 0, 'net' => 2360, 'service_charge' => 0, 'tax' => 141, 'total' => 2501],
            'payments' => [['payment_id' => $card['payload']['payment_id'], 'tender' => 'card', 'amount' => 2501, 'rounding' => 0]],
            'reason' => 'Order prepared wrongly',
            'business_date' => null,
        ], $this->farid->id),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 7, 'accepted'));

    [$completed, $resent, $refunded] = $this->cdp->events();
    expect(array_column($this->cdp->events(), 'event_type'))->toBe(['OrderCompleted', 'OrderCompleted', 'OrderRefunded'])
        ->and(array_column($completed['data']['payments'], 'amount'))->toBe([3752, 1000])
        ->and(array_column($resent['data']['payments'], 'amount'))->toBe([3752])
        ->and($resent['data']['totals']['collected'])->toBe(3752)
        ->and($refunded['data'])->toEqual([
            'pos_order_id' => $orderId,
            'order_version' => $refunded['data']['order_version'],
            'lines' => [['line_id' => $line['line_id'], 'qty' => 2, 'amount' => 2501]],
            'refund_total' => 2501,
        ])
        ->and(outboxRows()[2]->refund_id)->toBe($refundId);
});

test('a void and a cancel send nothing, and forget the order\'s capture', function () {
    [$voided, $cancelled] = [(string) Str::uuid7(), (string) Str::uuid7()];

    sendCommands($this->token, [
        ...openWith(1, $voided, [soldLine($this->wedges)], 1),
        memberCaptured(3, $voided),
        envelope(4, 'OrderVoided', ['order_id' => $voided, 'reason' => 'Customer left'], approval: ['staff_id' => $this->farid->id, 'permission' => 'void_unpaid_order']),
        ...openWith(5, $cancelled, [soldLine($this->wedges)], 2),
        memberCaptured(7, $cancelled, '+60198765432'),
        envelope(8, 'OrderCancelled', ['order_id' => $cancelled, 'reason' => 'Customer changed mind']),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 8, 'accepted'));

    expect(outboxRows())->toBe([])
        ->and(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($this->cdp->calls())->toBe([]);
});

test('a capture replaced by a linked member is forgotten', function () {
    $orderId = (string) Str::uuid7();

    sendCommands($this->token, [...openWith(1, $orderId, [soldLine($this->wedges)]), memberCaptured(3, $orderId), memberLinked(4, $orderId)])->assertOk();

    expect(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('with the CDP down, rows back off, a refund waits behind its sale, and after 7 days they are given up until retried', function () {
    Log::spy();
    $this->cdp->unreachable();
    $sale = cardSale(1, between: [fn (int $sequence, string $orderId) => memberCaptured($sequence, $orderId)]);
    sendCommands($this->token, $sale['commands'])->assertOk();

    expect(outboxRows()[0]->only('attempts', 'status'))->toBe(['attempts' => 1, 'status' => OutboxStatus::Pending])
        ->and(outboxRows()[0]->next_attempt_at->getTimestamp())->toBe(now()->addMinute()->getTimestamp());

    $this->travel(30)->seconds();
    sendCommands($this->token, [envelope($sale['next'], 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => (string) Str::uuid7(),
        'lines' => [['line_id' => $sale['line'], 'quantity' => 1]],
        'bill' => ['gross' => 1180, 'discount' => 0, 'net' => 1180, 'service_charge' => 0, 'tax' => 71, 'total' => 1251],
        'payments' => [['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => 1251, 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
        'business_date' => null,
    ], $this->farid->id)])->assertOk()->assertJsonPath('results.0.status', 'accepted');

    // The refund is due, but its sale is not yet: neither is sent.
    expect($this->cdp->calls('events'))->toHaveCount(0)
        ->and(array_column(array_map(fn (CdpOutboxRow $row) => $row->toArray(), outboxRows()), 'attempts'))->toBe([1, 0]);

    $this->travel(31)->seconds();
    sweepOutbox();
    expect(array_column(array_map(fn (CdpOutboxRow $row) => $row->toArray(), outboxRows()), 'attempts'))->toBe([2, 1])
        ->and(outboxRows()[0]->next_attempt_at->getTimestamp())->toBe(now()->addMinutes(2)->getTimestamp());

    $this->travel(2)->minutes();
    sweepOutbox();
    expect(outboxRows()[0]->attempts)->toBe(3)
        ->and(outboxRows()[0]->next_attempt_at->getTimestamp())->toBe(now()->addMinutes(4)->getTimestamp());

    $this->travel(7)->days();
    sweepOutbox();
    expect(array_map(fn (CdpOutboxRow $row) => $row->status, outboxRows()))->toBe([OutboxStatus::Failed, OutboxStatus::Failed])
        ->and(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0);
    Log::shouldHaveReceived('critical')->twice();

    $this->cdp->reachable();
    $this->artisan('pos:cdp-outbox-retry')->expectsOutputToContain('2 event(s)')->assertSuccessful();

    expect(array_map(fn (CdpOutboxRow $row) => $row->status, outboxRows()))->toBe([OutboxStatus::Delivered, OutboxStatus::Delivered])
        ->and(array_column($this->cdp->events(), 'event_type'))->toBe(['OrderCompleted', 'OrderRefunded'])
        // The capture was forgotten when it was given up: the sale goes as a walk-in.
        ->and($this->cdp->events()[0]['data']['member'])->toBeNull();
});

test('backing off waits at most an hour, or the CDP\'s Retry-After when longer', function () {
    $this->cdp->refuse(503, 'unavailable');
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();

    CdpOutboxRow::query()->withoutGlobalScopes()->update(['attempts' => 9]);
    $this->travel(1)->minutes();
    sweepOutbox();
    expect(outboxRows()[0]->next_attempt_at->getTimestamp())->toBe(now()->addHour()->getTimestamp());

    $this->cdp->refuse(429, 'too_many_requests', ['Retry-After' => '7200']);
    $this->travel(1)->hours();
    sweepOutbox();
    expect(outboxRows()[0]->next_attempt_at->getTimestamp())->toBe(now()->addHours(2)->getTimestamp());
});

test('an event the CDP rejects is not sent again, its capture forgotten, and logged', function () {
    Log::spy();
    $this->cdp->results(['rejected']);
    sendCommands($this->token, cardSale(1, between: [fn (int $sequence, string $orderId) => memberCaptured($sequence, $orderId)])['commands'])->assertOk();

    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Rejected)
        ->and(outboxRows()[0]->last_error)->toBe('rejected schema_invalid')
        ->and(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0);
    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => ($context['cdp_code'] ?? null) === 'schema_invalid' && $context['errors'] === ['data.lines'])->once();

    $this->travel(1)->hours();
    sweepOutbox();
    expect($this->cdp->calls('events'))->toHaveCount(1);
});

test('a duplicate is delivered', function () {
    $this->cdp->results(['duplicate']);
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();

    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Delivered);
});

test('events the CDP refuses the Tenant are parked, tried again hourly, and sent once it has the CDP again', function () {
    $this->cdp->refuse(403, 'cdp_not_entitled');
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();
    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Parked);

    sweepOutbox();
    sweepOutbox();
    expect($this->cdp->calls('events'))->toHaveCount(2)
        ->and(outboxRows()[0]->status)->toBe(OutboxStatus::Parked);

    $this->cdp->reachable();
    $this->travel(30)->minutes();
    sweepOutbox();
    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Parked);

    $this->travel(31)->minutes();
    sweepOutbox();
    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Delivered)
        ->and($this->cdp->calls('events'))->toHaveCount(3);
});

test('parked events are given up after 7 days', function () {
    Log::spy();
    $this->cdp->refuse(403, 'cdp_not_entitled');
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();

    $this->travel(7)->days();
    $this->travel(1)->minutes();
    sweepOutbox();

    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Failed);
    Log::shouldHaveReceived('critical')->once();
});

test('events of a Tenant the directory says lost the CDP are parked without a call', function () {
    $this->cdp->unreachable();
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();

    FakeOrganizations::install([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();
    $this->cdp->reachable();
    sweepOutbox();

    expect(outboxRows()[0]->status)->toBe(OutboxStatus::Parked)
        ->and($this->cdp->calls('events'))->toHaveCount(0);
});

test('a Tenant without the CDP queues nothing, and takes no member command', function () {
    $outlet = outlet(4);
    $counter = counter($outlet);
    [$device, $token] = pairedDevice($counter);
    $staff = staffMember($outlet, ['code' => 'KL-0001']);
    openBusinessDay($outlet, $staff);
    $orderId = (string) Str::uuid7();
    $line = soldLine($this->wedges);

    $response = sendCommands($token, [
        envelope(1, 'OrderOpened', ['order_id' => $orderId, 'type' => 'takeaway', 'number' => 1, 'table_id' => null, 'guests' => null], $staff->id),
        envelope(2, 'MemberLinked', ['order_id' => $orderId, 'member_id' => FakeCdp::MEMBER_ID], $staff->id),
    ])->assertOk();

    expect($response->json('results.1.code'))->toBe('members_not_offered')
        ->and(outboxRows())->toBe([])
        ->and($this->cdp->calls())->toBe([]);
});

test('a merged table\'s capture goes with its lines to the target, and is sent with the target\'s sale', function () {
    $counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [, $token2] = pairedDevice($counter2, ['name' => 'Counter 2 tablet']);
    [$t3, $t4] = [floorTable($this->outlet, 'T3'), floorTable($this->outlet, 'T4')];
    [$t3Order, $t4Order] = [(string) Str::uuid7(), (string) Str::uuid7()];
    $wedges = soldLine($this->wedges);
    $aglio = soldLine($this->aglio);

    sendCommands($this->token, [...dineInWith(1, $t3Order, $t3->id, [$wedges], number: 1), memberCaptured(3, $t3Order)])->assertOk();
    sendCommands($token2, dineInWith(1, $t4Order, $t4->id, [$aglio], guests: 2, number: 1))->assertOk();

    $bill = dineInBill(3650);
    sendCommands($this->token, [
        envelope(4, 'OrdersMerged', ['order_id' => $t4Order, 'source_order_id' => $t3Order, 'bill' => $bill]),
    ])->assertOk()->assertJsonPath('results.0.status', 'accepted');

    expect(CurrentTenant::run(3, fn () => MemberCapture::query()->sole()->order_id))->toBe($t4Order);

    sendCommands($this->token, [
        paymentTaken(5, $t4Order, 'card', $bill['total']),
        envelope(6, 'OrderCompleted', ['order_id' => $t4Order, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted']);

    [$event] = $this->cdp->events();
    expect($event['data']['pos_order_id'])->toBe($t4Order)
        ->and($event['data']['order_type'])->toBe('dine_in')
        ->and($event['data']['member']['phone'])->toBe('+60123456789')
        ->and($event['data']['totals']['service_charge'])->toBe($bill['service_charge'])
        ->and(MemberCapture::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('delivered events are pruned after 30 days; pending ones are kept', function () {
    sendCommands($this->token, cardSale(1)['commands'])->assertOk();
    $this->cdp->unreachable();
    sendCommands($this->token, cardSale(5, number: 422)['commands'])->assertOk();

    $this->travel(31)->days();
    $this->artisan('model:prune', ['--model' => [CdpOutboxRow::class]])->assertSuccessful();

    expect(array_map(fn (CdpOutboxRow $row) => $row->status, outboxRows()))->toBe([OutboxStatus::Pending]);
});

test('an event\'s occurred_at is the instant the device completed the order, whatever its offset (B16)', function () {
    // The device sends 09:00:00.000+08:00; the CDP must get 01:00:00.000Z, and the outbox row hold that instant.
    $sale = cardSale(1, between: [fn (int $sequence, string $orderId) => memberLinked($sequence, $orderId)]);
    sendCommands($this->token, $sale['commands'])->assertOk();

    [$row] = outboxRows();
    [$event] = $this->cdp->events();
    expect([$event['occurred_at'], $row->occurred_at->toJSON()])->toBe(['2026-12-10T01:00:00.000Z', '2026-12-10T01:00:00.000000Z']);
});

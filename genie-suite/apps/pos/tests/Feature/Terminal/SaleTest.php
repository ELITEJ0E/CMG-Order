<?php

use App\Domain\Sync\FlagCode;
use App\Models\Change;
use App\Models\DeviceCommand;
use App\Models\Discount;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderDiscount;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Payment;
use App\Models\ReceiptEmail;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use App\Receipts\ReceiptEmailStatus;
use App\Receipts\ReceiptMail;
use App\Receipts\Receipts;
use App\Receipts\SendReceiptEmail;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * A sale through sync (B6): a discount, payments, completion and receipts as a device sends them to POST
 * /sync/commands; the order on the change feed; the receipt email (its address forgotten once sent); and the
 * e-receipt page, GET /r/{token}. The reducer's rules are the shared cases in resources/contracts/sync/cases.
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
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    receiptSettings($this->outlet, 'Hungry House Sdn Bhd');
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
        'discounts' => [['code' => 'STAFF10', 'name' => 'Staff 10%', 'level' => 'bill', 'percent_bp' => 1000]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $this->staff10 = CurrentTenant::run(3, fn () => Discount::query()->sole());
});

/** The outlet's receipt settings: its company, SST number, header and footer. */
function receiptSettings(Outlet $outlet, string $company): void
{
    CurrentTenant::run($outlet->tenant_id, fn () => OutletSettings::of($outlet)->forceFill([
        'company_name' => $company,
        'sst_registration_no' => 'W10-1808-32000123',
        'receipt_header' => "{$outlet->name}\nLot G-12",
        'receipt_footer' => 'Thank you! Come again.',
    ])->save());
}

/**
 * A takeaway of two wedges (RM23.60, SST RM1.42: RM25.02) paid in cash, RM25.00 from RM30, and completed: the
 * commands from the sequence on, five of them.
 */
function cashSale(int $sequence, string $orderId, string $token, int $number = 421): array
{
    return [
        ...openWith($sequence, $orderId, [soldLine(test()->wedges, 2)], $number),
        paymentTaken($sequence + 2, $orderId, 'cash', 2502, -2, 3000),
        envelope($sequence + 3, 'OrderCompleted', ['order_id' => $orderId, 'bill' => takeawayBill(2360), 'receipt_token' => $token]),
    ];
}

function askReceipt(int $sequence, string $orderId, string $kind, ?string $email = null): array
{
    return receiptRequested($sequence, $orderId, $kind, email: $email);
}

test('a takeaway sale: discounted, paid by card and in cash, completed, on the feed, and its e-receipt shown', function () {
    $orderId = (string) Str::uuid7();
    $token = receiptToken();
    // 2 wedges: RM23.60, less 10 % (RM2.36) is RM21.24, SST 6 % RM1.27: RM22.51. RM10 by card, RM12.51 in cash is
    // RM12.50 rounded, from RM20: RM7.50 change.
    $bill = ['gross' => 2360, 'discount' => 236, 'net' => 2124, 'service_charge' => 0, 'tax' => 127, 'total' => 2251];
    $commands = [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        envelope(3, 'DiscountApplied', [
            'order_id' => $orderId, 'discount_id' => $this->staff10->id, 'code' => 'STAFF10', 'name' => 'Staff 10%', 'level' => 'bill',
            'percent_bp' => 1000, 'amount' => null, 'cap' => null, 'category_id' => null, 'line_id' => null, 'bill' => $bill,
        ]),
        paymentTaken(4, $orderId, 'card', 1000, more: ['provider' => 'visa', 'provider_name' => 'Visa', 'approval_code' => '482913', 'trace_number' => '000317', 'reference' => '634512000317']),
        paymentTaken(5, $orderId, 'cash', 1251, -1, 2000),
        envelope(6, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => $token]),
    ];

    $cursor = readChanges($this->token)->json('next_cursor');

    $response = sendCommands($this->token, $commands)->assertOk();

    expect(statuses($response))->toBe(array_fill(0, 6, 'accepted'));

    CurrentTenant::run(3, function () use ($orderId, $token) {
        $order = Order::query()->findOrFail($orderId);

        expect($order->only('status', 'total', 'discount', 'rounding', 'paid', 'receipt_token', 'closed_by', 'flagged', 'revision'))
            ->toBe(['status' => $order->status, 'total' => 2251, 'discount' => 236, 'rounding' => -1, 'paid' => 2250, 'receipt_token' => $token, 'closed_by' => $this->aisyah->id, 'flagged' => false, 'revision' => 6])
            ->and($order->status->value)->toBe('completed')
            ->and($order->closed_at)->not->toBeNull()
            ->and(OrderDiscount::query()->sole()->only('discount_id', 'code', 'taken', 'line_id'))
            ->toBe(['discount_id' => $this->staff10->id, 'code' => 'STAFF10', 'taken' => 236, 'line_id' => null])
            ->and(Payment::query()->orderBy('taken_at')->orderBy('tender')->get()->map->only('tender', 'amount', 'rounding', 'received', 'change', 'provider', 'provider_name')->map(fn ($row) => [...$row, 'tender' => $row['tender']->value])->all())
            ->toEqualCanonicalizing([
                ['tender' => 'card', 'amount' => 1000, 'rounding' => 0, 'received' => null, 'change' => null, 'provider' => 'visa', 'provider_name' => 'Visa'],
                ['tender' => 'cash', 'amount' => 1251, 'rounding' => -1, 'received' => 2000, 'change' => 750, 'provider' => null, 'provider_name' => null],
            ]);
    });

    $changes = readChanges($this->token, $cursor)->assertOk()->json('changes');
    $document = end($changes)['document'];

    // The cash payment changes the drawer it went in, after the order.
    expect(array_column($changes, 'type'))->toBe(['order', 'order', 'order', 'order', 'order', 'drawer_session', 'order'])
        ->and($changes[5]['document'])->toMatchArray(['id' => $this->drawerId, 'cash_sales' => 1250, 'expected' => 21250])
        ->and(array_column($document['payments'], 'drawer_session_id'))->toBe([null, $this->drawerId]);

    expect($document)->toMatchArray(['id' => $orderId, 'status' => 'completed', 'receipt_token' => $token, 'closed_by' => $this->aisyah->id])
        ->and($document['discounts'][0])->toMatchArray(['discount_id' => $this->staff10->id, 'name' => 'Staff 10%', 'taken' => 236])
        ->and(array_column($document['payments'], 'tender'))->toBe(['card', 'cash'])
        ->and($document['payments'][0])->toMatchArray(['provider' => 'visa', 'provider_name' => 'Visa'])
        ->and($document['payments'][1])->toMatchArray(['amount' => 1251, 'rounding' => -1, 'received' => 2000, 'change' => 750]);

    $this->get("r/{$token}")
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', escape: false)
        ->assertSeeText('Hungry House Sdn Bhd')
        ->assertSeeText('SST Reg. No. W10-1808-32000123')
        ->assertSeeText('T1-0421')
        ->assertSeeText('2 × Cheesy Potato Wedges')
        ->assertSeeInOrder(['Subtotal', 'RM23.60', 'Staff 10%', '-RM2.36', 'SST 6%', 'RM1.27', 'Total', 'RM22.51', 'Rounding', '-RM0.01'])
        ->assertSeeInOrder(['Card (Visa)', 'RM10.00', 'Cash', 'RM20.00', 'Change', 'RM7.50'])
        ->assertSeeText('Cashier: Aisyah R.')
        ->assertSeeText('Thank you! Come again.');
});

test('a card type the catalogue does not offer is accepted and flagged, the payment and its name kept (B4b)', function () {
    $orderId = (string) Str::uuid7();
    $token = receiptToken();
    $payment = paymentTaken(3, $orderId, 'card', 2502, more: ['provider' => 'alipay', 'provider_name' => 'Alipay+', 'approval_code' => '482913']);

    $response = sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        $payment,
        envelope(4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => takeawayBill(2360), 'receipt_token' => $token]),
    ])->assertOk();

    expect(statuses($response))->toBe(array_fill(0, 4, 'accepted'));
    CurrentTenant::run(3, function () use ($orderId, $payment) {
        $order = Order::query()->findOrFail($orderId);

        expect($order->status->value)->toBe('completed')
            ->and($order->flagged)->toBeTrue()
            ->and($order->flags()->sole()->only('code', 'detail'))->toEqual([
                'code' => FlagCode::ProviderUnknown,
                'detail' => ['payment_id' => $payment['payload']['payment_id'], 'tender' => 'card', 'provider' => 'alipay'],
            ])
            ->and(Payment::query()->sole()->only('provider', 'provider_name'))->toBe(['provider' => 'alipay', 'provider_name' => 'Alipay+']);
    });
    $this->get("r/{$token}")->assertOk()->assertSeeText('Card (Alipay+)');
});

test('a card type switched off at the outlet, or since deactivated, is accepted and flagged (B4b)', function () {
    CurrentTenant::run(3, function () {
        TenderOptionOutlet::set($this->outlet, TenderOption::query()->where('code', 'amex')->sole(), false);
        TenderOption::query()->where('code', 'mydebit')->sole()->fill(['active' => false])->save();
    });
    $orderId = (string) Str::uuid7();

    $response = sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        paymentTaken(3, $orderId, 'card', 1000, more: ['provider' => 'amex', 'provider_name' => 'Amex']),
        paymentTaken(4, $orderId, 'card', 1502, more: ['provider' => 'mydebit', 'provider_name' => 'MyDebit']),
    ])->assertOk();

    expect(statuses($response))->toBe(array_fill(0, 4, 'accepted'))
        ->and(CurrentTenant::run(3, fn () => Order::query()->findOrFail($orderId)->flags()->get()->map(fn ($flag) => $flag->code)->all()))
        ->toBe([FlagCode::ProviderNotOffered, FlagCode::ProviderInactive]);
});

test('the change feed carries the order once it is completed, with its payments', function () {
    $orderId = (string) Str::uuid7();
    sendCommands($this->token, cashSale(1, $orderId, receiptToken()))->assertOk();

    CurrentTenant::run(3, function () use ($orderId) {
        $last = Change::query()->orderByDesc('number')->first();

        expect($last->document['id'])->toBe($orderId)
            ->and($last->document['status'])->toBe('completed')
            ->and($last->document['payments'][0])->toMatchArray(['tender' => 'cash', 'amount' => 2502, 'rounding' => -2, 'received' => 3000, 'change' => 500]);
    });
});

test('an emailed receipt is sent, and its address is kept nowhere once it is', function () {
    Mail::fake();
    $orderId = (string) Str::uuid7();
    $address = 'aminah.tan@example.com';

    $response = sendCommands($this->token, [...cashSale(1, $orderId, receiptToken()), askReceipt(5, $orderId, 'email', $address)])->assertOk();

    expect(statuses($response))->toBe(array_fill(0, 5, 'accepted'));
    Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $mail) => $mail->hasTo($address)
        && $mail->receipt['order_number'] === 'T1-0421'
        && $mail->receipt['total'] === 2502);

    CurrentTenant::run(3, function () use ($orderId) {
        $email = ReceiptEmail::query()->sole();

        expect($email->status)->toBe(ReceiptEmailStatus::Sent)
            ->and($email->address)->toBeNull()
            ->and($email->sent_at)->not->toBeNull()
            ->and(Order::query()->findOrFail($orderId)->document['receipts'])->toHaveCount(1)
            ->and(Order::query()->findOrFail($orderId)->document['receipts'][0])->toMatchArray(['kind' => 'email', 'staff_id' => $this->aisyah->id])
            ->and(DeviceCommand::query()->where('type', 'ReceiptRequested')->sole()->envelope['payload'])->toMatchArray(['kind' => 'email', 'email' => null]);
    });

    // Not in any table: the orders, their changes, the commands, the receipt emails.
    foreach (['orders', 'changes', 'commands', 'receipt_emails', 'idempotency_keys'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain('aminah');
    }
});

test('the mail is queued with the email\'s ID only, and one that fails every try is marked failed and forgets its address', function () {
    Queue::fake();
    $orderId = (string) Str::uuid7();

    sendCommands($this->token, [...cashSale(1, $orderId, receiptToken()), askReceipt(5, $orderId, 'email', 'aminah.tan@example.com')])->assertOk();

    $email = CurrentTenant::run(3, fn () => ReceiptEmail::query()->sole());
    expect($email->status)->toBe(ReceiptEmailStatus::Pending)
        ->and($email->address)->toBe('aminah.tan@example.com')
        ->and(DB::table('receipt_emails')->value('address'))->not->toContain('aminah');
    Queue::assertPushed(SendReceiptEmail::class, fn (SendReceiptEmail $job) => $job->receiptEmailId === $email->id
        && ! str_contains(serialize($job), 'aminah'));

    (new SendReceiptEmail($email->id))->failed(new RuntimeException('The mail server refused it.'));

    expect(CurrentTenant::run(3, fn () => ReceiptEmail::query()->sole()->only('status', 'address')))
        ->toBe(['status' => ReceiptEmailStatus::Failed, 'address' => null]);
});

test('a receipt asked for on an order not completed is refused, and its address not kept', function () {
    Queue::fake();
    $orderId = (string) Str::uuid7();

    $response = sendCommands($this->token, [...openWith(1, $orderId, [soldLine($this->wedges)]), askReceipt(3, $orderId, 'email', 'aminah.tan@example.com')]);

    expect(statuses($response))->toBe(['accepted', 'accepted', 'rejected'])
        ->and($response->json('results.2.code'))->toBe('order_not_completed');
    CurrentTenant::run(3, fn () => expect(ReceiptEmail::query()->count())->toBe(0)
        ->and(DeviceCommand::query()->where('type', 'ReceiptRequested')->sole()->envelope['payload']['email'])->toBeNull());
    Queue::assertNothingPushed();
});

test('printed and QR receipts are recorded on the order, and send nothing', function () {
    Mail::fake();
    $orderId = (string) Str::uuid7();

    sendCommands($this->token, [...cashSale(1, $orderId, receiptToken()), askReceipt(5, $orderId, 'print'), askReceipt(6, $orderId, 'qr')])->assertOk();

    expect(CurrentTenant::run(3, fn () => array_column(Order::query()->findOrFail($orderId)->document['receipts'], 'kind')))->toBe(['print', 'qr']);
    Mail::assertNothingSent();
});

test('the e-receipt page of a token no order has, or not a token at all, is not found', function (string $token) {
    sendCommands($this->token, cashSale(1, (string) Str::uuid7(), receiptToken()))->assertOk();

    $this->get("r/{$token}")->assertNotFound();
})->with([
    'unknown' => fn () => receiptToken(),
    'uppercase' => fn () => strtoupper(receiptToken()),
    'short' => fn () => substr(receiptToken(), 0, 31),
]);

test('the e-receipt page shows its own Tenant\'s order and outlet, never another\'s', function () {
    $kopiLane = outlet(4, ['code' => 'KL1', 'name' => 'Kopi Lane Bangsar']);
    [, $kopiToken] = pairedDevice(counter($kopiLane));
    $this->aisyah = staffMember($kopiLane, ['code' => 'KL-0001', 'name' => 'Ben Lim', 'short_name' => 'Ben L.']);
    receiptSettings($kopiLane, 'Kopi Lane Sdn Bhd');
    importCatalog(['categories' => [['code' => 'SIDES', 'name' => 'Sides']], 'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Kaya Toast', 'price' => 1180]]], 4);
    $this->wedges = CurrentTenant::run(4, fn () => Item::query()->sole());
    $token = receiptToken();

    sendCommands($kopiToken, cashSale(1, (string) Str::uuid7(), $token))->assertOk();

    $this->get("r/{$token}")
        ->assertOk()
        ->assertSeeText('Kopi Lane Sdn Bhd')
        ->assertSeeText('Kopi Lane Bangsar')
        ->assertSeeText('Kaya Toast')
        ->assertSeeText('Cashier: Ben L.')
        ->assertDontSeeText('Hungry House')
        ->assertDontSeeText('Mid Valley');
});

test('a receipt token another order has is flagged, and the second order gets no e-receipt page', function () {
    $token = receiptToken();
    $first = (string) Str::uuid7();
    $second = (string) Str::uuid7();

    sendCommands($this->token, [...cashSale(1, $first, $token), ...cashSale(5, $second, $token, 422)])->assertOk();

    CurrentTenant::run(3, function () use ($first, $second, $token) {
        $order = Order::query()->findOrFail($second);

        expect(Order::query()->findOrFail($first)->receipt_token)->toBe($token)
            ->and($order->receipt_token)->toBeNull()
            ->and($order->flagged)->toBeTrue()
            ->and($order->flags()->sole()->code->value)->toBe('receipt_token_taken');
    });
    $this->get("r/{$token}")->assertOk()->assertSeeText('T1-0421')->assertDontSeeText('T1-0422');
});

test('a payment another device takes after this one completed the order is kept and flagged, the order still completed', function () {
    [, $secondToken] = pairedDevice(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]), ['name' => 'Counter 2 tablet']);
    $orderId = (string) Str::uuid7();
    $token = receiptToken();

    // Counter 1 takes RM25.00 in cash and completes; counter 2, offline meanwhile, took RM25.02 by card.
    sendCommands($this->token, cashSale(1, $orderId, $token))->assertOk();
    $response = sendCommands($secondToken, [paymentTaken(1, $orderId, 'card', 2502, more: ['provider' => 'visa', 'provider_name' => 'Visa', 'approval_code' => '482913'])])->assertOk();

    expect(statuses($response))->toBe(['accepted']);
    CurrentTenant::run(3, function () use ($orderId) {
        $order = Order::query()->findOrFail($orderId);

        expect($order->status->value)->toBe('completed')
            ->and($order->only('paid', 'flagged'))->toBe(['paid' => 5002, 'flagged' => true])
            ->and(Payment::query()->where('order_id', $orderId)->count())->toBe(2)
            ->and($order->flags()->sole()->only('code', 'detail'))->toEqual([
                'code' => FlagCode::PaymentAfterCompletion,
                'detail' => ['payment_id' => $order->document['payments'][1]['id'], 'status' => 'completed', 'total' => 2502, 'settled' => 5004],
            ]);
    });
    $this->get("r/{$token}")->assertOk()->assertSeeInOrder(['Cash', 'RM30.00', 'Card (Visa)', 'RM25.02']);
});

test('the e-receipt page is throttled per address', function () {
    config(['pos.receipts.requests_per_minute' => 2]);
    $token = receiptToken();
    sendCommands($this->token, cashSale(1, (string) Str::uuid7(), $token))->assertOk();

    $this->get("r/{$token}")->assertOk();
    $this->get("r/{$token}")->assertOk();
    $this->get("r/{$token}")->assertTooManyRequests();
});

test('the receipt document from the database is the one the shared cases describe', function () {
    $orderId = (string) Str::uuid7();
    $token = receiptToken();
    sendCommands($this->token, cashSale(1, $orderId, $token))->assertOk();

    $receipt = CurrentTenant::run(3, fn () => app(Receipts::class)->document(Order::query()->findOrFail($orderId)));

    expect($receipt)->toMatchArray([
        'order_number' => 'T1-0421',
        'status' => 'completed',
        'merchant' => ['company_name' => 'Hungry House Sdn Bhd', 'sst_registration_no' => 'W10-1808-32000123', 'outlet_name' => 'Mid Valley Megamall'],
        'header' => "Mid Valley Megamall\nLot G-12",
        'counter' => 'Counter 1',
        'cashier' => 'Aisyah R.',
        'subtotal' => 2360,
        'service_charge' => ['rate_bp' => 1000, 'amount' => 0],
        'tax' => ['rate_bp' => 600, 'amount' => 142],
        'total' => 2502,
        'rounding' => -2,
        'paid' => 2500,
        'payments' => [['tender' => 'cash', 'provider' => null, 'offline' => false, 'amount' => 2500, 'received' => 3000, 'change' => 500]],
        'change' => 500,
        'url' => url("r/{$token}"),
    ])->and($receipt['issued_at'])->toEndWith('+08:00');
});

test('a device learns where its e-receipts are served', function () {
    expect(terminal('GET', 'device', $this->token)->assertOk()->json('receipt_base_url'))->toBe(url('r').'/');
});

test('its e-receipts are at the public address, whatever address the device reaches the server by', function () {
    $this->getJson('http://10.0.2.2:8004/api/terminal/v1/device', ['Authorization' => 'Bearer '.$this->token])
        ->assertOk()->assertJsonPath('receipt_base_url', config('app.url').'/r/');
});

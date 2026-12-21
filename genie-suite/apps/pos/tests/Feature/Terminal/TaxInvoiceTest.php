<?php

use App\Domain\Staff\Role;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use App\Einvoice\OutboxAction;
use App\Models\EinvoiceOutboxRow;
use App\Models\Item;
use App\Models\TaxInvoice;
use App\Outbox\OutboxStatus;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/*
 * Full tax invoices on the till's side (B14a): a `TaxInvoiceRequested` makes the invoice's row, the buyer encrypted
 * there only; the server numbers it when the order is sold, per supplier, series and Malaysian year, from a counter
 * locked in the order's transaction; a cancelled order withdraws it; each sale refund raises a refund note. The feed
 * carries each invoice's record, never the buyer. No MyInvois here: delivery waits (DeliverEinvoicesTest).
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
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->supplier = supplier($this->outlet);
});

/**
 * A takeaway of `$quantity` wedges (RM11.80 each, 6 % SST): opened, then `$between`, then paid by card and completed
 * unless `$complete` is false.
 *
 * @param  list<Closure(int, string): array<string, mixed>>  $between
 * @return array{order: string, line: string, payment: string, bill: array<string, int>, commands: list<array<string, mixed>>, next: int}
 */
function taxSale(int $sequence, int $quantity = 2, array $between = [], bool $complete = true, int $number = 421): array
{
    $orderId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity);
    $bill = takeawayBill(1180 * $quantity);
    $commands = openWith($sequence, $orderId, [$line], $number);
    $next = $sequence + 2;
    foreach ($between as $command) {
        $commands[] = $command($next++, $orderId);
    }
    $payment = paymentTaken($next, $orderId, 'card', $bill['total']);
    if ($complete) {
        $commands[] = $payment;
        $next++;
        $commands[] = envelope($next++, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]);
    }

    return ['order' => $orderId, 'line' => $line['line_id'], 'payment' => $payment['payload']['payment_id'], 'bill' => $bill, 'commands' => $commands, 'next' => $next];
}

/** A manager's tax invoice request, between a sale's commands. */
function requestedBy(?string $invoiceId = null, ?array $buyer = null): Closure
{
    return fn (int $sequence, string $orderId) => taxInvoiceRequested($sequence, $orderId, $buyer, $invoiceId, staffId: test()->farid->id);
}

/** Refunds one of the sale's wedges by card. */
function refundOne(int $sequence, array $sale, ?string $refundId = null): array
{
    return envelope($sequence, 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => $refundId ?? (string) Str::uuid7(),
        'lines' => [['line_id' => $sale['line'], 'quantity' => 1]],
        'bill' => takeawayBill(1180),
        'payments' => [['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => takeawayBill(1180)['total'], 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
        'business_date' => null,
    ], test()->farid->id);
}

/** @return list<TaxInvoice> */
function taxInvoices(): array
{
    return TaxInvoice::query()->withoutGlobalScopes()->orderBy('created_at')->orderBy('number')->get()->all();
}

test('requested on an open order, the invoice is issued when the order is completed', function () {
    $invoiceId = (string) Str::uuid7();
    $sale = taxSale(1, between: [requestedBy($invoiceId)], complete: false);
    expect(statuses(sendCommands($this->token, $sale['commands'])->assertOk()))->toBe(['accepted', 'accepted', 'accepted']);

    [$invoice] = taxInvoices();
    expect([$invoice->id, $invoice->status, $invoice->number, $invoice->kind, $invoice->requested_by])
        ->toBe([$invoiceId, InvoiceStatus::Requested, null, InvoiceKind::Invoice, $this->farid->id])
        ->and($invoice->document)->toBeNull()
        ->and(EinvoiceOutboxRow::query()->withoutGlobalScopes()->count())->toBe(0);

    sendCommands($this->token, [
        paymentTaken(4, $sale['order'], 'card', $sale['bill']['total']),
        envelope(5, 'OrderCompleted', ['order_id' => $sale['order'], 'bill' => $sale['bill'], 'receipt_token' => receiptToken()]),
    ])->assertOk();

    $invoice->refresh();
    expect([$invoice->status, $invoice->number, $invoice->total, $invoice->supplier_id, $invoice->outlet_id])
        ->toBe([InvoiceStatus::Issued, 'INV-2026-00001', 2502, $this->supplier->id, $this->outlet->id])
        ->and($invoice->issued_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and(strlen($invoice->view_token))->toBe(32)
        ->and(json_decode($invoice->document, true)['Invoice'][0]['ID'][0]['_'])->toBe('INV-2026-00001')
        ->and($invoice->document_hash)->toBe(hash('sha256', $invoice->document));

    [$row] = EinvoiceOutboxRow::query()->withoutGlobalScopes()->get()->all();
    expect([$row->action, $row->status, $row->tax_invoice_id])->toBe([OutboxAction::Submit, OutboxStatus::Pending, $invoiceId]);
});

test('requested on a completed order, it is issued at once', function () {
    $sale = taxSale(1);
    sendCommands($this->token, [...$sale['commands'], taxInvoiceRequested($sale['next'], $sale['order'], staffId: $this->farid->id)])->assertOk();

    [$invoice] = taxInvoices();
    expect([$invoice->status, $invoice->number])->toBe([InvoiceStatus::Issued, 'INV-2026-00001']);
});

test('the buyer\'s copy is at the public address, whatever address the device reaches the server by', function () {
    $sale = taxSale(1);
    sendCommands($this->token, [...$sale['commands'], taxInvoiceRequested($sale['next'], $sale['order'], staffId: $this->farid->id)])->assertOk();

    [$invoice] = taxInvoices();
    $this->getJson('http://10.0.2.2:8004/api/terminal/v1/orders/'.$sale['order'], ['Authorization' => 'Bearer '.$this->token])
        ->assertOk()->assertJsonPath('tax_invoices.0.view_url', config('app.url').'/i/'.$invoice->view_token);
});

test('numbers run per supplier across its devices and outlets, and from 1 for another supplier', function () {
    $second = outlet(attributes: ['code' => 'PAV', 'name' => 'Pavilion']);
    $secondCounter = counter($second);
    [, $secondToken] = pairedDevice($secondCounter);
    CurrentTenant::run(3, fn () => $second->forceFill(['supplier_id' => $this->supplier->id])->save());
    openBusinessDay($second, $this->aisyah);
    $other = outlet(attributes: ['code' => 'KLCC', 'name' => 'KLCC']);
    [, $otherToken] = pairedDevice(counter($other));
    openBusinessDay($other, $this->aisyah);
    supplier($other, ['name' => 'Hungry House KLCC Sdn. Bhd.', 'tin' => 'C10000000010']);
    CurrentTenant::run(3, fn () => $this->farid->assignOutlets([$this->outlet->id, $second->id, $other->id]));

    sendCommands($this->token, taxSale(1, between: [requestedBy()])['commands'])->assertOk();
    sendCommands($secondToken, taxSale(1, between: [requestedBy()])['commands'])->assertOk();
    sendCommands($this->token, taxSale(6, between: [requestedBy()], number: 422)['commands'])->assertOk();
    sendCommands($otherToken, taxSale(1, between: [requestedBy()])['commands'])->assertOk();

    expect(collect(taxInvoices())->map(fn (TaxInvoice $invoice) => [$invoice->outlet_id, $invoice->number])->all())->toEqualCanonicalizing([
        [$this->outlet->id, 'INV-2026-00001'],
        [$second->id, 'INV-2026-00002'],
        [$this->outlet->id, 'INV-2026-00003'],
        [$other->id, 'INV-2026-00001'],
    ]);
});

test('the year is Malaysia\'s: an order completed at 23:30 on 31 December is in that year', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'Asia/Kuala_Lumpur'));
    sendCommands($this->token, taxSale(1, between: [requestedBy()])['commands'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:30:00', 'Asia/Kuala_Lumpur'));
    sendCommands($this->token, taxSale(6, between: [requestedBy()], number: 422)['commands'])->assertOk();

    expect(array_map(fn (TaxInvoice $invoice) => $invoice->number, taxInvoices()))->toBe(['INV-2026-00001', 'INV-2027-00001']);
});

test('a number taken in a transaction that fails is given back: no gap', function () {
    $counter = fn () => DB::table('einvoice_counters')->where(['supplier_id' => $this->supplier->id, 'series' => 'INV', 'year' => 2026])->value('last');

    try {
        DB::transaction(function () {
            DB::table('einvoice_counters')->insert(['supplier_id' => $this->supplier->id, 'series' => 'INV', 'year' => 2026, 'last' => 1, 'created_at' => now(), 'updated_at' => now()]);

            throw new RuntimeException('The order\'s write failed.');
        });
    } catch (RuntimeException) {
    }
    expect($counter())->toBeNull();

    sendCommands($this->token, taxSale(1, between: [requestedBy()])['commands'])->assertOk();
    expect(taxInvoices()[0]->number)->toBe('INV-2026-00001')->and($counter())->toBe(1);
});

test('an order cancelled before payment withdraws its request, and forgets the buyer', function () {
    $sale = taxSale(1, between: [requestedBy()], complete: false);
    sendCommands($this->token, [...$sale['commands'], envelope(4, 'OrderCancelled', ['order_id' => $sale['order'], 'reason' => 'Customer changed mind'])])->assertOk();

    [$invoice] = taxInvoices();
    expect([$invoice->status, $invoice->number, $invoice->buyer])->toBe([InvoiceStatus::Withdrawn, null, null])
        ->and(DB::table('tax_invoices')->value('buyer'))->toBeNull();
});

test('a refund after issue raises a refund note; one before issue too, with the invoice', function () {
    $sale = taxSale(1, quantity: 3);
    $before = refundOne($sale['next'], $sale);
    sendCommands($this->token, [...$sale['commands'], $before, taxInvoiceRequested($sale['next'] + 1, $sale['order'], staffId: $this->farid->id)])->assertOk();

    [$invoice, $first] = taxInvoices();
    expect([$invoice->kind, $invoice->number, $invoice->total])->toBe([InvoiceKind::Invoice, 'INV-2026-00001', 3752])
        ->and([$first->kind, $first->number, $first->status, $first->references_id, $first->refund_id, $first->total])
        ->toBe([InvoiceKind::RefundNote, 'RN-2026-00001', InvoiceStatus::Issued, $invoice->id, $before['payload']['refund_id'], 1251])
        // Its document waits for the invoice's LHDN UUID.
        ->and($first->document)->toBeNull()
        ->and($first->buyer)->toBe($invoice->buyer);

    sendCommands($this->token, [refundOne($sale['next'] + 2, $sale)])->assertOk();
    expect(array_map(fn (TaxInvoice $note) => $note->number, array_slice(taxInvoices(), 1)))->toBe(['RN-2026-00001', 'RN-2026-00002']);
});

test('a device in training is refused a real order\'s request, and no invoice is made (B15r)', function () {
    $orderId = (string) Str::uuid7();
    $response = sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges)]),
        [...trainingStarted(3), 'staff_id' => $this->farid->id],
        taxInvoiceRequested(4, $orderId, staffId: $this->farid->id),
    ])->assertOk();

    expect(statuses($response))->toBe(['accepted', 'accepted', 'accepted', 'rejected'])
        ->and($response->json('results.3.code'))->toBe('training_mode')
        ->and(taxInvoices())->toBe([]);
});

test('an outlet with no supplier, or one with e-invoicing off, offers none', function () {
    CurrentTenant::run(3, fn () => $this->supplier->forceFill(['einvoicing' => false])->save());
    $sale = taxSale(1, between: [requestedBy()], complete: false);
    $response = sendCommands($this->token, $sale['commands'])->assertOk();
    expect($response->json('results.2.code'))->toBe('tax_invoices_not_offered');
    terminal('GET', 'device', $this->token)->assertJsonPath('tax_invoices', false);

    CurrentTenant::run(3, fn () => $this->outlet->forceFill(['supplier_id' => null])->save());
    expect(sendCommands($this->token, [taxInvoiceRequested(4, $sale['order'], staffId: $this->farid->id)])->json('results.0.code'))->toBe('tax_invoices_not_offered')
        ->and(taxInvoices())->toBe([]);
});

test('GET /device says whether the outlet offers tax invoices', function () {
    terminal('GET', 'device', $this->token)->assertOk()->assertJsonPath('tax_invoices', true);
});

test('an invoice ID another invoice has is refused tax_invoice_exists, even another Tenant\'s', function () {
    $invoiceId = (string) Str::uuid7();
    sendCommands($this->token, taxSale(1, between: [requestedBy($invoiceId)])['commands'])->assertOk();

    $response = sendCommands($this->token, taxSale(6, between: [requestedBy($invoiceId)], number: 422)['commands'])->assertOk();
    expect($response->json('results.2.code'))->toBe('tax_invoice_exists')
        ->and(count(taxInvoices()))->toBe(1);
});

test('the buyer is kept encrypted in its row only: never in the stored command, the feed, the CDP\'s events or a log', function () {
    $log = [];
    Log::listen(function ($message) use (&$log) {
        $log[] = json_encode([$message->message, $message->context]);
    });
    $sale = taxSale(1, between: [fn (int $sequence, string $orderId) => memberLinked($sequence, $orderId), requestedBy()]);
    sendCommands($this->token, [...$sale['commands'], refundOne($sale['next'], $sale)])->assertOk();

    $needles = ['Syarikat Maju Jaya', 'C2584563200', '201801012345', 'finance@majujaya.test', '+60123456789', 'Jalan Bukit Bintang'];
    $raw = json_encode([
        DB::table('commands')->get()->all(),
        DB::table('changes')->get()->all(),
        DB::table('orders')->get()->all(),
        DB::table('cdp_outbox')->get()->all(),
        DB::table('einvoice_outbox')->get()->all(),
        $this->cdp->events(),
        $log,
    ]);
    foreach ($needles as $needle) {
        expect(str_contains($raw, trim(json_encode($needle), '"')))->toBeFalse("{$needle} leaked");
    }

    $stored = DB::table('commands')->where('type', 'TaxInvoiceRequested')->value('envelope');
    expect(json_decode($stored, true)['payload']['buyer'])->toBeNull();

    $rows = DB::table('tax_invoices')->get(['buyer', 'document']);
    foreach ($rows as $row) {
        foreach ($needles as $needle) {
            expect(str_contains((string) $row->buyer, $needle))->toBeFalse()
                ->and(str_contains((string) $row->document, $needle))->toBeFalse();
        }
    }
    expect(taxInvoices()[0]->buyer)->toBe(buyer());
});

test('the feed carries each invoice\'s record, never the buyer, and the snapshot the invoices of its orders and the day\'s', function () {
    $cursor = readChanges($this->token)->json('next_cursor');
    $invoiceId = (string) Str::uuid7();
    $sale = taxSale(1, between: [requestedBy($invoiceId)], complete: false);
    sendCommands($this->token, $sale['commands'])->assertOk();

    $changes = collect(readChanges($this->token, $cursor)->json('changes'));
    $record = $changes->where('type', 'tax_invoice')->last();
    expect($record['id'])->toBe($invoiceId)
        ->and($record['document'])->toEqual([
            'id' => $invoiceId, 'order_id' => $sale['order'], 'kind' => 'invoice', 'refund_id' => null, 'number' => null,
            'status' => 'requested', 'total' => 0, 'issued_at' => null, 'validated_at' => null, 'validation_url' => null,
            'view_url' => null, 'problem' => null,
        ])
        ->and($changes->where('type', 'order')->last()['document']['tax_invoice'])->toMatchArray(['id' => $invoiceId, 'requested_by' => $this->farid->id, 'approved_by' => null]);

    // The open order's invoice is in the snapshot; and once paid, still (changed within the day).
    expect(collect(readChanges($this->token)->json('changes'))->where('type', 'tax_invoice')->pluck('id')->all())->toBe([$invoiceId]);
    sendCommands($this->token, [
        paymentTaken(4, $sale['order'], 'card', $sale['bill']['total']),
        envelope(5, 'OrderCompleted', ['order_id' => $sale['order'], 'bill' => $sale['bill'], 'receipt_token' => receiptToken()]),
    ])->assertOk();
    $snapshot = collect(readChanges($this->token)->json('changes'))->where('type', 'tax_invoice');
    expect($snapshot->pluck('document.number')->all())->toBe(['INV-2026-00001'])
        ->and($snapshot->first()['document']['view_url'])->toStartWith(url('i/'));

    $this->travel(25)->hours();
    expect(collect(readChanges($this->token)->json('changes'))->where('type', 'tax_invoice')->all())->toBe([]);
});

test('the order history shows its tax invoices', function () {
    $sale = taxSale(1, between: [requestedBy()]);
    sendCommands($this->token, $sale['commands'])->assertOk();

    terminal('GET', "orders/{$sale['order']}", $this->token)->assertOk()
        ->assertJsonPath('tax_invoices.0.number', 'INV-2026-00001')
        ->assertJsonMissingPath('tax_invoices.0.buyer');
});

test('an invoice is kept 7 years after the end of its year, a withdrawn request 30 days; finished outbox rows 30 days', function () {
    $sale = taxSale(1, between: [requestedBy()]);
    $withdrawn = taxSale(6, between: [requestedBy()], complete: false, number: 422);
    sendCommands($this->token, [...$sale['commands'], ...$withdrawn['commands'], envelope(9, 'OrderCancelled', ['order_id' => $withdrawn['order'], 'reason' => 'Customer changed mind'])])->assertOk();
    EinvoiceOutboxRow::query()->withoutGlobalScopes()->update(['status' => OutboxStatus::Delivered, 'delivered_at' => now()]);
    $prune = fn () => $this->artisan('model:prune', ['--model' => [TaxInvoice::class, EinvoiceOutboxRow::class]])->assertSuccessful();

    $this->travel(31)->days();
    $prune();
    expect(array_map(fn (TaxInvoice $invoice) => $invoice->status, taxInvoices()))->toBe([InvoiceStatus::Issued])
        ->and(EinvoiceOutboxRow::query()->withoutGlobalScopes()->count())->toBe(0);

    // Issued in 2026: kept to the end of 2033.
    $this->travelTo(CarbonImmutable::parse('2033-12-31 23:00:00', 'Asia/Kuala_Lumpur'));
    $prune();
    expect(count(taxInvoices()))->toBe(1);
    $this->travelTo(CarbonImmutable::parse('2034-01-01 01:00:00', 'Asia/Kuala_Lumpur'));
    $prune();
    expect(taxInvoices())->toBe([]);
});

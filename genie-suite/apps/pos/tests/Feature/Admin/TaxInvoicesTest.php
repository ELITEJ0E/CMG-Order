<?php

use App\Domain\Staff\Role;
use App\Einvoice\DeliverEinvoices;
use App\Einvoice\InvoiceStatus;
use App\Einvoice\TaxInvoiceMail;
use App\Models\Item;
use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
 * The admin API's tax invoices (B14a): the Tenant's invoices and notes to follow, the buyer shown only with one, a retry
 * after an incident, and a buyer LHDN refused corrected under the same number.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->myinvois = fakeMyInvois();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    [$this->device, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->supplier = supplier($this->outlet);
});

/** A paid order with a manager's request, or an open one when `$pay` is false; its invoice's ID. */
function adminInvoicedSale(bool $pay = true): string
{
    $orderId = (string) Str::uuid7();
    $invoiceId = (string) Str::uuid7();
    $bill = takeawayBill(2360);
    $sequence = nextSequence();
    $commands = [
        ...openWith($sequence, $orderId, [soldLine(test()->wedges, 2)], 400 + $sequence),
        taxInvoiceRequested($sequence + 2, $orderId, invoiceId: $invoiceId, staffId: test()->farid->id),
    ];
    if ($pay) {
        $commands[] = paymentTaken($sequence + 3, $orderId, 'card', $bill['total']);
        $commands[] = envelope($sequence + 4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]);
    }
    sendCommands(test()->token, $commands)->assertOk();

    return $invoiceId;
}

test('the Back Office lists the Tenant\'s tax invoices without the buyer, newest first, filtered and paged', function () {
    $requested = adminInvoicedSale(pay: false);
    $this->travel(1)->minutes();
    $issued = adminInvoicedSale();

    admin('GET', 'tax-invoices')->assertOk()
        ->assertJsonPath('tax_invoices.*.id', [$issued, $requested])
        ->assertJsonPath('tax_invoices.0.number', 'INV-2026-00001')
        ->assertJsonMissingPath('tax_invoices.0.buyer')
        ->assertJsonPath('next_cursor', null);
    admin('GET', 'tax-invoices?status=requested')->assertJsonPath('tax_invoices.*.id', [$requested]);
    admin('GET', "tax-invoices?outlet_id={$this->outlet->id}&kind=invoice&from=2026-12-10&to=2026-12-10")->assertJsonCount(2, 'tax_invoices');
    admin('GET', 'tax-invoices?from=2026-12-11')->assertJsonCount(0, 'tax_invoices');

    $page = admin('GET', 'tax-invoices?limit=1')->assertJsonPath('tax_invoices.*.id', [$issued]);
    admin('GET', 'tax-invoices?limit=1&cursor='.$page->json('next_cursor'))->assertJsonPath('tax_invoices.*.id', [$requested]);
    assertProblem(admin('GET', 'tax-invoices?cursor=nonsense'), 422, 'invalid_cursor');
    assertProblem(admin('GET', 'tax-invoices?status=lost'), 422, 'validation_failed');

    admin('GET', 'tax-invoices', tenantId: 4)->assertOk()->assertJsonCount(0, 'tax_invoices');
});

test('one tax invoice shows its buyer and its steps to LHDN; another Tenant\'s is not found', function () {
    $id = adminInvoicedSale();

    admin('GET', "tax-invoices/{$id}")->assertOk()
        ->assertJsonPath('buyer', buyer())
        ->assertJsonPath('status', 'submitted')
        ->assertJsonPath('outbox.0.action', 'submit')
        ->assertJsonPath('outbox.0.status', 'delivered')
        ->assertJsonPath('outbox.1.action', 'poll');
    assertProblem(admin('GET', "tax-invoices/{$id}", tenantId: 4), 404, 'not_found');
    assertProblem(admin('GET', 'tax-invoices/not-a-uuid'), 404, 'not_found');
});

test('a retry puts its failed steps back', function () {
    $this->myinvois->then('submit', 400, ['error' => ['code' => 'BadStructure']]);
    $id = adminInvoicedSale();
    admin('GET', "tax-invoices/{$id}")->assertJsonPath('outbox.0.status', 'failed')->assertJsonPath('problem.code', 'BadStructure');

    admin('POST', "tax-invoices/{$id}/retry")->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('problem', null);
});

test('an invalid invoice\'s buyer is corrected: built again under the same number, and back on its way', function () {
    $this->myinvois->invalid();
    $id = adminInvoicedSale();
    $this->travel(5)->seconds();
    DeliverEinvoices::dispatchSync($this->supplier->id);
    $before = TaxInvoice::query()->withoutGlobalScopes()->findOrFail($id);
    expect($before->status)->toBe(InvoiceStatus::Invalid);

    $this->myinvois->valid();
    $corrected = buyer(['tin' => 'C2584563201', 'email' => null]);
    admin('PATCH', "tax-invoices/{$id}/buyer", $corrected)->assertOk()
        ->assertJsonPath('number', 'INV-2026-00001')
        ->assertJsonPath('buyer.tin', 'C2584563201')
        ->assertJsonPath('status', 'submitted');

    $after = TaxInvoice::query()->withoutGlobalScopes()->findOrFail($id);
    expect($after->issued_at->equalTo($before->issued_at))->toBeTrue()
        ->and($after->document)->not->toBe($before->document);
    $sent = $this->myinvois->submitted();
    expect(count($sent))->toBe(2)
        ->and($sent[1]['number'])->toBe('INV-2026-00001')
        ->and($sent[1]['document']['Invoice'][0]['AccountingCustomerParty'][0]['Party'][0]['PartyIdentification'][0])->toBe(['ID' => [['_' => 'C2584563201', 'schemeID' => 'TIN']]]);
});

test('a requested invoice\'s buyer is corrected as it waits; an issued one\'s is not', function () {
    $requested = adminInvoicedSale(pay: false);
    admin('PATCH', "tax-invoices/{$requested}/buyer", buyer(['name' => 'Maju Jaya Trading']))->assertOk()
        ->assertJsonPath('status', 'requested')
        ->assertJsonPath('buyer.name', 'Maju Jaya Trading');

    $issued = adminInvoicedSale();
    assertProblem(admin('PATCH', "tax-invoices/{$issued}/buyer", buyer()), 409, 'buyer_not_correctable');
    assertProblem(admin('PATCH', "tax-invoices/{$requested}/buyer", buyer(['tin' => 'nope'])), 422, 'validation_failed')->assertJsonValidationErrors('tin');
});

test('the admin order shows its tax invoices', function () {
    $id = adminInvoicedSale();
    $orderId = TaxInvoice::query()->withoutGlobalScopes()->findOrFail($id)->order_id;

    admin('GET', "outlets/{$this->outlet->id}/orders/{$orderId}")->assertOk()
        ->assertJsonPath('tax_invoices.0.id', $id)
        ->assertJsonPath('tax_invoices.0.number', 'INV-2026-00001')
        ->assertJsonMissingPath('tax_invoices.0.buyer');
});

/*
 * Corrections (B14c): cancel within 72 hours of validation, a credit note after, then the order's invoice re-issued; and
 * the consolidated documents' orders.
 */

/** The invoice validated: its poll 5 seconds on. */
function validate(): void
{
    test()->travel(5)->seconds();
    deliverEinvoices();
}

/** Travels to the Malaysian time; Keycloak's discovery and keys, cached an hour, queued again. */
function travelOn(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'Asia/Kuala_Lumpur'));
    FakeKeycloak::install(app())->discovery()->jwks();
}

function row(string $id): TaxInvoice
{
    return TaxInvoice::query()->withoutGlobalScopes()->findOrFail($id);
}

test('a valid invoice is cancelled within 72 hours: LHDN asked with its reason, cancelled, on the feed, and its sale back in the month', function () {
    $sale = invoicedSale();
    validate();
    $uuid = row($sale['invoice'])->lhdn_uuid;
    $cursor = readChanges($this->token)->json('next_cursor');

    admin('POST', "tax-invoices/{$sale['invoice']}/cancel", ['reason' => 'Wrong buyer'])->assertStatus(202)
        ->assertJsonPath('status', 'cancelled')
        ->assertJsonPath('reason', 'Wrong buyer')
        ->assertJsonPath('outbox', fn (array $rows) => collect($rows)->firstWhere('action', 'cancel')['status'] === 'delivered');
    $call = $this->myinvois->calls('cancel')[0];
    expect($call->method())->toBe('PUT')
        ->and($call->url())->toEndWith("/api/v1.0/documents/state/{$uuid}/state")
        ->and($call->data())->toBe(['status' => 'cancelled', 'reason' => 'Wrong buyer'])
        ->and(row($sale['invoice'])->cancelled_at)->not->toBeNull();
    $record = collect(readChanges($this->token, $cursor)->json('changes'))->where('type', 'tax_invoice')->last();
    expect($record['document']['status'])->toBe('cancelled');

    // Not re-issued within the grace: the sale goes into December's consolidated invoice.
    closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Drawer counted tomorrow'])->assertCreated();
    travelOn('2027-01-01 00:20:00');
    consolidate();
    $consolidated = TaxInvoice::query()->withoutGlobalScopes()->where('kind', 'consolidated_invoice')->sole();
    admin('GET', "tax-invoices/{$consolidated->id}/orders")->assertOk()
        ->assertJsonPath('orders.*.order_id', [$sale['order']])
        ->assertJsonPath('orders.0.refund_id', null)
        ->assertJsonPath('orders.0.business_date', '2026-12-10')
        ->assertJsonPath('orders.0.released_at', null);
});

test('a consolidated invoice cancelled in its window: its orders released, and built again', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $first = saleOn('2026-12-10', 1);
    $second = saleOn('2026-12-10', 2);
    closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Drawer counted tomorrow'])->assertCreated();
    travelOn('2027-01-01 00:20:00');
    consolidate();
    $consolidated = TaxInvoice::query()->withoutGlobalScopes()->where('kind', 'consolidated_invoice')->sole();
    validate();
    admin('GET', "tax-invoices/{$consolidated->id}")->assertJsonPath('orders_count', 2)->assertJsonPath('period_start', '2026-12-01');
    admin('GET', "tax-invoices/{$consolidated->id}/orders?limit=1")->assertJsonCount(1, 'orders')->assertJsonPath('next_cursor', fn ($cursor) => is_string($cursor));

    admin('POST', "tax-invoices/{$consolidated->id}/cancel", ['reason' => 'Wrong figures'])->assertStatus(202)->assertJsonPath('status', 'cancelled');
    admin('GET', "tax-invoices/{$consolidated->id}/orders")->assertJsonPath('orders.0.released_at', fn ($at) => is_string($at));
    admin('GET', "outlets/{$this->outlet->id}/orders/{$first['order']}")->assertJsonPath('consolidated_in', null);

    travelOn('2027-01-01 01:20:00');
    consolidate();
    $rebuilt = TaxInvoice::query()->withoutGlobalScopes()->where('kind', 'consolidated_invoice')->where('status', '<>', 'cancelled')->sole();
    expect($rebuilt->number)->toBe('INV-2027-00002');
    admin('GET', "tax-invoices/{$rebuilt->id}/orders")->assertJsonPath('orders.*.order_id', collect([$first['order'], $second['order']])->sort()->values()->all());
    admin('GET', "outlets/{$this->outlet->id}/orders/{$first['order']}")->assertJsonPath('consolidated_in', ['id' => $rebuilt->id, 'number' => 'INV-2027-00002', 'status' => 'submitted']);
    admin('GET', 'tax-invoices?kind=consolidated_invoice&period=2026-12')->assertJsonCount(2, 'tax_invoices');
    admin('GET', 'tax-invoices?period=2026-11')->assertJsonCount(0, 'tax_invoices');
    assertProblem(admin('GET', 'tax-invoices?period=2026-1'), 422, 'validation_failed');
});

test('a cancel is refused: not valid, a note, past 72 hours, a note standing, one pending; another Tenant\'s is not found', function () {
    $this->myinvois->validating();
    $issued = invoicedSale();
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/cancel", ['reason' => 'Wrong buyer']), 409, 'not_cancellable');
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/cancel"), 422, 'validation_failed')->assertJsonValidationErrors('reason');

    $this->myinvois->valid();
    validate();
    refundWedge($issued);
    $note = TaxInvoice::query()->withoutGlobalScopes()->where('kind', 'refund_note')->sole();
    assertProblem(admin('POST', "tax-invoices/{$note->id}/cancel", ['reason' => 'Wrong buyer']), 409, 'not_cancellable');
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/cancel", ['reason' => 'Wrong buyer']), 409, 'has_notes');

    $pending = invoicedSale();
    validate();
    $this->myinvois->then('cancel', 503);
    admin('POST', "tax-invoices/{$pending['invoice']}/cancel", ['reason' => 'Wrong buyer'])->assertStatus(202)->assertJsonPath('status', 'valid');
    assertProblem(admin('POST', "tax-invoices/{$pending['invoice']}/cancel", ['reason' => 'Wrong buyer']), 409, 'cancel_pending');

    $late = invoicedSale();
    validate();
    travelOn('2026-12-13 10:00:00');
    assertProblem(admin('POST', "tax-invoices/{$late['invoice']}/cancel", ['reason' => 'Wrong buyer']), 409, 'cancel_window_passed');
    assertProblem(admin('POST', "tax-invoices/{$late['invoice']}/cancel", ['reason' => 'Wrong buyer'], tenantId: 4), 404, 'not_found');
});

test('LHDN refusing the cancel leaves the invoice valid, its problem cancel_refused', function () {
    $sale = invoicedSale();
    validate();
    $this->myinvois->refuseCancel('INV-2026-00001', 'ActiveReferencingDocuments');

    admin('POST', "tax-invoices/{$sale['invoice']}/cancel", ['reason' => 'Wrong buyer'])->assertStatus(202)
        ->assertJsonPath('status', 'valid')
        ->assertJsonPath('problem.code', 'cancel_refused')
        ->assertJsonPath('problem.errors.0.code', 'ActiveReferencingDocuments')
        ->assertJsonPath('outbox', fn (array $rows) => collect($rows)->firstWhere('action', 'cancel')['status'] === 'failed');
});

test('a credit note for what the invoice still stands for; then the order\'s invoice re-issued with notes for its refunds', function () {
    $sale = invoicedSale(quantity: 3);
    validate();
    refundWedge($sale);
    validate();
    validate();
    travelOn('2026-12-14 09:00:00');

    $credit = admin('POST', "tax-invoices/{$sale['invoice']}/credit-note", ['reason' => 'Wrong buyer'])->assertCreated()
        ->assertJsonPath('kind', 'credit_note')
        ->assertJsonPath('number', 'CN-2026-00001')
        ->assertJsonPath('references_id', $sale['invoice'])
        ->assertJsonPath('reason', 'Wrong buyer')
        ->assertJsonPath('total', takeawayBill(3540)['total'] - takeawayBill(1180)['total'])
        ->json();
    $sent = collect($this->myinvois->submitted())->firstWhere('number', 'CN-2026-00001');
    expect($sent['document']['Invoice'][0]['InvoiceTypeCode'][0]['_'])->toBe('02')
        ->and($sent['document']['Invoice'][0])->not->toHaveKey('PaymentMeans');
    assertProblem(admin('POST', "tax-invoices/{$sale['invoice']}/credit-note", ['reason' => 'Again']), 409, 'already_credited');
    assertProblem(admin('POST', "tax-invoices/{$credit['id']}/credit-note", ['reason' => 'Again']), 409, 'not_creditable');

    // Re-issued: a new invoice under the same order, and a refund note against it for the earlier refund.
    $reissued = admin('POST', "outlets/{$this->outlet->id}/orders/{$sale['order']}/tax-invoices", buyer(['name' => 'Maju Jaya Trading']))->assertCreated()
        ->assertJsonPath('kind', 'invoice')
        ->assertJsonPath('order_id', $sale['order'])
        ->assertJsonPath('number', 'INV-2026-00002')
        ->assertJsonPath('buyer.name', 'Maju Jaya Trading')
        ->json();
    $notes = TaxInvoice::query()->withoutGlobalScopes()->where('kind', 'refund_note')->orderBy('number')->get();
    expect($notes->pluck('number')->all())->toBe(['RN-2026-00001', 'RN-2026-00002'])
        ->and($notes[1]->references_id)->toBe($reissued['id']);
    validate();
    Mail::assertSent(TaxInvoiceMail::class, 2);
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$sale['order']}/tax-invoices", buyer()), 409, 'invoice_exists');
    admin('GET', "outlets/{$this->outlet->id}/orders/{$sale['order']}")->assertJsonCount(5, 'tax_invoices')->assertJsonPath('consolidated_in', null);
});

test('a credit note is refused: not valid, a note not yet valid, nothing left', function () {
    $this->myinvois->validating();
    $issued = invoicedSale(quantity: 1);
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/credit-note", ['reason' => 'Wrong buyer']), 409, 'not_creditable');

    $this->myinvois->valid();
    validate();
    $this->myinvois->validating();
    refundWedge($issued);
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/credit-note", ['reason' => 'Wrong buyer']), 409, 'has_notes');
    $this->myinvois->valid();
    validate();
    validate();
    assertProblem(admin('POST', "tax-invoices/{$issued['invoice']}/credit-note", ['reason' => 'Wrong buyer']), 409, 'nothing_to_credit');
});

test('a re-issue is refused: never invoiced, not sold, consolidated, an outlet not offering, an unknown order', function () {
    $plain = saleOn('2026-12-10', 1);
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$plain['order']}/tax-invoices", buyer()), 409, 'nothing_to_reissue');
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$plain['order']}/tax-invoices", buyer(['tin' => 'nope'])), 422, 'validation_failed');

    $open = (string) Str::uuid7();
    sendCommands($this->token, openWith(nextSequence(), $open, [soldLine($this->wedges)]))->assertOk();
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$open}/tax-invoices", buyer()), 409, 'order_not_sold');
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/".Str::uuid7().'/tax-invoices', buyer()), 404, 'not_found');

    closeBusinessDay($this->token, '2026-12-10', $this->farid->id, ['reason' => 'Drawer counted tomorrow'])->assertCreated();
    consolidate(month: '2026-12', force: true);
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$plain['order']}/tax-invoices", buyer()), 409, 'already_consolidated');

    CurrentTenant::run(3, fn () => $this->supplier->forceFill(['einvoicing' => false])->save());
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/orders/{$plain['order']}/tax-invoices", buyer()), 409, 'tax_invoices_not_offered');
});

test('only a consolidated document has orders', function () {
    $sale = invoicedSale();
    assertProblem(admin('GET', "tax-invoices/{$sale['invoice']}/orders"), 409, 'not_consolidated');
    admin('GET', "tax-invoices/{$sale['invoice']}")->assertJsonPath('orders_count', null)->assertJsonPath('period_start', null);
});

<?php

use App\Domain\Staff\Role;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use App\Einvoice\TaxInvoices;
use App\Models\Item;
use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
 * The supplier's own books (B14c): the hourly run issues a sale above RM 10,000 its general-public invoice once its
 * day is closed, and in the first days of a month builds each outlet's consolidated invoice for the last one, and a
 * consolidated refund note for the refunds of consolidated sales. Against FakeMyInvois: nothing reaches LHDN.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->myinvois = fakeMyInvois();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    [$this->device, $this->token] = pairedDevice(counter($this->outlet));
    $this->pavilion = outlet(3, ['code' => 'PAV', 'name' => 'Pavilion']);
    [$this->pavilionDevice, $this->pavilionToken] = pairedDevice(counter($this->pavilion));
    $this->aisyah = staffMember([$this->outlet, $this->pavilion]);
    $this->farid = staffMember([$this->outlet, $this->pavilion], ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->supplier = supplier([$this->outlet, $this->pavilion]);
});

/** Closes the outlet's business day of the date (Mid Valley's unless Pavilion's token is given). */
function closeDay(string $date, ?string $token = null): void
{
    closeBusinessDay($token ?? test()->token, $date, test()->farid->id, ['reason' => 'Drawer counted tomorrow'])->assertCreated();
}

/** A refund of one wedge of the sale, on today's business day, by Farid. */
function refundOneWedge(array $sale, ?string $token = null): void
{
    $token ??= test()->token;
    $sequence = nextSequence($token === test()->token ? test()->device : test()->pavilionDevice);
    sendCommands($token, [envelope($sequence, 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => (string) Str::uuid7(),
        'lines' => [['line_id' => $sale['line'], 'quantity' => 1]],
        'bill' => takeawayBill(1180),
        'payments' => [['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => takeawayBill(1180)['total'], 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
        'business_date' => null,
    ], test()->farid->id)])->assertOk()->assertJsonPath('results.0.status', 'accepted');
}

/** @return list<TaxInvoice> the documents of the kind, oldest number first */
function documents(InvoiceKind $kind): array
{
    return TaxInvoice::query()->withoutGlobalScopes()->where('kind', $kind)->orderBy('number')->get()->all();
}

/** @return list<string> the orders a consolidated invoice covers */
function coveredOrders(TaxInvoice $invoice): array
{
    return DB::table('consolidated_orders')->where('tax_invoice_id', $invoice->id)->orderBy('order_id')->pluck('order_id')->all();
}

/** @return array<string, mixed> the document as submitted */
function submittedDocument(TaxInvoice $invoice): array
{
    return json_decode((string) $invoice->refresh()->document, true, flags: JSON_THROW_ON_ERROR)['Invoice'][0];
}

/** @return list<string> the line descriptions of a submitted document */
function lineDescriptions(TaxInvoice $invoice): array
{
    return array_map(fn (array $line) => $line['Item'][0]['Description'][0]['_'], submittedDocument($invoice)['InvoiceLine']);
}

function atKl(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'Asia/Kuala_Lumpur'));
}

test('November\'s sales at two outlets give a consolidated invoice each on 1 December: consecutive numbers, the month as period, full-invoiced sales left out', function () {
    $first = saleOn('2026-11-03', 1);
    $second = saleOn('2026-11-03', 2);
    saleOn('2026-11-03', 3, buyer: buyer());
    $pavilion = saleOn('2026-11-04', 1, device: $this->pavilionDevice, token: $this->pavilionToken);
    closeDay('2026-11-03');
    closeDay('2026-11-04', $this->pavilionToken);

    // 00:20 on 1 December in Malaysia is 16:20 UTC on 30 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-30 16:20:00', 'UTC'));
    consolidate();

    [$midValley, $pav] = documents(InvoiceKind::ConsolidatedInvoice);
    expect([$midValley->number, $pav->number])->toBe(['INV-2026-00002', 'INV-2026-00003'])
        ->and([$midValley->outlet_id, $pav->outlet_id])->toBe([$this->outlet->id, $this->pavilion->id])
        ->and([$midValley->period_start, $midValley->period_end])->toBe(['2026-11-01', '2026-11-30'])
        ->and([$midValley->order_id, $midValley->buyer, $midValley->view_token])->toBe([null, null, null])
        ->and($midValley->status)->toBe(InvoiceStatus::Submitted)
        ->and($midValley->total)->toBe($first['total'] + $second['total'])
        ->and(coveredOrders($midValley))->toBe([$first['order'], $second['order']])
        ->and(coveredOrders($pav))->toBe([$pavilion['order']]);
    $document = submittedDocument($midValley);
    expect($document['InvoiceTypeCode'][0]['_'])->toBe('01')
        ->and($document['InvoicePeriod'][0]['StartDate'][0]['_'])->toBe('2026-11-01')
        ->and($document['InvoicePeriod'][0]['EndDate'][0]['_'])->toBe('2026-11-30')
        ->and($document['AccountingCustomerParty'][0]['Party'][0]['PartyLegalEntity'][0]['RegistrationName'][0]['_'])->toBe('General Public')
        ->and($document['InvoiceLine'])->toHaveCount(1)
        ->and(lineDescriptions($midValley)[0])->toStartWith('Receipts 2026-11-03: ');

    // An hour later nothing is new: nothing more is built.
    $this->travel(1)->hours();
    consolidate();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(2);
});

test('a sale whose full invoice was cancelled goes into the month, once the re-issue grace is over', function () {
    $sale = saleOn('2026-11-28', 1, buyer: buyer());
    closeDay('2026-11-28');
    $this->travel(5)->seconds();
    deliverEinvoices();
    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Valid);

    // Cancelled on 30 November at 18:00 (54 hours after its validation): within the grace on 1 December at 00:20, so
    // left out then.
    atKl('2026-11-30 18:00:00');
    app(TaxInvoices::class)->requestCancel($invoice, 'Wrong buyer');
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Cancelled);
    atKl('2026-12-01 00:20:00');
    consolidate();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toBe([]);

    atKl('2026-12-01 18:20:00');
    consolidate();
    [$consolidated] = documents(InvoiceKind::ConsolidatedInvoice);
    expect(coveredOrders($consolidated))->toBe([$sale['order']]);
});

test('a sale above RM 10,000 gets its own invoice to General Public once its day is closed, never the month\'s', function () {
    $big = saleOn('2026-11-10', 7, price: 1_000_000);
    $small = saleOn('2026-11-10', 8);
    consolidate();
    expect(documents(InvoiceKind::GeneralPublicInvoice))->toBe([]);

    closeDay('2026-11-10');
    consolidate();
    [$generalPublic] = documents(InvoiceKind::GeneralPublicInvoice);
    expect([$generalPublic->number, $generalPublic->order_id, $generalPublic->total, $generalPublic->buyer, $generalPublic->view_token])
        ->toBe(['INV-2026-00001', $big['order'], $big['total'], null, null])
        ->and($generalPublic->status)->toBe(InvoiceStatus::Submitted);
    $party = submittedDocument($generalPublic)['AccountingCustomerParty'][0]['Party'][0];
    expect($party['PartyLegalEntity'][0]['RegistrationName'][0]['_'])->toBe('General Public')
        ->and($party['PartyIdentification'][0]['ID'][0]['_'])->toBe('EI00000000010');

    // Its refund raises a refund note to General Public, as a full invoice's would.
    $this->travel(5)->seconds();
    deliverEinvoices();
    atKl('2026-11-11 12:00:00');
    openBusinessDay($this->outlet, $this->farid, '2026-11-11');
    refundOneWedge($big);
    [$note] = documents(InvoiceKind::RefundNote);
    expect($note->references_id)->toBe($generalPublic->id);
    $this->travel(5)->seconds();
    deliverEinvoices();
    expect(submittedDocument($note)['AccountingCustomerParty'][0]['Party'][0]['PartyLegalEntity'][0]['RegistrationName'][0]['_'])->toBe('General Public');

    closeDay('2026-11-11');
    atKl('2026-12-01 00:20:00');
    consolidate();
    [$consolidated] = documents(InvoiceKind::ConsolidatedInvoice);
    expect(coveredOrders($consolidated))->toBe([$small['order']])
        ->and(documents(InvoiceKind::GeneralPublicInvoice))->toHaveCount(1)
        ->and(documents(InvoiceKind::ConsolidatedRefundNote))->toBe([]);
});

test('a sale above RM 10,000 on a day still open gets its invoice 24 hours after the sale', function () {
    $big = saleOn('2026-11-10', 7, price: 1_000_000);
    $this->travel(23)->hours();
    consolidate();
    expect(documents(InvoiceKind::GeneralPublicInvoice))->toBe([]);

    $this->travel(1)->hours();
    consolidate();
    expect(array_map(fn (TaxInvoice $invoice) => $invoice->order_id, documents(InvoiceKind::GeneralPublicInvoice)))->toBe([$big['order']]);
});

test('an outlet with a November day open waits, and is built on the 5th with a warning', function () {
    $open = saleOn('2026-11-29', 1);
    saleOn('2026-11-29', 1, device: $this->pavilionDevice, token: $this->pavilionToken);
    closeDay('2026-11-29', $this->pavilionToken);

    atKl('2026-12-01 00:20:00');
    consolidate();
    expect(array_map(fn (TaxInvoice $invoice) => $invoice->outlet_id, documents(InvoiceKind::ConsolidatedInvoice)))->toBe([$this->pavilion->id]);

    atKl('2026-12-04 23:20:00');
    consolidate();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(1);

    Log::spy();
    atKl('2026-12-05 00:20:00');
    consolidate();
    $midValley = collect(documents(InvoiceKind::ConsolidatedInvoice))->firstWhere('outlet_id', $this->outlet->id);
    expect(coveredOrders($midValley))->toBe([$open['order']]);
    Log::shouldHaveReceived('warning')->with('Consolidating with a business day open', ['outlet_id' => $this->outlet->id, 'month' => '2026-11'])->once();
});

test('a sale synced on 3 December gets a supplementary document for November; one synced on 9 December goes into December\'s', function () {
    $first = saleOn('2026-11-30', 1);
    closeDay('2026-11-30');
    atKl('2026-12-01 00:20:00');
    consolidate();

    atKl('2026-12-03 10:00:00');
    $late = saleOn('2026-11-30', 2, late: true);
    atKl('2026-12-03 10:20:00');
    consolidate();
    [$november, $supplementary] = documents(InvoiceKind::ConsolidatedInvoice);
    expect([$november->period_start, $supplementary->period_start])->toBe(['2026-11-01', '2026-11-01'])
        ->and(coveredOrders($november))->toBe([$first['order']])
        ->and(coveredOrders($supplementary))->toBe([$late['order']]);

    atKl('2026-12-09 10:00:00');
    $later = saleOn('2026-11-30', 3, late: true);
    atKl('2026-12-09 10:20:00');
    consolidate();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(2);

    atKl('2027-01-01 00:20:00');
    consolidate();
    $december = collect(documents(InvoiceKind::ConsolidatedInvoice))->firstWhere('period_start', '2026-12-01');
    expect(coveredOrders($december))->toBe([$later['order']])
        ->and($december->number)->toBe('INV-2027-00001')
        ->and(lineDescriptions($december)[0])->toStartWith('Receipts 2026-11-30: ');
});

test('sales before the supplier\'s e-invoicing began are not consolidated', function () {
    CurrentTenant::run(3, fn () => $this->supplier->forceFill(['einvoicing_from' => '2026-11-04'])->save());
    saleOn('2026-11-03', 1);
    closeDay('2026-11-03');
    $after = saleOn('2026-11-04', 1);
    closeDay('2026-11-04');

    atKl('2026-12-01 00:20:00');
    consolidate();
    [$consolidated] = documents(InvoiceKind::ConsolidatedInvoice);
    expect(coveredOrders($consolidated))->toBe([$after['order']]);
});

test('a month past the size limit is split on day boundaries, each document numbered', function () {
    config(['myinvois.consolidated_max_bytes' => 1]);
    $sales = [];
    foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $date) {
        $sales[] = saleOn($date, 1);
        $sales[] = saleOn($date, 2);
        closeDay($date);
    }

    atKl('2026-12-01 00:20:00');
    consolidate();
    $documents = documents(InvoiceKind::ConsolidatedInvoice);
    expect(array_map(fn (TaxInvoice $invoice) => $invoice->number, $documents))->toBe(['INV-2026-00001', 'INV-2026-00002', 'INV-2026-00003'])
        ->and(array_map(fn (TaxInvoice $invoice) => count(coveredOrders($invoice)), $documents))->toBe([2, 2, 2])
        ->and(coveredOrders($documents[1]))->toEqualCanonicalizing([$sales[2]['order'], $sales[3]['order']]);
});

test('refunds of consolidated sales: one note against their invoice, held until it is valid; December\'s refunds of November\'s sales in December\'s note', function () {
    $first = saleOn('2026-11-20', 1, quantity: 3);
    $second = saleOn('2026-11-20', 2, quantity: 2);
    closeDay('2026-11-20');
    atKl('2026-11-21 12:00:00');
    openBusinessDay($this->outlet, $this->farid, '2026-11-21');
    refundOneWedge($first);
    closeDay('2026-11-21');
    // No refund note: the sale has no invoice of its own.
    expect(documents(InvoiceKind::RefundNote))->toBe([]);

    atKl('2026-12-01 00:20:00');
    consolidate();
    [$invoice] = documents(InvoiceKind::ConsolidatedInvoice);
    [$note] = documents(InvoiceKind::ConsolidatedRefundNote);
    expect([$note->number, $note->references_id, $note->status, $note->document, $note->total])
        ->toBe(['RN-2026-00001', $invoice->id, InvoiceStatus::Issued, null, takeawayBill(1180)['total']]);

    $this->travel(5)->seconds();
    deliverEinvoices();
    $this->travel(5)->seconds();
    deliverEinvoices();
    $document = submittedDocument($note);
    expect($document['InvoiceTypeCode'][0]['_'])->toBe('04')
        ->and($document['BillingReference'][0]['InvoiceDocumentReference'][0]['UUID'][0]['_'])->toBe($invoice->refresh()->lhdn_uuid)
        ->and(lineDescriptions($note)[0])->toStartWith('Refunds of receipts 2026-11-20: ');

    atKl('2026-12-10 12:00:00');
    openBusinessDay($this->outlet, $this->farid, '2026-12-10');
    refundOneWedge($second);
    closeDay('2026-12-10');
    atKl('2027-01-01 00:20:00');
    consolidate();
    [, $december] = documents(InvoiceKind::ConsolidatedRefundNote);
    expect([$december->references_id, $december->period_start])->toBe([$invoice->id, '2026-12-01'])
        ->and(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(1);
});

test('a refund that had a note against a credited full invoice is in the consolidated note too', function () {
    $sale = saleOn('2026-11-20', 1, quantity: 3, buyer: buyer());
    $this->travel(5)->seconds();
    deliverEinvoices();
    refundOneWedge($sale);
    $this->travel(5)->seconds();
    deliverEinvoices();
    $this->travel(5)->seconds();
    deliverEinvoices();
    [$refundNote] = documents(InvoiceKind::RefundNote);
    expect($refundNote->status)->toBe(InvoiceStatus::Valid);
    closeDay('2026-11-20');

    atKl('2026-11-25 12:00:00');
    $credit = app(TaxInvoices::class)->creditNote(invoice($sale['invoice']), 'Wrong buyer');
    expect([$credit->number, $credit->total])->toBe(['CN-2026-00001', $sale['total'] - takeawayBill(1180)['total']]);

    atKl('2026-12-01 00:20:00');
    consolidate();
    [$consolidated] = documents(InvoiceKind::ConsolidatedInvoice);
    [$note] = documents(InvoiceKind::ConsolidatedRefundNote);
    expect(coveredOrders($consolidated))->toBe([$sale['order']])
        ->and($consolidated->total)->toBe($sale['total'])
        ->and($note->references_id)->toBe($consolidated->id)
        ->and($note->total)->toBe(takeawayBill(1180)['total']);
});

test('consolidated and general-public documents are never on the feed or in the snapshot', function () {
    $big = saleOn('2026-11-10', 7, price: 1_000_000);
    saleOn('2026-11-10', 8);
    closeDay('2026-11-10');
    $cursor = readChanges($this->token)->json('next_cursor');
    atKl('2026-12-01 00:20:00');
    consolidate();
    $this->travel(5)->seconds();
    deliverEinvoices();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(1)
        ->and(documents(InvoiceKind::GeneralPublicInvoice))->toHaveCount(1);

    $changes = collect(readChanges($this->token, $cursor)->json('changes'));
    $snapshot = collect(readChanges($this->token)->json('changes'));
    expect($changes->where('type', 'tax_invoice')->all())->toBe([])
        ->and($snapshot->where('type', 'tax_invoice')->all())->toBe([])
        ->and(terminal('GET', "orders/{$big['order']}", $this->token)->json('tax_invoices'))->toBe([]);
});

test('on the 7th at 20:20, each of last month\'s consolidated documents not yet valid is a critical log', function () {
    saleOn('2026-11-20', 1);
    closeDay('2026-11-20');
    $this->myinvois->validating();
    atKl('2026-12-01 00:20:00');
    consolidate();

    Log::spy();
    atKl('2026-12-07 19:20:00');
    consolidate();
    Log::shouldNotHaveReceived('critical');
    atKl('2026-12-07 20:20:00');
    consolidate();
    Log::shouldHaveReceived('critical')->once();
});

test('pos:einvoice-consolidate runs each e-invoicing supplier; --month --force builds outside the window', function () {
    $sale = saleOn('2026-11-20', 1);
    supplier([], ['tin' => 'C99999999999', 'einvoicing' => false]);

    atKl('2026-12-12 10:20:00');
    $this->artisan('pos:einvoice-consolidate')->assertSuccessful();
    expect(documents(InvoiceKind::ConsolidatedInvoice))->toBe([]);

    $this->artisan('pos:einvoice-consolidate', ['--force' => true])->assertFailed();
    $this->artisan('pos:einvoice-consolidate', ['--month' => '2026-13'])->assertFailed();
    $this->artisan('pos:einvoice-consolidate', ['--supplier' => $this->supplier->id, '--month' => '2026-11', '--force' => true])->assertSuccessful();
    [$consolidated] = documents(InvoiceKind::ConsolidatedInvoice);
    expect(coveredOrders($consolidated))->toBe([$sale['order']]);
});

/** A manager's tax invoice request for the sold order, from Mid Valley's device; its invoice ID. */
function requestInvoice(string $orderId): string
{
    $invoiceId = (string) Str::uuid7();
    sendCommands(test()->token, [taxInvoiceRequested(nextSequence(), $orderId, invoiceId: $invoiceId, staffId: test()->farid->id)])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    return $invoiceId;
}

test('a request for a consolidated sale is accepted and declined: already_consolidated, on the feed, no number taken', function () {
    $sale = saleOn('2026-11-20', 1);
    closeDay('2026-11-20');
    atKl('2026-12-01 00:20:00');
    consolidate();
    $cursor = readChanges($this->token)->json('next_cursor');

    atKl('2026-12-02 12:00:00');
    $declined = requestInvoice($sale['order']);
    $row = invoice($declined);
    expect([$row->status, $row->number, $row->problem])->toBe([InvoiceStatus::Declined, null, ['code' => 'already_consolidated', 'errors' => []]])
        ->and($this->myinvois->submitted())->toHaveCount(1);
    $record = collect(readChanges($this->token, $cursor)->json('changes'))->where('type', 'tax_invoice')->last();
    expect($record['document'])->toMatchArray(['id' => $declined, 'order_id' => $sale['order'], 'kind' => 'invoice', 'status' => 'declined', 'number' => null, 'problem' => ['code' => 'already_consolidated', 'errors' => []]]);

    // The next invoice takes the next number: none was taken for the declined one.
    $next = saleOn('2026-12-02', 1, buyer: buyer());
    expect(invoice($next['invoice'])->number)->toBe('INV-2026-00002');
});

test('a request for a sale with its general-public invoice is declined general_public_invoice_issued', function () {
    $big = saleOn('2026-11-10', 7, price: 1_000_000);
    closeDay('2026-11-10');
    consolidate();

    atKl('2026-11-11 12:00:00');
    $declined = invoice(requestInvoice($big['order']));
    expect([$declined->status, $declined->problem['code']])->toBe([InvoiceStatus::Declined, 'general_public_invoice_issued']);
});

test('a request committed before the run keeps its sale out of the general-public invoice and the month', function () {
    $big = saleOn('2026-11-10', 7, price: 1_000_000);
    $small = saleOn('2026-11-10', 8);
    $bigInvoice = requestInvoice($big['order']);
    $smallInvoice = requestInvoice($small['order']);
    closeDay('2026-11-10');
    atKl('2026-12-01 00:20:00');
    consolidate();

    expect([invoice($bigInvoice)->number, invoice($smallInvoice)->number])->toBe(['INV-2026-00001', 'INV-2026-00002'])
        ->and(documents(InvoiceKind::GeneralPublicInvoice))->toBe([])
        ->and(documents(InvoiceKind::ConsolidatedInvoice))->toBe([]);
});

test('a declined request is forgotten after 30 days, with its buyer', function () {
    $sale = saleOn('2026-11-20', 1);
    closeDay('2026-11-20');
    atKl('2026-12-01 00:20:00');
    consolidate();
    $declined = requestInvoice($sale['order']);
    expect(invoice($declined)->buyer)->not->toBeNull();
    $prune = fn () => $this->artisan('model:prune', ['--model' => [TaxInvoice::class]])->assertSuccessful();

    $this->travel(29)->days();
    $prune();
    expect(TaxInvoice::query()->withoutGlobalScopes()->whereKey($declined)->exists())->toBeTrue();
    $this->travel(2)->days();
    $prune();
    expect(TaxInvoice::query()->withoutGlobalScopes()->whereKey($declined)->exists())->toBeFalse()
        ->and(documents(InvoiceKind::ConsolidatedInvoice))->toHaveCount(1);
});

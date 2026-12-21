<?php

use App\Domain\Staff\Role;
use App\Einvoice\DeliverEinvoices;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use App\Einvoice\OutboxAction;
use App\Einvoice\SendTaxInvoiceEmail;
use App\Einvoice\TaxInvoiceMail;
use App\Einvoice\TaxInvoices;
use App\Models\EinvoiceOutboxRow;
use App\Models\Item;
use App\Models\TaxInvoice;
use App\Outbox\OutboxStatus;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeMyInvois;

/*
 * Taking tax invoices to LHDN (B14a): DeliverEinvoices submits a supplier's issued invoices, polls their submission to
 * valid or invalid, backs off while MyInvois is out of reach, parks while it refuses the supplier's credentials, looks a
 * number up when a submission's answer was lost, and holds a refund note until its invoice is valid. Against
 * FakeMyInvois: nothing reaches LHDN.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->myinvois = fakeMyInvois();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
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

test('an issued invoice is submitted at once, and found valid at its first poll: the link stored, the buyer emailed', function () {
    $sale = invoicedSale();

    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Submitted)
        ->and($invoice->lhdn_uuid)->toBe($this->myinvois->uuidOf('INV-2026-00001'))
        ->and($invoice->submission_uid)->not->toBeNull();
    [$sent] = $this->myinvois->submitted();
    expect($sent['number'])->toBe('INV-2026-00001')
        ->and($sent['bytes'])->toBe($invoice->document)
        ->and($sent['hash'])->toBe(hash('sha256', $invoice->document))
        ->and($sent['document']['Invoice'][0]['AccountingCustomerParty'][0]['Party'][0]['PartyLegalEntity'][0]['RegistrationName'][0]['_'])->toBe('Syarikat Maju Jaya Sdn. Bhd.');
    $submission = $this->myinvois->calls('submit')[0];
    expect($submission->header('Authorization'))->toBe(['Bearer myinvois-token-1'])
        ->and($this->myinvois->calls('token')[0]->header('onbehalfof'))->toBe(['C21638015020']);

    [$submit, $poll] = einvoiceRows();
    expect([$submit->action, $submit->status, $poll->action, $poll->status])->toBe([OutboxAction::Submit, OutboxStatus::Delivered, OutboxAction::Poll, OutboxStatus::Pending]);

    $this->travel(5)->seconds();
    deliverEinvoices();

    $invoice->refresh();
    expect($invoice->status)->toBe(InvoiceStatus::Valid)
        ->and($invoice->validation_url)->toStartWith(FakeMyInvois::PORTAL.'/'.$invoice->lhdn_uuid.'/share/')
        ->and($invoice->validated_at)->not->toBeNull()
        ->and(einvoiceRows()[1]->status)->toBe(OutboxStatus::Delivered);
    Mail::assertSent(TaxInvoiceMail::class, fn (TaxInvoiceMail $mail) => $mail->hasTo('finance@majujaya.test') && $mail->invoice['number'] === 'INV-2026-00001' && $mail->invoice['validation_url'] === $invoice->validation_url);

    // The feed has each step.
    $statuses = collect(readChanges($this->token)->json('changes'))->where('type', 'tax_invoice')->pluck('document.status')->all();
    expect($statuses)->toBe(['valid']);
});

test('no email when the buyer gave none', function () {
    invoicedSale(buyer: buyer(['email' => null]));
    $this->travel(5)->seconds();
    deliverEinvoices();

    Mail::assertNothingSent();
});

test('a document found invalid keeps LHDN\'s error codes and paths', function () {
    $this->myinvois->invalid();
    $sale = invoicedSale();
    $this->travel(5)->seconds();
    deliverEinvoices();

    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Invalid)
        ->and($invoice->problem)->toBe(['code' => 'invalid', 'errors' => [
            ['code' => 'Error03', 'target' => null],
            ['code' => 'CF321', 'target' => 'Invoice.AccountingCustomerParty.Party.PartyIdentification.ID'],
        ]]);
    Mail::assertNothingSent();
});

test('a document refused in its submission is invalid at once', function () {
    $this->myinvois->refuse('INV-2026-00001', 'CF404');
    $sale = invoicedSale();

    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Invalid)
        ->and($invoice->problem)->toBe(['code' => 'CF404', 'errors' => [['code' => 'CF404', 'target' => 'Invoice.IssueDate']]])
        ->and(einvoiceRows()[0]->status)->toBe(OutboxStatus::Rejected);
});

test('still validating, the poll comes back after 5, 15, 60 and 300 seconds, then hourly', function () {
    $this->myinvois->validating();
    $sale = invoicedSale();

    $waits = [];
    foreach (range(1, 6) as $ignored) {
        $row = einvoiceRows($sale['invoice'])[1];
        $this->travelTo($row->next_attempt_at);
        deliverEinvoices();
        $row->refresh();
        $waits[] = (int) round(now()->diffInSeconds($row->next_attempt_at));
    }

    expect($waits)->toBe([15, 60, 300, 3600, 3600, 3600]);
});

test('a 429 waits its Retry-After; a 5xx backs off', function () {
    $this->myinvois->then('submit', 429, ['error' => ['code' => 'TooManyRequests']], ['Retry-After' => '120']);
    $sale = invoicedSale();

    [$row] = einvoiceRows();
    expect([$row->status, $row->attempts, $row->last_error])->toBe([OutboxStatus::Pending, 1, 'unavailable 429'])
        ->and((int) round(now()->diffInSeconds($row->next_attempt_at)))->toBe(120);

    $this->myinvois->then('submit', 503);
    $this->travelTo($row->next_attempt_at);
    deliverEinvoices();
    $row->refresh();
    expect([$row->attempts, (int) round(now()->diffInSeconds($row->next_attempt_at))])->toBe([2, 120]);

    $this->travelTo($row->next_attempt_at);
    deliverEinvoices();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted);
});

test('a 401 gets a fresh token once', function () {
    $this->myinvois->then('submit', 401);
    $sale = invoicedSale();

    expect($this->myinvois->tokens())->toBe(2)
        ->and(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted);
});

test('a 403 parks the supplier\'s rows; the sweep tries them again hourly', function () {
    Log::spy();
    $this->myinvois->then('submit', 403, ['error' => ['code' => 'Forbidden']]);
    $sale = invoicedSale();

    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Parked);
    Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'refuses the supplier'));

    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted);
});

test('a submission whose answer was lost is looked up by its number before it is sent again', function () {
    $this->myinvois->acceptThenTimeout();
    $sale = invoicedSale();

    [$row] = einvoiceRows();
    expect([$row->status, $row->last_error])->toBe([OutboxStatus::Pending, 'unanswered']);

    $this->travelTo($row->next_attempt_at);
    deliverEinvoices();

    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Submitted)
        ->and($invoice->lhdn_uuid)->toBe($this->myinvois->uuidOf('INV-2026-00001'))
        // Not sent again (Http::fake records no request that threw, so the lost one is not counted).
        ->and(count($this->myinvois->calls('submit')))->toBe(0)
        ->and(count($this->myinvois->calls('search')))->toBe(1)
        ->and($this->myinvois->calls('search')[0]->data()['searchQuery'])->toBe('INV-2026-00001');
});

test('a timeout before LHDN had it: not found, so sent again', function () {
    $this->myinvois->timeout('submit');
    $sale = invoicedSale();

    $this->travelTo(einvoiceRows()[0]->next_attempt_at);
    deliverEinvoices();

    // Sent again once (the timed-out request is not recorded by Http::fake).
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted)
        ->and(count($this->myinvois->calls('search')))->toBe(1)
        ->and(count($this->myinvois->calls('submit')))->toBe(1);
});

test('a duplicate answer is looked up as a lost one', function () {
    $this->myinvois->acceptThenTimeout();
    $sale = invoicedSale();
    $row = einvoiceRows()[0];
    // Sent again before the lookup (as a retry would), LHDN calls it a duplicate.
    $row->forceFill(['last_error' => null])->save();
    $this->myinvois->then('submit', 422, ['error' => ['code' => 'DuplicateSubmission', 'message' => 'Duplicate']]);
    $this->travelTo($row->next_attempt_at);
    deliverEinvoices();

    // Looked up in the same run, and found.
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted)
        ->and(count($this->myinvois->calls('search')))->toBe(1)
        ->and($row->refresh()->status)->toBe(OutboxStatus::Delivered);
});

test('past its 72 hours, a submission is given up: failed, a critical log, the problem on the feed', function () {
    Log::spy();
    $this->myinvois->then('submit', 500);
    $sale = invoicedSale();

    $this->travel(73)->hours();
    $this->myinvois->then('submit', 500);
    deliverEinvoices();

    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Failed)
        ->and(invoice($sale['invoice'])->problem)->toBe(['code' => 'not_submitted', 'errors' => []]);
    Log::shouldHaveReceived('critical')->once();
});

test('another 4xx fails the rows at once: the document or the supplier is wrong', function () {
    $this->myinvois->then('submit', 400, ['error' => ['code' => 'BadStructure', 'details' => [['code' => 'BadArgument', 'target' => 'documents[0].documentHash']]]]);
    $sale = invoicedSale();

    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Failed)
        ->and(invoice($sale['invoice'])->problem)->toBe(['code' => 'BadStructure', 'errors' => [['code' => 'BadArgument', 'target' => 'documents[0].documentHash']]]);
});

test('a refund note waits for its invoice to be valid, then references it', function () {
    $sale = invoicedSale(quantity: 3);
    refundWedge($sale);

    $note = TaxInvoice::query()->withoutGlobalScopes()->where('kind', InvoiceKind::RefundNote)->sole();
    expect([$note->number, $note->status, $note->document])->toBe(['RN-2026-00001', InvoiceStatus::Issued, null])
        ->and(count($this->myinvois->submitted()))->toBe(1);

    $this->travel(5)->seconds();
    deliverEinvoices();

    $note->refresh();
    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Valid)
        ->and($note->status)->toBe(InvoiceStatus::Submitted);
    $sent = $this->myinvois->submitted()[1];
    expect($sent['number'])->toBe('RN-2026-00001')
        ->and($sent['document']['Invoice'][0]['InvoiceTypeCode'][0]['_'])->toBe('04')
        ->and($sent['document']['Invoice'][0]['BillingReference'][0]['InvoiceDocumentReference'][0])->toBe([
            'ID' => [['_' => 'INV-2026-00001']],
            'UUID' => [['_' => $invoice->lhdn_uuid]],
        ]);
    // Only the invoice's buyer email: none for the note.
    Mail::assertSent(TaxInvoiceMail::class, 1);
});

test('submissions go in batches of up to 100', function () {
    config(['myinvois.submit_batch' => 2]);
    $this->myinvois->then('submit', 503)->then('submit', 503)->then('submit', 503);
    invoicedSale();
    invoicedSale();
    invoicedSale();
    expect(collect(einvoiceRows())->every(fn (EinvoiceOutboxRow $row) => $row->status === OutboxStatus::Pending))->toBeTrue();

    $this->travel(2)->minutes();
    deliverEinvoices();

    expect(array_map(fn ($request) => count($request->data()['documents']), array_slice($this->myinvois->calls('submit'), 3)))->toBe([2, 1]);
});

test('the email job reads the buyer when sent, and its payload holds no address', function () {
    $sale = invoicedSale();
    $job = new SendTaxInvoiceEmail(3, $sale['invoice']);
    expect(serialize($job))->not->toContain('majujaya');
});

test('the local MyInvois takes and validates every document, for the dev stack', function () {
    config(['myinvois.fake' => true]);
    Http::preventStrayRequests();
    $sale = invoicedSale();
    $this->travel(5)->seconds();
    deliverEinvoices();

    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Valid)
        ->and($invoice->validation_url)->toContain('/share/')
        ->and($this->myinvois->calls())->toBe([]);
    Cache::flush();
});

/*
| The sweep (pos:einvoice-outbox) and the retry (pos:einvoice-outbox-retry)
*/

test('the sweep takes the due rows of each supplier, as no command since has', function () {
    $this->myinvois->then('submit', 503);
    $sale = invoicedSale();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Issued);

    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Issued);

    $this->travel(2)->minutes();
    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Submitted);
});

test('the sweep unparks a supplier at most hourly, and gives up parked rows past their time', function () {
    $this->myinvois->then('submit', 403)->then('submit', 403);
    $sale = invoicedSale();
    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Parked);

    // Unparked, refused again, parked again: not tried again within the hour.
    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Parked);
    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(count($this->myinvois->calls('submit')))->toBe(2);

    Log::spy();
    $this->travel(73)->hours();
    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(einvoiceRows()[0]->status)->toBe(OutboxStatus::Failed)
        ->and(invoice($sale['invoice'])->problem)->toBe(['code' => 'not_authorised', 'errors' => []]);
    Log::shouldHaveReceived('critical')->once();
});

test('the retry puts given-up rows back with a fresh time, for one invoice or all', function () {
    $this->myinvois->then('submit', 400, ['error' => ['code' => 'BadStructure']])->then('submit', 400, ['error' => ['code' => 'BadStructure']]);
    $first = invoicedSale();
    $second = invoicedSale();
    expect(array_map(fn (EinvoiceOutboxRow $row) => $row->status, einvoiceRows()))->toBe([OutboxStatus::Failed, OutboxStatus::Failed]);

    $this->artisan('pos:einvoice-outbox-retry', ['--invoice' => $first['invoice']])->expectsOutputToContain('1 tax invoice(s)')->assertSuccessful();
    expect(invoice($first['invoice'])->status)->toBe(InvoiceStatus::Submitted)
        ->and(invoice($first['invoice'])->problem)->toBeNull()
        ->and(invoice($second['invoice'])->status)->toBe(InvoiceStatus::Issued);

    $this->artisan('pos:einvoice-outbox-retry')->expectsOutputToContain('1 tax invoice(s)')->assertSuccessful();
    expect(invoice($second['invoice'])->status)->toBe(InvoiceStatus::Submitted)
        ->and(einvoiceRows($second['invoice'])[0]->give_up_at->greaterThan(now()->addHours(71)))->toBeTrue();
});

/*
 * Cancelling at LHDN and watching for the buyer's rejection (B14c).
 */

/** The sale's invoice found valid at its poll. */
function validSale(): array
{
    $sale = invoicedSale();
    test()->travel(5)->seconds();
    deliverEinvoices();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Valid);

    return $sale;
}

/** @return list<EinvoiceOutboxRow> the invoice's rows of the action */
function rowsOf(string $invoiceId, OutboxAction $action): array
{
    return array_values(array_filter(einvoiceRows($invoiceId), fn (EinvoiceOutboxRow $row) => $row->action === $action));
}

test('a cancel while LHDN is out of reach backs off, and past the 72 hours is given up: cancel_window_passed, still valid', function () {
    $sale = validSale();
    $this->myinvois->then('cancel', 503);
    app(TaxInvoices::class)->requestCancel(invoice($sale['invoice']), 'Wrong buyer');

    [$row] = rowsOf($sale['invoice'], OutboxAction::Cancel);
    $invoice = invoice($sale['invoice']);
    expect([$row->status, $invoice->status, $invoice->reason])->toBe([OutboxStatus::Pending, InvoiceStatus::Valid, 'Wrong buyer'])
        ->and($row->give_up_at->equalTo($invoice->validated_at->addHours(72)))->toBeTrue();

    $this->travelTo($row->give_up_at->addSecond());
    $this->myinvois->then('cancel', 503);
    deliverEinvoices();
    [$row] = rowsOf($sale['invoice'], OutboxAction::Cancel);
    $invoice = invoice($sale['invoice']);
    expect([$row->status, $invoice->status, $invoice->problem['code']])->toBe([OutboxStatus::Failed, InvoiceStatus::Valid, 'cancel_window_passed']);
});

test('a cancel refused the supplier\'s credentials is parked; the invoice stays valid', function () {
    $sale = validSale();
    $this->myinvois->then('cancel', 403, ['error' => ['code' => 'Forbidden']]);
    app(TaxInvoices::class)->requestCancel(invoice($sale['invoice']), 'Wrong buyer');

    [$row] = rowsOf($sale['invoice'], OutboxAction::Cancel);
    expect([$row->status, invoice($sale['invoice'])->status])->toBe([OutboxStatus::Parked, InvoiceStatus::Valid]);

    $this->artisan('pos:einvoice-outbox')->assertSuccessful();
    expect(invoice($sale['invoice'])->status)->toBe(InvoiceStatus::Cancelled);
});

test('a valid invoice is read back at 24, 48 and 71 hours, then no more', function () {
    $sale = validSale();
    $watch = rowsOf($sale['invoice'], OutboxAction::Watch);
    $validated = invoice($sale['invoice'])->validated_at;
    expect(array_map(fn (EinvoiceOutboxRow $row) => (int) $validated->diffInHours($row->next_attempt_at), $watch))->toBe([24, 48, 71]);

    foreach ($watch as $row) {
        $this->travelTo($row->next_attempt_at);
        deliverEinvoices();
    }
    $this->travel(1)->days();
    deliverEinvoices();
    expect(array_map(fn (EinvoiceOutboxRow $row) => $row->status, rowsOf($sale['invoice'], OutboxAction::Watch)))->toBe(array_fill(0, 3, OutboxStatus::Delivered))
        ->and(invoice($sale['invoice'])->rejection_requested_at)->toBeNull()
        ->and(count($this->myinvois->calls('details')))->toBe(3);
});

test('the buyer\'s rejection request is recorded and logged, not acted on', function () {
    Log::spy();
    $sale = validSale();
    $this->myinvois->rejectionRequested('INV-2026-00001');

    $this->travelTo(rowsOf($sale['invoice'], OutboxAction::Watch)[0]->next_attempt_at);
    deliverEinvoices();
    $invoice = invoice($sale['invoice']);
    expect($invoice->rejection_requested_at)->not->toBeNull()
        ->and($invoice->status)->toBe(InvoiceStatus::Valid);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'reject'));
});

test('a document cancelled in LHDN\'s portal is cancelled here at the next watch', function () {
    $sale = validSale();
    $this->myinvois->cancelledInPortal('INV-2026-00001');

    $this->travelTo(rowsOf($sale['invoice'], OutboxAction::Watch)[0]->next_attempt_at);
    deliverEinvoices();
    $invoice = invoice($sale['invoice']);
    expect($invoice->status)->toBe(InvoiceStatus::Cancelled)
        ->and($invoice->cancelled_at)->not->toBeNull();
});

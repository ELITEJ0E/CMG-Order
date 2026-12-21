<?php

use App\Domain\Staff\Role;
use App\Einvoice\DeliverEinvoices;
use App\Einvoice\TaxInvoicePage;
use App\Models\Item;
use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/*
 * The buyer's copy (B14a), `GET /i/{token}`: no sign-in, the token the key; the invoice as LHDN has it, with the buyer's
 * name, TIN and address but never their phone or email; kept out of search engines and caches.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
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

    $orderId = (string) Str::uuid7();
    $bill = takeawayBill(2360);
    sendCommands($this->token, [
        ...openWith(1, $orderId, [soldLine($this->wedges, 2)]),
        taxInvoiceRequested(3, $orderId, staffId: $this->farid->id),
        paymentTaken(4, $orderId, 'card', $bill['total']),
        envelope(5, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk();
    $this->invoice = TaxInvoice::query()->withoutGlobalScopes()->sole();
});

/** @return list<string> what is wrong with the page document, as its schema says */
function pageErrors(array $page): array
{
    $validator = new Validator(max_errors: 10, stop_at_first_error: false);
    $validator->resolver()->registerPrefix('https://pos.genie.test/contracts/', resource_path('contracts').'/');
    $result = $validator->validate(json_decode(json_encode($page, JSON_THROW_ON_ERROR)), 'https://pos.genie.test/contracts/receipts/tax-invoice-page.schema.json');

    return $result->isValid() ? [] : array_keys((new ErrorFormatter)->format($result->error()));
}

test('the page shows the invoice as LHDN has it, the buyer without phone or email, out of caches', function () {
    $this->travel(5)->seconds();
    DeliverEinvoices::dispatchSync($this->supplier->id);
    $this->invoice->refresh();

    $response = $this->get("/i/{$this->invoice->view_token}")->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('Tax invoice INV-2026-00001')
        ->assertSee('Validated by LHDN')
        ->assertSee('Syarikat Maju Jaya Sdn. Bhd.')
        ->assertSee('C2584563200')
        ->assertSee('Jalan Bukit Bintang')
        ->assertSee('2 &times; Cheesy Potato Wedges', false)
        ->assertSee('RM25.02')
        ->assertSee($this->invoice->validation_url, false)
        ->assertDontSee('+60123456789')
        ->assertDontSee('finance@majujaya.test');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $page = CurrentTenant::run(3, fn () => TaxInvoicePage::document($this->invoice));
    expect(pageErrors($page))->toBe([])
        ->and($page['totals'])->toBe(['subtotal' => 2360, 'tax_exclusive' => 2360, 'tax' => 142, 'tax_inclusive' => 2502, 'rounding' => 0, 'payable' => 2502])
        ->and($page['buyer'])->not->toHaveKeys(['phone', 'email']);
});

test('before LHDN has validated it, the page says so', function () {
    $this->get("/i/{$this->invoice->view_token}")->assertOk()->assertSee('Awaiting validation by LHDN');
});

test('an unknown token, or a withdrawn invoice\'s, is not found', function () {
    $this->get('/i/'.str_repeat('a', 32))->assertNotFound();
    $this->get('/i/not-a-token')->assertNotFound();

    $token = $this->invoice->view_token;
    $this->invoice->forceFill(['status' => 'withdrawn'])->save();
    $this->get("/i/{$token}")->assertNotFound();
});

test('the page is throttled per address', function () {
    config(['pos.receipts.requests_per_minute' => 2]);
    $this->get("/i/{$this->invoice->view_token}")->assertOk();
    $this->get("/i/{$this->invoice->view_token}")->assertOk();
    $this->get("/i/{$this->invoice->view_token}")->assertTooManyRequests();
});

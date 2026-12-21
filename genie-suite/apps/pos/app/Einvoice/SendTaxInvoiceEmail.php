<?php

namespace App\Einvoice;

use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails a validated tax invoice to its buyer (B14a), when they gave an email. The job carries the invoice's ID, never
 * the address: it is read from the encrypted buyer when sent, so the queue never holds it. The buyer is kept for the
 * invoice's retention (LHDN's 7 years), not forgotten as an e-receipt's address is.
 */
final class SendTaxInvoiceEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $tenantId, public readonly string $taxInvoiceId) {}

    public function handle(): void
    {
        CurrentTenant::run($this->tenantId, function (): void {
            $invoice = TaxInvoice::query()->find($this->taxInvoiceId);
            $email = $invoice?->buyer()?->email;
            if ($invoice === null || $invoice->status !== InvoiceStatus::Valid || $email === null) {
                return;
            }

            Mail::to($email)->send(new TaxInvoiceMail(TaxInvoicePage::document($invoice)));
        });
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Could not email a tax invoice to its buyer', ['tax_invoice_id' => $this->taxInvoiceId]);
    }
}

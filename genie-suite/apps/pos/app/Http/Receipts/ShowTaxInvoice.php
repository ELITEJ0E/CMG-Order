<?php

namespace App\Http\Receipts;

use App\Einvoice\InvoiceStatus;
use App\Einvoice\TaxInvoicePage;
use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Response;

/**
 * The buyer's copy of a tax invoice or refund note (B14a), `GET /i/{token}`: no sign-in, the token (128 random bits,
 * made at issue) is the key. Its status shows whether LHDN has validated it, and once valid, LHDN's validation link.
 * A withdrawn invoice or any other token is not found, telling nothing. Kept out of search engines, caches and
 * referrers.
 */
final class ShowTaxInvoice
{
    public function __invoke(string $token): Response
    {
        // Across Tenants: the token is all the visitor has, and it is unique across them.
        $invoice = TaxInvoice::query()
            ->withoutGlobalScope('tenant')
            ->where('view_token', $token)
            ->whereNotIn('status', [InvoiceStatus::Requested, InvoiceStatus::Withdrawn, InvoiceStatus::Declined])
            ->first();

        abort_if($invoice === null, 404);

        $page = CurrentTenant::run($invoice->tenant_id, fn () => TaxInvoicePage::document($invoice));

        return response()
            ->view('receipts.tax-invoice', ['invoice' => $page])
            ->withHeaders([
                'X-Robots-Tag' => 'noindex, nofollow',
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'no-store, private',
            ]);
    }
}

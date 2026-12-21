<?php

namespace App\Console;

use App\Einvoice\TaxInvoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * After an incident or a fix (B14a): puts the tax invoices' steps given up (`failed`) or parked back to be taken to
 * LHDN, each with a fresh time to give up. The Back Office's retry does the same for one invoice.
 */
#[Signature('pos:einvoice-outbox-retry {--invoice= : Only this tax invoice\'s steps}')]
#[Description('Take the tax invoices given up for LHDN again')]
final class RetryEinvoiceOutbox extends Command
{
    public function handle(TaxInvoices $invoices): int
    {
        $invoice = $this->option('invoice');
        $count = $invoices->retry(is_string($invoice) ? $invoice : null);

        $this->components->info("{$count} tax invoice(s) put back to be taken to LHDN.");

        return self::SUCCESS;
    }
}

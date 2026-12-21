<?php

namespace App\Console;

use App\Einvoice\DeliverEinvoices;
use App\Einvoice\TaxInvoices;
use App\Models\EinvoiceOutboxRow;
use App\Models\TaxInvoice;
use App\Outbox\OutboxStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Every minute (routes/console.php): takes each supplier's due tax invoices to LHDN (B14a; DeliverEinvoices), in case
 * no command since has, and polls the submissions waiting. At most hourly per supplier, puts its parked steps (LHDN
 * refused its credentials) back to be tried; parked steps count toward their time to give up, and fail after it.
 */
#[Signature('pos:einvoice-outbox')]
#[Description('Take the tax invoices due to LHDN, and try parked ones again hourly')]
final class SweepEinvoiceOutbox extends Command
{
    public const UNPARK_EVERY_SECONDS = 3600;

    public function handle(TaxInvoices $invoices): int
    {
        $this->giveUpParked($invoices);

        foreach ($this->suppliers(OutboxStatus::Parked) as $supplierId) {
            if (Cache::add("einvoice:unpark:{$supplierId}", true, self::UNPARK_EVERY_SECONDS)) {
                EinvoiceOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Parked)
                    ->whereIn('tax_invoice_id', TaxInvoice::query()->withoutGlobalScope('tenant')->where('supplier_id', $supplierId)->select('id'))
                    ->update(['status' => OutboxStatus::Pending, 'next_attempt_at' => now(), 'updated_at' => now()]);
            }
        }

        foreach ($this->suppliers(OutboxStatus::Pending, due: true) as $supplierId) {
            DeliverEinvoices::dispatch($supplierId);
        }

        return self::SUCCESS;
    }

    private function giveUpParked(TaxInvoices $invoices): void
    {
        $expired = EinvoiceOutboxRow::query()->withoutGlobalScope('tenant')->where('status', OutboxStatus::Parked)->where('give_up_at', '<=', now())
            ->with(['taxInvoice' => fn ($query) => $query->withoutGlobalScope('tenant')])->get();

        foreach ($expired as $row) {
            $invoice = $row->taxInvoice;
            Log::critical('Gave up taking an e-invoice to LHDN: its supplier\'s credentials were refused throughout', ['supplier_id' => $invoice->supplier_id, 'tax_invoice_id' => $invoice->id, 'number' => $invoice->number, 'action' => $row->action->value]);
            DB::transaction(function () use ($row, $invoice, $invoices): void {
                $row->forceFill(['status' => OutboxStatus::Failed, 'last_error' => 'parked'])->save();
                $invoice->forceFill(['problem' => ['code' => 'not_authorised', 'errors' => []]])->save();
                $invoices->publish($invoice, null);
            });
        }
    }

    /** @return list<string> the suppliers with steps in the status (and due, for pending ones) */
    private function suppliers(OutboxStatus $status, bool $due = false): array
    {
        return TaxInvoice::query()->withoutGlobalScope('tenant')
            ->whereIn('id', EinvoiceOutboxRow::query()->withoutGlobalScope('tenant')->where('status', $status)
                ->when($due, fn ($query) => $query->where('next_attempt_at', '<=', now()))
                ->select('tax_invoice_id'))
            ->distinct()
            ->pluck('supplier_id')
            ->all();
    }
}

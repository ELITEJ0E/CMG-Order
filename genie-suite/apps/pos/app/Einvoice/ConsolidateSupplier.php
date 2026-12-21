<?php

namespace App\Einvoice;

use App\Models\Outlet;
use App\Models\Supplier;
use App\Models\TaxInvoice;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * A supplier's own books, hourly (B14c; Consolidations): the general-public invoices due, then, from the 1st to the 7th
 * of a month (Malaysian time) [LHDN: check 13], last month's consolidated invoices and refund notes for each of its
 * outlets that is ready. From the 8th the month is closed: what is left goes into the next month's. On the 7th at
 * 20:00 KL, a critical log for each of last month's consolidated documents not yet valid. Given a month (operations,
 * after a missed window), it builds that month; forced, regardless of readiness, with a warning. One run at a time per
 * supplier.
 */
final class ConsolidateSupplier implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    /** @param  string|null  $month  `Y-m`: that month instead of last month in the window */
    public function __construct(public readonly string $supplierId, public readonly ?string $month = null, public readonly bool $force = false) {}

    public function uniqueId(): string
    {
        return $this->supplierId;
    }

    public function handle(Consolidations $consolidations): void
    {
        $supplier = Supplier::query()->withoutGlobalScope('tenant')->find($this->supplierId);
        if ($supplier === null || ! $supplier->einvoicing) {
            return;
        }

        CurrentTenant::run($supplier->tenant_id, function () use ($supplier, $consolidations): void {
            $now = CarbonImmutable::now(TaxInvoices::YEAR_ZONE);
            $issued = $consolidations->generalPublic($supplier);

            $month = $this->month ?? ($this->inWindow($now) ? $now->subMonthNoOverflow()->format('Y-m') : null);
            if ($month !== null) {
                if ($this->force) {
                    Log::warning('Consolidating a month by hand, regardless of its business days and window', ['supplier_id' => $supplier->id, 'month' => $month]);
                }
                foreach (Outlet::query()->where('supplier_id', $supplier->id)->orderBy('code')->get() as $outlet) {
                    array_push($issued, ...$consolidations->month($supplier, $outlet, $month, $this->force));
                    array_push($issued, ...$consolidations->refunds($supplier, $outlet, $month));
                }
            }

            if ($issued !== []) {
                DeliverEinvoices::dispatch($supplier->id);
            }

            if ($now->day === (int) config('myinvois.consolidate_until_day') && $now->hour === 20) {
                $this->checkDeadline($supplier, $now->subMonthNoOverflow()->format('Y-m'));
            }
        });
    }

    private function inWindow(CarbonImmutable $now): bool
    {
        return $now->day >= (int) config('myinvois.consolidate_from_day') && $now->day <= (int) config('myinvois.consolidate_until_day');
    }

    /** The deadline is today: each of last month's consolidated documents not yet valid is a critical log. */
    private function checkDeadline(Supplier $supplier, string $month): void
    {
        [$start] = Consolidations::period($month);
        TaxInvoice::query()->where('supplier_id', $supplier->id)
            ->whereIn('kind', [InvoiceKind::ConsolidatedInvoice, InvoiceKind::ConsolidatedRefundNote])
            ->where('period_start', $start)
            ->where('status', '<>', InvoiceStatus::Valid)
            ->orderBy('number')
            ->each(fn (TaxInvoice $invoice) => Log::critical('A consolidated e-invoice is not valid on the day it is due at LHDN', [
                'supplier_id' => $supplier->id,
                'outlet_id' => $invoice->outlet_id,
                'number' => $invoice->number,
                'status' => $invoice->status->value,
            ]));
    }
}

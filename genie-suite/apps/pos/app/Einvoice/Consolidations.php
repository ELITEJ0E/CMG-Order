<?php

namespace App\Einvoice;

use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Einvoice\Consolidation;
use App\Domain\Einvoice\EinvoiceDocument;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderStatus;
use App\Models\Order as OrderRow;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Supplier;
use App\Models\TaxInvoice;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The supplier's own books (B14c): every real sale of an e-invoicing outlet ends up in exactly one e-invoice.
 *
 * - **General public** (every run) [LHDN: check 19]: a sale above `myinvois.consolidation_limit` is never consolidated;
 *   once its business day is closed or it is 24 hours old (the till can still take a buyer's request that day), it
 *   gets its own invoice to General Public.
 * - **The month** (the first days of the next, per outlet) [LHDN: check 13, 15, 16, 20, 21]: every sale of the outlet
 *   closed on or before the month's last day and on or after the supplier's `einvoicing_from`, with no live invoice
 *   (TaxInvoice::live()), not above the limit, not covered already, and whose own invoice was not cancelled or credited
 *   in the last `myinvois.reissue_grace_hours` (time for the Back Office to re-issue: a departure from slice-B14c's
 *   call 3, notes-B14c.md), goes into the outlet's consolidated invoice: one line per counter per day per run of
 *   receipt numbers, split on day boundaries into several documents past `myinvois.consolidated_max_bytes`. A later
 *   run that finds more (a late sync) builds a supplementary document.
 * - **Refunds** [LHDN: check 22]: each sale refund of a consolidated order, dated on or before the month's last day and
 *   not yet in a consolidated refund note, goes into a consolidated refund note against the invoice covering its order.
 *
 * Each pass runs in its own transaction under the supplier's lock (TaxInvoices::lockSupplier), so a till's request
 * committed first keeps its sale out, and one after is declined. The figures are the device's (ADR-050).
 */
final readonly class Consolidations
{
    /** Hours after a sale above the limit closed that it gets its general-public invoice, its day closed or not. */
    public const int GENERAL_PUBLIC_AFTER_HOURS = 24;

    public function __construct(private TaxInvoices $invoices) {}

    /**
     * Issues each sale above the limit at the supplier's outlets its general-public invoice, once due.
     *
     * @return list<TaxInvoice>
     */
    public function generalPublic(Supplier $supplier): array
    {
        if ($supplier->einvoicing_from === null) {
            return [];
        }

        return DB::transaction(function () use ($supplier): array {
            $this->invoices->lockSupplier($supplier->id);
            $due = $this->sales($supplier)
                ->whereIn('orders.outlet_id', Outlet::query()->withoutGlobalScope('tenant')->where('supplier_id', $supplier->id)->select('id'))
                ->where('orders.total', '>', $this->limit())
                ->where(fn (Builder $query) => $query
                    ->where('orders.closed_at', '<=', now()->subHours(self::GENERAL_PUBLIC_AFTER_HOURS))
                    ->orWhereExists(fn (Builder $day) => $day->selectRaw('1')->from('business_days')
                        ->whereColumn('business_days.outlet_id', 'orders.outlet_id')
                        ->whereColumn('business_days.business_date', 'orders.closed_business_date')
                        ->where('business_days.status', 'closed')))
                ->orderBy('orders.closed_business_date')->orderBy('orders.id')
                ->pluck('orders.id');

            $issued = [];
            foreach ($due as $orderId) {
                $row = OrderRow::query()->withoutGlobalScope('tenant')->findOrFail($orderId);
                $issued[] = $this->invoices->issueGeneralPublic($row, $supplier->id);
                Log::info('Issued a sale above the consolidation limit its e-invoice to General Public', ['supplier_id' => $supplier->id, 'order_id' => $orderId, 'number' => end($issued)->number]);
            }

            return $issued;
        });
    }

    /**
     * Builds the outlet's consolidated invoices for the month (`Y-m`) from its sales not covered yet; none when it has
     * none, or when it is not ready and not forced.
     *
     * @return list<TaxInvoice>
     */
    public function month(Supplier $supplier, Outlet $outlet, string $month, bool $force = false): array
    {
        if ($supplier->einvoicing_from === null || (! $force && ! $this->ready($outlet, $month, CarbonImmutable::now(TaxInvoices::YEAR_ZONE)))) {
            return [];
        }
        [$start, $end] = self::period($month);

        return DB::transaction(function () use ($supplier, $outlet, $start, $end): array {
            $this->invoices->lockSupplier($supplier->id);
            $sales = $this->sales($supplier)
                ->where('orders.outlet_id', $outlet->id)
                ->where('orders.closed_business_date', '<=', $end)
                ->where('orders.total', '<=', $this->limit())
                ->select(['orders.id', 'orders.document'])
                ->orderBy('orders.id');

            /** @var list<array{0: string, 1: ConsolidatedEntry}> $entries */
            $entries = [];
            foreach ($sales->lazy(500) as $row) {
                $entries[] = [$row->id, ConsolidatedEntry::sale(OrderDocument::fromArray(json_decode($row->document, true, flags: JSON_THROW_ON_ERROR)))];
            }
            if ($entries === []) {
                return [];
            }

            $issued = [];
            foreach ($this->split($entries, $supplier, $outlet, $start, $end) as $chunk) {
                $invoice = $this->document($supplier, $outlet, InvoiceKind::ConsolidatedInvoice, null, $start, $end, array_sum(array_map(fn (array $entry) => $entry[1]->total->sen, $chunk)));
                foreach (array_chunk($chunk, 1000) as $rows) {
                    DB::table('consolidated_orders')->insert(array_map(fn (array $entry) => ['tax_invoice_id' => $invoice->id, 'tenant_id' => $supplier->tenant_id, 'order_id' => $entry[0]], $rows));
                }
                $issued[] = $this->invoices->issue($invoice, $invoice->total, null);
                Log::info('Built a consolidated e-invoice', ['supplier_id' => $supplier->id, 'outlet_id' => $outlet->id, 'number' => $invoice->number, 'period_start' => $start, 'orders' => count($chunk)]);
            }

            return $issued;
        });
    }

    /**
     * Raises a consolidated refund note for each consolidated invoice with sale refunds dated on or before the month's
     * last day not yet in a note; each built once its invoice is valid.
     *
     * @return list<TaxInvoice>
     */
    public function refunds(Supplier $supplier, Outlet $outlet, string $month): array
    {
        [$start, $end] = self::period($month);

        return DB::transaction(function () use ($supplier, $outlet, $start, $end): array {
            $this->invoices->lockSupplier($supplier->id);
            $refunds = DB::table('refunds')
                ->join('consolidated_orders', fn ($join) => $join->on('consolidated_orders.order_id', '=', 'refunds.order_id')->whereNull('consolidated_orders.released_at'))
                ->where('refunds.tenant_id', $supplier->tenant_id)
                ->where('refunds.outlet_id', $outlet->id)
                ->where('refunds.kind', 'sale')
                ->where('refunds.business_date', '<=', $end)
                ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('consolidated_refunds')
                    ->whereColumn('consolidated_refunds.order_id', 'refunds.order_id')
                    ->whereColumn('consolidated_refunds.refund_id', 'refunds.id')
                    ->whereNull('consolidated_refunds.released_at'))
                ->orderBy('consolidated_orders.tax_invoice_id')->orderBy('refunds.order_id')->orderBy('refunds.id')
                ->get(['consolidated_orders.tax_invoice_id', 'refunds.order_id', 'refunds.id', 'refunds.total']);

            $issued = [];
            foreach ($refunds->groupBy('tax_invoice_id') as $invoiceId => $group) {
                $note = $this->document($supplier, $outlet, InvoiceKind::ConsolidatedRefundNote, (string) $invoiceId, $start, $end, (int) $group->sum('total'));
                DB::table('consolidated_refunds')->insert($group->map(fn (object $refund) => ['tax_invoice_id' => $note->id, 'tenant_id' => $supplier->tenant_id, 'order_id' => $refund->order_id, 'refund_id' => $refund->id])->all());
                $issued[] = $this->invoices->issue($note, $note->total, null);
                Log::info('Raised a consolidated refund note', ['supplier_id' => $supplier->id, 'outlet_id' => $outlet->id, 'number' => $note->number, 'refunds' => $group->count()]);
            }

            return $issued;
        });
    }

    /**
     * Whether the outlet's month can be built: no business day dated in it still open there, or, from
     * `myinvois.consolidate_anyway_day` of the next month, regardless (a warning).
     */
    public function ready(Outlet $outlet, string $month, CarbonImmutable $now): bool
    {
        [$start, $end] = self::period($month);
        $open = DB::table('business_days')->where('outlet_id', $outlet->id)->whereBetween('business_date', [$start, $end])->where('status', '<>', 'closed')->exists();
        if (! $open) {
            return true;
        }
        if ($now->setTimezone(TaxInvoices::YEAR_ZONE)->day >= (int) config('myinvois.consolidate_anyway_day')) {
            Log::warning('Consolidating with a business day open', ['outlet_id' => $outlet->id, 'month' => $month]);

            return true;
        }

        return false;
    }

    /**
     * The month's first and last day.
     *
     * @return array{0: string, 1: string}
     */
    public static function period(string $month): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $month, TaxInvoices::YEAR_ZONE);

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /**
     * The supplier's sales from its `einvoicing_from` on: sold, with no live invoice, not covered by a consolidated
     * invoice, and no invoice of theirs cancelled or credited within the re-issue grace.
     */
    private function sales(Supplier $supplier): Builder
    {
        $grace = now()->subHours((int) config('myinvois.reissue_grace_hours'));

        return DB::table('orders')
            ->where('orders.tenant_id', $supplier->tenant_id)
            ->whereIn('orders.status', [OrderStatus::Completed->value, OrderStatus::PartiallyRefunded->value, OrderStatus::Refunded->value])
            ->where('orders.closed_business_date', '>=', $supplier->einvoicing_from)
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('consolidated_orders')
                ->whereColumn('consolidated_orders.order_id', 'orders.id')
                ->whereNull('consolidated_orders.released_at'))
            ->whereNotExists(TaxInvoice::query()->withoutGlobalScope('tenant')->live()->whereColumn('tax_invoices.order_id', 'orders.id')->toBase())
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('tax_invoices as corrected')
                ->whereColumn('corrected.order_id', 'orders.id')
                ->whereIn('corrected.kind', [InvoiceKind::Invoice->value, InvoiceKind::GeneralPublicInvoice->value])
                ->where(fn (Builder $recent) => $recent
                    ->where('corrected.cancelled_at', '>', $grace)
                    ->orWhereExists(fn (Builder $credit) => $credit->selectRaw('1')->from('tax_invoices as credit')
                        ->whereColumn('credit.references_id', 'corrected.id')
                        ->where('credit.kind', InvoiceKind::CreditNote->value)
                        ->whereIn('credit.status', array_map(fn (InvoiceStatus $status) => $status->value, TaxInvoices::STANDING))
                        ->where('credit.issued_at', '>', $grace))));
    }

    /**
     * The entries in documents within the size limit, split on day boundaries; a day alone past it is one document.
     *
     * @param  list<array{0: string, 1: ConsolidatedEntry}>  $entries
     * @return list<list<array{0: string, 1: ConsolidatedEntry}>>
     */
    private function split(array $entries, Supplier $supplier, Outlet $outlet, string $start, string $end): array
    {
        $byDay = [];
        foreach ($entries as $entry) {
            $byDay[$entry[1]->businessDate][] = $entry;
        }
        ksort($byDay, SORT_STRING);

        $taxRate = OutletSettings::of($outlet)->charges()->taxRate;
        $max = (int) config('myinvois.consolidated_max_bytes');
        $chunks = [];
        $current = [];
        foreach ($byDay as $day) {
            $candidate = [...$current, ...$day];
            if ($current !== [] && $this->bytes($candidate, $taxRate, $supplier, $start, $end) > $max) {
                $chunks[] = $current;
                $candidate = $day;
            }
            $current = $candidate;
        }
        $chunks[] = $current;

        if (count($chunks) > 1) {
            Log::info('Split a consolidated e-invoice by size', ['outlet_id' => $outlet->id, 'documents' => count($chunks)]);
        }

        return $chunks;
    }

    /** @param  list<array{0: string, 1: ConsolidatedEntry}>  $entries */
    private function bytes(array $entries, Rate $taxRate, Supplier $supplier, string $start, string $end): int
    {
        $entries = array_column($entries, 1);
        $document = EinvoiceDocument::consolidated(
            Consolidation::lines($entries, Consolidation::SALES),
            Money::sum(array_map(fn (ConsolidatedEntry $entry) => $entry->rounding, $entries)),
            array_merge(...array_map(fn (ConsolidatedEntry $entry) => $entry->tenders, $entries)),
            $taxRate,
            $supplier->toDocument(),
            'INV-0000-00000',
            new DateTimeImmutable,
            $start,
            $end,
        );

        return strlen(EinvoiceDocument::encode($document));
    }

    /** A consolidated document's row, to be issued. */
    private function document(Supplier $supplier, Outlet $outlet, InvoiceKind $kind, ?string $referencesId, string $start, string $end, int $total): TaxInvoice
    {
        $invoice = (new TaxInvoice)->forceFill([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $supplier->tenant_id,
            'supplier_id' => $supplier->id,
            'outlet_id' => $outlet->id,
            'kind' => $kind,
            'references_id' => $referencesId,
            'status' => InvoiceStatus::Requested,
            'period_start' => $start,
            'period_end' => $end,
            'total' => $total,
        ]);
        $invoice->save();

        return $invoice;
    }

    private function limit(): int
    {
        return (int) config('myinvois.consolidation_limit');
    }
}

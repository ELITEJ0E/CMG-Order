<?php

namespace App\Einvoice;

use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Order\OrderDocument;
use App\Models\TaxInvoice;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What a consolidated document counts (B14c): the entries of the orders a consolidated invoice covers
 * (`consolidated_orders`), or of the sale refunds a consolidated refund note covers (`consolidated_refunds`), read from
 * the orders' documents in chunks. Used to build the document at issue or at submit, so TaxInvoices does not depend on
 * Consolidations.
 */
final class ConsolidatedEntries
{
    private const int CHUNK = 500;

    /** @return list<ConsolidatedEntry> */
    public static function for(TaxInvoice $invoice): array
    {
        $refunds = $invoice->kind === InvoiceKind::ConsolidatedRefundNote;
        $covered = DB::table($refunds ? 'consolidated_refunds as covered' : 'consolidated_orders as covered')
            ->join('orders', fn ($join) => $join->on('orders.tenant_id', '=', 'covered.tenant_id')->on('orders.id', '=', 'covered.order_id'))
            ->where('covered.tax_invoice_id', $invoice->id)
            ->select(['orders.id', 'orders.document'])
            ->when($refunds, fn ($query) => $query->addSelect('covered.refund_id'))
            ->orderBy('orders.id')
            ->when($refunds, fn ($query) => $query->orderBy('covered.refund_id'));

        $entries = [];
        foreach ($covered->lazy(self::CHUNK) as $row) {
            $order = OrderDocument::fromArray(json_decode($row->document, true, flags: JSON_THROW_ON_ERROR));
            $entries[] = $refunds
                ? ConsolidatedEntry::refund($order, $order->refund($row->refund_id) ?? throw new LogicException("Order {$order->id} has no refund {$row->refund_id}."))
                : ConsolidatedEntry::sale($order);
        }

        return $entries;
    }
}

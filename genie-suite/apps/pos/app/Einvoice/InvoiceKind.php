<?php

namespace App\Einvoice;

use App\Domain\Einvoice\EinvoiceDocument;
use App\Domain\Einvoice\Series;

/**
 * What a row of `tax_invoices` is: a full tax invoice for an order, a refund note for one refund of an invoiced order
 * (B14a); a general-public invoice for a sale above RM 10,000 nobody asked an invoice for, the outlet's consolidated
 * invoice for a month, a consolidated refund note for refunds of its sales, a credit note for what an invoice still
 * stands for (B14c). Each has its LHDN type code and its numbering series: every invoice kind draws from the supplier's
 * one `INV` series. Whether a document has a buyer is the row's (`buyer`), not the kind's.
 */
enum InvoiceKind: string
{
    case Invoice = 'invoice';
    case RefundNote = 'refund_note';
    case CreditNote = 'credit_note';
    case GeneralPublicInvoice = 'general_public_invoice';
    case ConsolidatedInvoice = 'consolidated_invoice';
    case ConsolidatedRefundNote = 'consolidated_refund_note';

    public function series(): Series
    {
        return match ($this) {
            self::Invoice, self::GeneralPublicInvoice, self::ConsolidatedInvoice => Series::Invoice,
            self::RefundNote, self::ConsolidatedRefundNote => Series::RefundNote,
            self::CreditNote => Series::CreditNote,
        };
    }

    public function typeCode(): string
    {
        return match ($this) {
            self::Invoice, self::GeneralPublicInvoice, self::ConsolidatedInvoice => EinvoiceDocument::INVOICE,
            self::RefundNote, self::ConsolidatedRefundNote => EinvoiceDocument::REFUND_NOTE,
            self::CreditNote => EinvoiceDocument::CREDIT_NOTE,
        };
    }

    /** A note: it references an invoice, and its document waits for that invoice's LHDN UUID. */
    public function isNote(): bool
    {
        return in_array($this, [self::RefundNote, self::CreditNote, self::ConsolidatedRefundNote], true);
    }

    /** An invoice an order can have of its own (the till's, a re-issue, or to General Public): never consolidated. */
    public function isOrderInvoice(): bool
    {
        return in_array($this, [self::Invoice, self::GeneralPublicInvoice], true);
    }

    /** One of the outlet's consolidated documents for a month. */
    public function isConsolidated(): bool
    {
        return in_array($this, [self::ConsolidatedInvoice, self::ConsolidatedRefundNote], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }
}

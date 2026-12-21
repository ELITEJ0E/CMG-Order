<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

/**
 * A supplier's numbering series (B14a): invoices (full, and B14c's consolidated: one unbroken series in the supplier's
 * books), refund notes, credit notes. Each runs per supplier per calendar year.
 */
enum Series: string
{
    case Invoice = 'INV';
    case RefundNote = 'RN';
    case CreditNote = 'CN';
}

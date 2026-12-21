<?php

namespace App\Einvoice;

/**
 * Where a tax invoice or note is (B14a): `requested` (on an order not sold yet: no number) → `issued` (numbered, its
 * document built, queued for LHDN) → `submitted` (LHDN took the submission: its UUID known) → `valid` or `invalid`.
 * `withdrawn`: its order was cancelled or voided before it was sold (the buyer cleared). `cancelled` (B14c): cancelled
 * at LHDN within 72 hours of validation. `declined` (B14c): a till's request for a sale the server already put in a
 * consolidated or general-public e-invoice, or that has a re-issued invoice (`problem` says which); kept 30 days with
 * its buyer, never numbered. An `invalid` one goes back to `issued` once its buyer is corrected, under the same number.
 */
enum InvoiceStatus: string
{
    case Requested = 'requested';
    case Issued = 'issued';
    case Submitted = 'submitted';
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';
    case Declined = 'declined';

    /** Numbered and on its way to LHDN, or there. */
    public function isIssued(): bool
    {
        return in_array($this, [self::Issued, self::Submitted, self::Valid, self::Invalid, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}

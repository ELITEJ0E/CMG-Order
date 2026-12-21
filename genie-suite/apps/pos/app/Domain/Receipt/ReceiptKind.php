<?php

declare(strict_types=1);

namespace App\Domain\Receipt;

/**
 * A receipt the customer asked for on the Paid screen (the prototype's Print, Email and QR e-receipt). No receipt is
 * the default and is not recorded.
 */
enum ReceiptKind: string
{
    /** Printed at the counter (T12); recorded for the reprint count (B8). */
    case Print = 'print';
    /** Sent to the address the customer gave, which the server keeps only until the mail is sent. */
    case Email = 'email';
    /** The QR e-receipt shown to the customer: a link to the receipt's page. */
    case Qr = 'qr';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }
}

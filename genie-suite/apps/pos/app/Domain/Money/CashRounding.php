<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * Bank Negara Malaysia's rounding mechanism: a total paid in cash is rounded to the nearest 5 sen (1–2 sen down,
 * 3–4 up to 5, 6–7 down to 5, 8–9 up). Only cash is rounded; card, QR and e-wallet pay the exact total. A split bill
 * rounds each part paid in cash on its own.
 */
final class CashRounding
{
    public static function toFiveSen(Money $total): RoundedCash
    {
        // The nearest multiple of 5, on the magnitude, so a cash refund rounds as the mirror of a cash sale.
        $sign = $total->sen < 0 ? -1 : 1;
        $magnitude = abs($total->sen);
        $rounded = $sign * intdiv($magnitude + 2, 5) * 5;

        return new RoundedCash(Money::sen($rounded), Money::sen($rounded - $total->sen));
    }
}

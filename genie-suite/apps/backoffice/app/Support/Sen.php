<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Money in sen (minor units), as the portal shows it: `RM 12.50`.
 */
final class Sen
{
    /** A business's currency (`businesses.currency`) => the symbol shown (as Settings → Rewards shows it). */
    public const SYMBOLS = ['MYR' => 'RM', 'USD' => '$', 'SGD' => 'S$', 'IDR' => 'Rp', 'THB' => '฿', 'PHP' => '₱', 'VND' => '₫'];

    public static function format(int $sen, ?string $currency = 'MYR'): string
    {
        $currency = $currency ?: 'MYR';
        $sign = $sen < 0 ? '−' : '';

        return $sign.(self::SYMBOLS[$currency] ?? $currency).' '.number_format(abs($sen) / 100, 2);
    }
}

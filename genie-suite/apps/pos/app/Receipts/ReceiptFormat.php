<?php

namespace App\Receipts;

/** How the receipt's views print its figures: sen as ringgit, basis points as a percentage. No floats. */
final class ReceiptFormat
{
    /** 15160 as "RM151.60", -2 as "-RM0.02". */
    public static function money(int $sen): string
    {
        $sign = $sen < 0 ? '-' : '';
        $sen = abs($sen);

        return sprintf('%sRM%s.%02d', $sign, number_format(intdiv($sen, 100)), $sen % 100);
    }

    /** 1000 as "10%", 650 as "6.5%". */
    public static function rate(int $basisPoints): string
    {
        $whole = intdiv($basisPoints, 100);
        $fraction = rtrim(sprintf('%02d', $basisPoints % 100), '0');

        return $fraction === '' ? "{$whole}%" : "{$whole}.{$fraction}%";
    }

    public static function tender(string $tender, ?string $provider): string
    {
        $name = match ($tender) {
            'cash' => 'Cash',
            'card' => 'Card',
            'duitnow' => 'DuitNow QR',
            'ewallet' => 'E-wallet',
            default => $tender,
        };

        return $provider === null ? $name : "{$name} ({$provider})";
    }

    /**
     * A payment receipt's part (B10): "Guest 1 of 4", "Check 1 of 2", "Payment 1"; the rest paid as one is "Rest of
     * the bill".
     *
     * @param  array{mode: string, number: ?int, parts: ?int}  $part
     */
    public static function part(array $part): string
    {
        if ($part['number'] === null) {
            return 'Rest of the bill';
        }

        return match ($part['mode']) {
            'equal' => "Guest {$part['number']} of {$part['parts']}",
            'item' => "Check {$part['number']} of {$part['parts']}",
            default => "Payment {$part['number']}",
        };
    }

    /**
     * A check's share of a line other checks share too: "½ of 2×", "2/3 of 1×".
     *
     * @param  array{weight: int, of: int}  $share
     */
    public static function share(array $share, int $quantity): string
    {
        $fraction = $share['weight'] === 1 && $share['of'] === 2 ? '½' : "{$share['weight']}/{$share['of']}";

        return "{$fraction} of {$quantity}×";
    }
}

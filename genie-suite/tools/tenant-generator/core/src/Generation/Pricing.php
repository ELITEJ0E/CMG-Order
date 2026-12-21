<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

/** Integer money: whole-percent charges rounded half up, and Malaysia's 5-sen cash rounding. */
final class Pricing
{
    /** Adjustment by the last digit of the sen: 1–2 down to 0, 3–4 up to 5, 6–7 down to 5, 8–9 up to 10. */
    private const CASH_ROUNDING = [0, -1, -2, 2, 1, 0, -1, -2, 2, 1];

    /** $percent of $amount, rounded half up. */
    public static function percentOf(int $amount, int $percent): int
    {
        return intdiv($amount * $percent + 50, 100);
    }

    /** The signed adjustment that rounds a cash amount to the nearest 5 sen. */
    public static function cashRounding(int $amount): int
    {
        return self::CASH_ROUNDING[$amount % 10];
    }
}

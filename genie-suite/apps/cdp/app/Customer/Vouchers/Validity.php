<?php

namespace App\Customer\Vouchers;

use Carbon\CarbonImmutable;

/**
 * Which days a copy of a Voucher can be used (ADR-041): the Voucher's own, counted from the day the copy was issued, or,
 * for a Direct to Wallet Voucher, from its first day until it is paused or ended (ADR-049). For `Days` and `MonthEnd`,
 * the Voucher's `valid_until` is the last day it can be issued.
 */
enum Validity: string
{
    /** From the Voucher's first day to its last. */
    case Fixed = 'fixed';

    /** For `validity_days` days from the day the copy was issued, that day included. */
    case Days = 'days';

    /**
     * From the day the copy was issued to the end of the month it is for: the month it was issued, or when it is given
     * for a day (a birthday Automation's, issued days ahead), the later of that month and the day's. A birthday-month
     * Voucher's.
     */
    case MonthEnd = 'month_end';

    /**
     * From the Voucher's first day, with no last day: a Direct to Wallet Voucher's (v1.1's Until Paused), in Wallets
     * while it is active and until it is ended. Its `valid_until` is null, and so is its copies' `expires_on`.
     */
    case UntilPaused = 'until_paused';

    /**
     * A copy's first and last days, issued on the Malaysian day given; no last day for `UntilPaused`. `$occasion` is the
     * day the copy is for, if any (a birthday): only `MonthEnd` uses it.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    public function copyDays(CarbonImmutable $validFrom, ?CarbonImmutable $validUntil, ?int $days, CarbonImmutable $issuedOn, ?CarbonImmutable $occasion = null): array
    {
        return match ($this) {
            self::Fixed, self::UntilPaused => [$validFrom, $validUntil],
            self::Days => [$issuedOn, $issuedOn->addDays(max(1, (int) $days) - 1)],
            self::MonthEnd => [$issuedOn, self::monthEnd($issuedOn, $occasion)],
        };
    }

    /**
     * The last day of the issue month, or of the occasion's month when that is later: compared as calendar months, so
     * the occasion's timezone does not matter.
     */
    private static function monthEnd(CarbonImmutable $issuedOn, ?CarbonImmutable $occasion): CarbonImmutable
    {
        $month = $occasion !== null && $occasion->format('Y-m') > $issuedOn->format('Y-m') ? $occasion : $issuedOn;

        return $issuedOn->setDate($month->year, $month->month, 1)->endOfMonth()->startOfDay();
    }
}

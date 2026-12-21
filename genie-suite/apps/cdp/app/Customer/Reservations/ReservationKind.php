<?php

namespace App\Customer\Reservations;

enum ReservationKind: string
{
    /** Points spent as cash on a mini program order (slice 13b). */
    case Points = 'points';

    /** A copy of a Voucher used on a mobile app order (slice 7). */
    case Voucher = 'voucher';

    /** A copy of a cash voucher paying a mobile app order (ADR-041): several can pay one order. */
    case CashVoucher = 'cash_voucher';

    /** Whether it holds a copy of a Voucher, discount or cash. */
    public function isVoucher(): bool
    {
        return $this === self::Voucher || $this === self::CashVoucher;
    }
}

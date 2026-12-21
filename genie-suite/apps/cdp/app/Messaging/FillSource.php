<?php

namespace App\Messaging;

/**
 * What a Broadcast fills one of its template's blanks with: something of each Member's, the Member's copy of the
 * Campaign's Voucher, or a fixed text.
 */
enum FillSource: string
{
    case FirstName = 'first_name';
    case PointsBalance = 'points_balance';
    case LastOutlet = 'last_outlet';
    case VoucherName = 'voucher_name';
    case VoucherExpiry = 'voucher_expiry';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::FirstName => 'Member\'s first name',
            self::PointsBalance => 'Member\'s points balance',
            self::LastOutlet => 'Member\'s last outlet',
            self::VoucherName => 'Campaign voucher\'s name',
            self::VoucherExpiry => 'Campaign voucher\'s expiry',
            self::Text => 'Fixed text',
        };
    }
}

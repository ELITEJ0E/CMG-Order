<?php

namespace App\Customer\Vouchers;

/**
 * Who can use a Voucher (CDP prototype v1.1 `voucher-builder.html`, Who Can Use It): every Member, the Members on some
 * of the programme's tiers, or the Members in some Segments (VoucherEligibility).
 */
enum WhoCanUse: string
{
    case All = 'all';
    case Tiers = 'tiers';
    case Segments = 'segments';
}

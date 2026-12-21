<?php

namespace App\Customer\Vouchers;

enum MemberVoucherStatus: string
{
    /** In the Wallet, and may be held on an order. */
    case Unused = 'unused';

    /** A completed order used it. A void or full refund of that order makes it unused again (slice 06b, D10). */
    case Used = 'used';
}

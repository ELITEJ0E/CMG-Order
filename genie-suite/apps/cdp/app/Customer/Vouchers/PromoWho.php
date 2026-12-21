<?php

namespace App\Customer\Vouchers;

/**
 * Who can collect a promo Voucher's code (v1.1's Who Can Collect the Code; ADR-050): any Member, those who joined after
 * the code went live, or those who joined before it.
 */
enum PromoWho: string
{
    case Any = 'any';
    case New = 'new';
    case Existing = 'existing';
}

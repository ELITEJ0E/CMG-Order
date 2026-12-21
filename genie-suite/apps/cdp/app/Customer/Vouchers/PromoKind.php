<?php

namespace App\Customer\Vouchers;

/**
 * A promo Voucher's codes (CDP prototype v1.1 `voucher-builder.html` Promo Code; ADR-050): one Shared code for every
 * Member, for posters, social posts and SMS; or Unique single-use codes, each collected once, by one Member.
 */
enum PromoKind: string
{
    case Shared = 'shared';
    case Unique = 'unique';
}

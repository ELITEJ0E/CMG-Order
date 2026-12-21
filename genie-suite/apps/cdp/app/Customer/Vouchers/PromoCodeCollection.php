<?php

namespace App\Customer\Vouchers;

/**
 * A promo code collected (ADR-050): the copy now in the Member's Wallet, and its Voucher as the Wallet lists it.
 */
final readonly class PromoCodeCollection
{
    public function __construct(public MemberVoucher $copy, public WalletEntry $entry) {}
}

<?php

namespace App\Customer\Vouchers;

/**
 * How Members get a Voucher (CDP prototype v1.1 `voucher-builder.html`, Distribution), a term (ADR-049): saved to the
 * catalogue, for Campaigns, Automations, Rewards (Redeem with Points is one), tiers and referrals to give out; or Direct
 * to Wallet, in every eligible Member's Wallet while it is active, which nothing gives out; or Promo Code (ADR-050):
 * Members type one of its codes in the app to collect a copy, which nothing else gives out either.
 */
enum Distribution: string
{
    case Catalogue = 'catalogue';
    case Wallet = 'wallet';
    case PromoCode = 'promo_code';
}

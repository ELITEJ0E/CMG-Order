<?php

namespace App\Customer\Vouchers;

/**
 * The kinds of order a Voucher can be kept to (slice 7, D6).
 */
enum OrderType: string
{
    case DineIn = 'dine_in';
    case Pickup = 'pickup';
    case Delivery = 'delivery';
}

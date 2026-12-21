<?php

namespace App\Campaigns;

/**
 * Whom a Campaign's Follow Up goes to (K2d): only Members the Campaign already messaged, so its results stay in one
 * place, less those who have since ordered, or used the Campaign's Voucher. It gives no second Voucher.
 */
enum FollowUp: string
{
    case NotOrdered = 'not_ordered';
    case NotUsed = 'not_used';
}

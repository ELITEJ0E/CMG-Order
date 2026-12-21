<?php

namespace App\Customer\Loyalty;

/**
 * How a Member whose points no longer reach their tier moves down at a review (HITL 35): one tier at a time, so they
 * are reviewed again at the next review day, or straight to the tier their points reach.
 */
enum TierMoveDown: string
{
    case OneTier = 'one_tier';
    case Qualified = 'qualified';
}

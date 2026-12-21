<?php

declare(strict_types=1);

namespace App\Domain\Outlet;

/**
 * The look of the customer screen (the prototype's `K70_BRANDS`): the merchant's own, or Beely's. Each is a set of
 * colours and radii the device holds; the outlet picks one.
 */
enum CustomerDisplayTheme: string
{
    /** Cream, orange, 20px corners. */
    case HungryHouse = 'hungry_house';
    /** Pale blue-grey, indigo, 16px corners. */
    case Beely = 'beely';
}

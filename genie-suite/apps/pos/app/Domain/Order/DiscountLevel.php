<?php

declare(strict_types=1);

namespace App\Domain\Order;

enum DiscountLevel: string
{
    /** Off the whole bill, shared over its lines; at most one per order. */
    case Bill = 'bill';
    /** Off one unit of one line: the line it is pinned to, or the first line of its category. */
    case Item = 'item';
}

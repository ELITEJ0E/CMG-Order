<?php

declare(strict_types=1);

namespace App\Domain\Order;

/**
 * How an order is served: the values of the CDP's `OrderCompleted.v1` `order_type`. The POS takes dine-in (at a table)
 * and takeaway; delivery is an online or platform order (B12). Only dine-in has table service, so only it pays a
 * service charge; a takeaway or delivery order is eaten elsewhere, so every line is takeaway.
 */
enum OrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';
    case Delivery = 'delivery';

    public function hasTableService(): bool
    {
        return $this === self::DineIn;
    }

    /** Whether `$line` is eaten elsewhere: the whole order is, or the line was flipped to takeaway at the table. */
    public function isTakeaway(Line $line): bool
    {
        return $this !== self::DineIn || $line->takeaway;
    }
}

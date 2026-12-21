<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use App\Models\OrderLine;

/**
 * What a refund by items comes to, in sen: each line's share of what the order
 * collected. The charges and the points discount spread over the lines by their
 * part of the subtotal:
 *
 *   share  = round(unit_price × qty × total / subtotal), half up
 *   amount = the shares' sum, but exactly what is left when every unit of every
 *            line is then refunded (so the order's refunds add up to its total),
 *            and never more than is left
 *
 * Pure: it reads the order, its lines and their refund lines as loaded. The
 * order's page works the same figures out in the browser (the Refund card's
 * script), and App\Orders\RefundOrder again with the order locked.
 */
final class RefundShares
{
    /** A line's share of the order's total for `$qty` of its units. */
    public static function share(OrderLine $line, int $qty, Order $order): int
    {
        if ($qty <= 0 || $order->subtotal <= 0) {
            return 0;
        }
        $part = $line->unit_price * $qty * $order->total;

        // round($part / subtotal) half up, in integers (the browser's Math.round gives the same).
        return intdiv(2 * $part + $order->subtotal, 2 * $order->subtotal);
    }

    /**
     * The units of each line not yet refunded.
     *
     * @return array<int, int> order line ID => units left
     */
    public static function left(Order $order): array
    {
        $left = [];
        foreach ($order->lines as $line) {
            $left[$line->id] = max(0, $line->qty - $line->refundedQty());
        }

        return $left;
    }

    /**
     * What refunding these units comes to.
     *
     * @param  array<int, int>  $qtyByLineId  order line ID => units to refund (each at most what is left of it)
     */
    public static function amountFor(Order $order, array $qtyByLineId): int
    {
        $left = self::left($order);
        $sum = 0;
        $everything = true;
        foreach ($order->lines as $line) {
            $qty = $qtyByLineId[$line->id] ?? 0;
            $sum += self::share($line, $qty, $order);
            $everything = $everything && $qty >= $left[$line->id];
        }

        return $everything ? $order->left() : min($sum, $order->left());
    }
}

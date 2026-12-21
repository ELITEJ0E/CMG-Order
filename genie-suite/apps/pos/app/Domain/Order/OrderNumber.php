<?php

declare(strict_types=1);

namespace App\Domain\Order;

/**
 * The number people read off a ticket, a receipt and the pickup queue: the outlet's prefix, the counter's number, a
 * hyphen, and the counter's own sequence in at least four digits: T1-0421 is Counter 1's 421st order. The prototype's
 * one counter shows T-0421; the counter is in the number so two counters, each numbering on its own offline, never
 * show the same one.
 */
final class OrderNumber
{
    public static function format(string $prefix, int $counterNumber, int $number): string
    {
        return sprintf('%s%d-%04d', $prefix, $counterNumber, $number);
    }
}

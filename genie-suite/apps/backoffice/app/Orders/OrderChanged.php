<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use Genie\Shared\Enums\OrderStatus;
use RuntimeException;

/**
 * Staff's action no longer fits the order: someone (or the same form, posted
 * twice) changed it in between. Nothing was written. Its message is what the
 * order's page shows: "This order is now voided." (or "now part refunded").
 */
final class OrderChanged extends RuntimeException
{
    /** @param  string|null  $state  what the order is now, as the portal calls it; the status's label when null */
    public function __construct(public readonly OrderStatus $status, ?string $state = null)
    {
        parent::__construct('This order is now '.strtolower($state ?? $status->label()).'.');
    }

    /** The order as it is now: its state among Order::states() (a paid order with refunds is "part refunded"). */
    public static function now(Order $order): self
    {
        return new self($order->status, Order::states()[$order->state()] ?? null);
    }
}

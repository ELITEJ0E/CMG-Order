<?php

declare(strict_types=1);

namespace App\Orders;

use Genie\Shared\Enums\OrderStatus;
use RuntimeException;

/**
 * A payment for an order that can no longer be paid: staff cancelled it in the
 * portal. MarkOrderPaid throws it before changing anything, so the order is
 * never reported to the CDP. Slice C's payment callback catches it, and refunds
 * the payment through the gateway or flags it for staff.
 */
final class OrderNotPayable extends RuntimeException
{
    public function __construct(public readonly string $orderUuid, public readonly OrderStatus $status)
    {
        parent::__construct("Order {$orderUuid} is {$status->value}: it can't be paid.");
    }
}

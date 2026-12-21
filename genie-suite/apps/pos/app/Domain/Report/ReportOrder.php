<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Order\BillTotals;
use App\Domain\Order\OrderStatus;

/**
 * An order as a report reads it: closed (completed, cancelled or voided) on the report's business day, refunded since or not. Its bill is the
 * device's, as the customer paid it; `flags` are its flags' codes.
 */
final readonly class ReportOrder
{
    /** @param  list<string>  $flags */
    public function __construct(
        public string $id,
        public string $displayNumber,
        public string $counterId,
        public OrderStatus $status,
        public BillTotals $bill,
        public array $flags,
    ) {}

    /** @param  array<string, mixed>  $order  as the report cases give it */
    public static function fromArray(array $order): self
    {
        return new self(
            $order['id'],
            $order['display_number'],
            $order['counter_id'],
            OrderStatus::from($order['status']),
            BillTotals::fromArray($order['bill']),
            $order['flags'],
        );
    }
}

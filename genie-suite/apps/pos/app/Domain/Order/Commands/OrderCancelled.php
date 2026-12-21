<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * An unpaid order dropped at the counter, open or held, with a reason from the catalogue's cancel list as the device
 * showed it (its text is kept, not a reference). No manager's PIN: an order that reached the kitchen unpaid is voided
 * instead (B8). Filed under the device's `business_date`: the day whose Z-report counts it (B7).
 */
final readonly class OrderCancelled implements DatedCommand, OrderCommand
{
    public function __construct(public string $orderId, public string $reason, public string $businessDate) {}

    public static function type(): string
    {
        return 'OrderCancelled';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $reason = $reader->string('reason', 200, 1);
        $businessDate = $reader->date('business_date');
        $reader->finish();

        return new self($orderId, $reason, $businessDate);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * An unpaid open order voided (B8): closed because the kitchen has it, with a void reason's text and the manager's
 * `void_unpaid_order`. Unlike a cancellation, it is counted as a void.
 */
final readonly class OrderVoided implements DatedCommand, OrderCommand
{
    public function __construct(public string $orderId, public string $reason, public string $businessDate) {}

    public static function type(): string
    {
        return 'OrderVoided';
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

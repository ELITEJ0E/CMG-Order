<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/** A held order back on a ticket (Held orders, resume). A device resuming one while it has another on its ticket holds that one first. */
final readonly class OrderResumed implements OrderCommand
{
    public function __construct(public string $orderId) {}

    public static function type(): string
    {
        return 'OrderResumed';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $reader->finish();

        return new self($orderId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/** An open walk-in order put aside (Hold), to be resumed on any device of the outlet. It keeps its number. */
final readonly class OrderHeld implements OrderCommand
{
    public function __construct(public string $orderId) {}

    public static function type(): string
    {
        return 'OrderHeld';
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

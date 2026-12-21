<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A table's order moved to another table (Move table, `go30`): its guests, seating time, rounds and Bill state go with
 * it.
 */
final readonly class OrderMoved implements OrderCommand
{
    public function __construct(public string $orderId, public string $tableId) {}

    public static function type(): string
    {
        return 'OrderMoved';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $tableId = $reader->uuid('table_id');
        $reader->finish();

        return new self($orderId, $tableId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

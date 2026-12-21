<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The order's split dropped (B10: Back to full bill, or Discard these checks), before any payment. It names the split
 * it drops: a device does not drop a split it never saw.
 */
final readonly class SplitCleared implements OrderCommand
{
    public function __construct(public string $orderId, public string $splitId) {}

    public static function type(): string
    {
        return 'SplitCleared';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $splitId = $reader->uuid7('split_id');
        $reader->finish();

        return new self($orderId, $splitId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

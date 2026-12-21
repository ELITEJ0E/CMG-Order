<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The order's member, linked or captured, taken off it (B11). Refused when the order has none.
 */
final readonly class MemberUnlinked implements OrderCommand
{
    public function __construct(public string $orderId) {}

    public static function type(): string
    {
        return 'MemberUnlinked';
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

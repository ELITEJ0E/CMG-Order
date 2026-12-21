<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A table's bill printed (Print bill): the table shows Bill until the bill next changes. A reprint is allowed; so is
 * printing with unsent lines. The printout itself is the device's.
 */
final readonly class BillPrinted implements OrderCommand
{
    public function __construct(public string $orderId) {}

    public static function type(): string
    {
        return 'BillPrinted';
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

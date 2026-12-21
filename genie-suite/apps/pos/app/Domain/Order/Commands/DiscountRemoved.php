<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/** A discount taken off an open order before payment, and the bill the device showed after. */
final readonly class DiscountRemoved implements OrderCommand
{
    public function __construct(public string $orderId, public string $discountId, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'DiscountRemoved';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $discountId = $reader->uuid('discount_id');
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $discountId, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

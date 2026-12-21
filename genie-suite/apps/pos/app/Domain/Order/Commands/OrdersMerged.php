<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * Two tables merged (Merge tables): the source order's lines, rounds and discounts go to the target order (`order_id`,
 * the second table picked), whose bill the device showed after; the source is closed as `merged`. One command over
 * both orders, applied in one transaction, so a merge never half-applies.
 */
final readonly class OrdersMerged implements OrderCommand
{
    public function __construct(public string $orderId, public string $sourceOrderId, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'OrdersMerged';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $sourceOrderId = $reader->uuid7('source_order_id');
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $sourceOrderId, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

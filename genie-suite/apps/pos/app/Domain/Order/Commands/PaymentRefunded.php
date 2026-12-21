<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Refund\RefundPart;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * One payment paid back, in whole or in part, with no lines (B8): money a closed order did not need, such as a payment
 * taken after another device completed or cancelled it (B6's flags). By the payment's tender, or in cash.
 */
final readonly class PaymentRefunded implements DatedCommand, OrderCommand
{
    public function __construct(
        public string $orderId,
        public string $refundId,
        public RefundPart $part,
        public string $reason,
        public string $businessDate,
    ) {}

    public static function type(): string
    {
        return 'PaymentRefunded';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $refundId = $reader->uuid7('refund_id');
        $part = Read::refundPart($reader);
        $reason = $reader->string('reason', 200, 1);
        $businessDate = $reader->date('business_date');
        $reader->finish();

        return new self($orderId, $refundId, $part, $reason, $businessDate);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }

    /** @return list<RefundPart> */
    public function parts(): array
    {
        return [$this->part];
    }
}

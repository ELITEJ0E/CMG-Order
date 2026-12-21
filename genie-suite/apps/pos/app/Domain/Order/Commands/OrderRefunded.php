<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Refund\RefundedLine;
use App\Domain\Refund\RefundPart;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * Units of a paid order's lines refunded (B8), all of them for a whole refund: the refund's figures as the device
 * showed them (`bill`), and its parts, each paid back against one of the order's payments, by its tender or in cash.
 * Beyond the schema: each line and each payment is named once, and the parts' amounts add up to the bill's total.
 */
final readonly class OrderRefunded implements DatedCommand, OrderCommand
{
    public const MAX_LINES = 100;

    public const MAX_PARTS = 20;

    /**
     * @param  list<RefundedLine>  $lines
     * @param  list<RefundPart>  $parts
     */
    public function __construct(
        public string $orderId,
        public string $refundId,
        public array $lines,
        public BillTotals $bill,
        public array $parts,
        public string $reason,
        public string $businessDate,
    ) {}

    public static function type(): string
    {
        return 'OrderRefunded';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $refundId = $reader->uuid7('refund_id');

        $lines = [];
        foreach ($reader->objects('lines', 1, self::MAX_LINES) as $index => $line) {
            $lineId = $line->uuid7('line_id');
            $quantity = $line->int('quantity', 1, Read::MAX_QUANTITY);
            if (in_array($lineId, array_map(fn (RefundedLine $each) => $each->lineId, $lines), true)) {
                $reader->problem("lines.{$index}.line_id", 'is listed twice: give each line once, with its quantity');
            }
            $lines[] = new RefundedLine($lineId, $quantity);
        }

        $bill = Read::bill($reader);
        $parts = Read::refundParts($reader, self::MAX_PARTS);
        $reason = $reader->string('reason', 200, 1);
        $businessDate = $reader->date('business_date');

        $amount = Money::sum(array_map(fn (RefundPart $part) => $part->amount, $parts));
        if ($parts !== [] && ! $amount->equals($bill->total)) {
            $reader->problem('payments', "the parts' amounts add up to {$amount->sen} sen, not the bill's total of {$bill->total->sen} sen");
        }
        $reader->finish();

        return new self($orderId, $refundId, $lines, $bill, $parts, $reason, $businessDate);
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
        return $this->parts;
    }
}

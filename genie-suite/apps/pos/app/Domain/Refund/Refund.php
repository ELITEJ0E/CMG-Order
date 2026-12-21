<?php

declare(strict_types=1);

namespace App\Domain\Refund;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use DateTimeImmutable;

/**
 * Money paid back on an order, final once made (B8): units of its lines (`Sale`, with the refund's `bill` as the
 * device showed it) or one payment it did not need (`Payment`, no lines and no bill). Each part is paid back against
 * one of the order's payments. It is filed under the business day it was made on, at the counter of the device that
 * made it; the cash it paid back came out of that counter's open drawer session (`drawerSessionId`; null when none was
 * open, which is flagged). `approvedBy` is the manager who approved it, if anyone did.
 */
final readonly class Refund
{
    /**
     * @param  list<RefundedLine>  $lines
     * @param  list<RefundPart>  $parts
     */
    public function __construct(
        public string $id,
        public RefundKind $kind,
        public array $lines,
        public ?BillTotals $bill,
        public array $parts,
        public string $reason,
        public string $staffId,
        public ?string $approvedBy,
        public DateTimeImmutable $refundedAt,
        public string $businessDate,
        public string $counterId,
        public ?string $drawerSessionId,
        public string $commandId,
    ) {}

    /** The sen of the order's money it settles: its parts' amounts, without cash rounding. */
    public function amount(): Money
    {
        return Money::sum(array_map(fn (RefundPart $part) => $part->amount, $this->parts));
    }

    public function rounding(): Money
    {
        return Money::sum(array_map(fn (RefundPart $part) => $part->rounding, $this->parts));
    }

    /** What changed hands: each part's amount and its rounding. */
    public function paidBack(): Money
    {
        return $this->amount()->add($this->rounding());
    }

    /** The cash paid back, out of the drawer: the cash parts' amounts and rounding. */
    public function cash(): Money
    {
        return RefundPart::cash($this->parts);
    }

    /** The units of the line it refunds. */
    public function quantityOf(string $lineId): int
    {
        return array_sum(array_map(fn (RefundedLine $line) => $line->lineId === $lineId ? $line->quantity : 0, $this->lines));
    }

    /** The sen it settles against the payment. */
    public function amountFrom(string $paymentId): Money
    {
        return Money::sum(array_map(fn (RefundPart $part) => $part->paymentId === $paymentId ? $part->amount : Money::zero(), $this->parts));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Payment\Tender;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;

/**
 * A refund as a report reads it: made on the report's business day, at the counter of the device that made it. A sale
 * refund has its figures as the device showed them (`bill`); a payment refund has none. Each part is what went back
 * by its tender.
 */
final readonly class ReportRefund
{
    /** @param  list<RefundPart>  $parts */
    public function __construct(
        public string $orderId,
        public RefundKind $kind,
        public ?BillTotals $bill,
        public array $parts,
        public string $counterId,
    ) {}

    /** @param  array<string, mixed>  $refund  as the report cases give it */
    public static function fromArray(array $refund): self
    {
        return new self(
            $refund['order_id'],
            RefundKind::from($refund['kind']),
            $refund['bill'] === null ? null : BillTotals::fromArray($refund['bill']),
            array_map(fn (array $part) => new RefundPart(
                $part['payment_id'],
                Tender::from($part['tender']),
                Money::sen($part['amount']),
                Money::sen($part['rounding']),
            ), $refund['payments']),
            $refund['counter_id'],
        );
    }
}

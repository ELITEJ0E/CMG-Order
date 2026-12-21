<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Money\Money;
use App\Domain\Payment\Tender;

/** A payment as a report reads it: taken on the report's business day, at the counter of the device that took it. */
final readonly class ReportPayment
{
    public function __construct(
        public Tender $tender,
        public Money $amount,
        public Money $rounding,
        public bool $offline,
        public string $counterId,
    ) {}

    /** @param  array<string, mixed>  $payment  as the report cases give it */
    public static function fromArray(array $payment): self
    {
        return new self(
            Tender::from($payment['tender']),
            Money::sen($payment['amount']),
            Money::sen($payment['rounding']),
            $payment['offline'],
            $payment['counter_id'],
        );
    }
}

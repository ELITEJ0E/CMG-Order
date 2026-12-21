<?php

declare(strict_types=1);

namespace App\Domain\Split;

use App\Domain\Money\CashRounding;
use App\Domain\Money\Money;
use App\Domain\Money\RoundedCash;

/** One check of a bill split by item, with its own discount share, service charge and tax. */
final readonly class Check
{
    /** @param  list<CheckLine>  $lines */
    public function __construct(
        public string $id,
        public array $lines,
        public Money $gross,
        public Money $discount,
        public Money $net,
        public Money $serviceCharge,
        public Money $tax,
        public Money $total,
    ) {}

    /** This check's total rounded to 5 sen, for when it is paid in cash. */
    public function cash(): RoundedCash
    {
        return CashRounding::toFiveSen($this->total);
    }
}

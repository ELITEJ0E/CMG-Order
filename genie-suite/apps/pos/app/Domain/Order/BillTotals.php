<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Bill\Bill;
use App\Domain\Money\Money;

/**
 * An order's bill in figures, in sen: what the device showed (and the customer paid), or what the server works out
 * with BillCalculator to check it. Rounding is not here: only a cash payment is rounded, so it belongs to the payment
 * (B6).
 */
final readonly class BillTotals
{
    public const FIELDS = ['gross', 'discount', 'net', 'service_charge', 'tax', 'total'];

    public function __construct(
        public Money $gross,
        public Money $discount,
        public Money $net,
        public Money $serviceCharge,
        public Money $tax,
        public Money $total,
    ) {}

    public static function zero(): self
    {
        return new self(Money::zero(), Money::zero(), Money::zero(), Money::zero(), Money::zero(), Money::zero());
    }

    public static function of(Bill $bill): self
    {
        return new self($bill->gross, $bill->discount, $bill->net, $bill->serviceCharge, $bill->tax, $bill->total);
    }

    /** @param  array<string, int>  $figures  each of FIELDS, in sen */
    public static function fromArray(array $figures): self
    {
        return new self(
            Money::sen($figures['gross']),
            Money::sen($figures['discount']),
            Money::sen($figures['net']),
            Money::sen($figures['service_charge']),
            Money::sen($figures['tax']),
            Money::sen($figures['total']),
        );
    }

    /** @return array{gross: int, discount: int, net: int, service_charge: int, tax: int, total: int} */
    public function toArray(): array
    {
        return [
            'gross' => $this->gross->sen,
            'discount' => $this->discount->sen,
            'net' => $this->net->sen,
            'service_charge' => $this->serviceCharge->sen,
            'tax' => $this->tax->sen,
            'total' => $this->total->sen,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Money\Money;

/**
 * A check's share of one of the order's lines (B10): its weight against the line's other shares (B2's LineShare), and
 * the device's figures for it, as B2's CheckLine: its part of the line's gross, discount and net.
 */
final readonly class SplitPartLine
{
    public function __construct(
        public string $lineId,
        public int $weight,
        public Money $gross,
        public Money $discount,
        public Money $net,
    ) {}

    /** @return array{line_id: string, weight: int, gross: int, discount: int, net: int} */
    public function toArray(): array
    {
        return [
            'line_id' => $this->lineId,
            'weight' => $this->weight,
            'gross' => $this->gross->sen,
            'discount' => $this->discount->sen,
            'net' => $this->net->sen,
        ];
    }
}

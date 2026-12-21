<?php

declare(strict_types=1);

namespace App\Domain\Split;

use App\Domain\Money\Money;

/** A check's share of one bill line: its part of the line's gross, discount and net. */
final readonly class CheckLine
{
    public function __construct(
        public string $lineId,
        public Money $gross,
        public Money $discount,
        public Money $net,
    ) {}
}

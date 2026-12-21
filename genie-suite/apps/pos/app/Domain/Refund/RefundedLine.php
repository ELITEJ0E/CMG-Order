<?php

declare(strict_types=1);

namespace App\Domain\Refund;

/** Units of one of the order's lines, refunded. */
final readonly class RefundedLine
{
    public function __construct(
        public string $lineId,
        public int $quantity,
    ) {}
}

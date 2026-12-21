<?php

declare(strict_types=1);

namespace App\Domain\Order;

use DateTimeImmutable;

/**
 * An order's bill split (B10), set by SplitSet when the cashier presses Continue to pay: its mode and its parts, each
 * part's amount fixed then (C8). A split by amount has no parts set ahead: each payment on it is its own part. It is
 * replaced (Change split) or dropped (SplitCleared, or any change to the bill) until the order holds a payment, and is
 * then locked, as the lines are.
 */
final readonly class OrderSplit
{
    /** @param  list<SplitPart>  $parts */
    public function __construct(
        public string $id,
        public SplitMode $mode,
        public array $parts,
        public DateTimeImmutable $setAt,
        public string $setBy,
    ) {}

    public function part(string $id): ?SplitPart
    {
        foreach ($this->parts as $part) {
            if ($part->id === $id) {
                return $part;
            }
        }

        return null;
    }

    /** The part's position, from 1; null when the split has no such part. */
    public function number(string $partId): ?int
    {
        foreach ($this->parts as $index => $part) {
            if ($part->id === $partId) {
                return $index + 1;
            }
        }

        return null;
    }
}

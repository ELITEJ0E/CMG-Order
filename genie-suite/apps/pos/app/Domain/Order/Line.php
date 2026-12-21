<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\InvalidQuantity;
use App\Domain\Menu\SelectedOption;
use App\Domain\Money\Money;

/**
 * One line of an order: an item at its unit price (the item's price plus its options, see ModifierSelection), a
 * quantity, a note, whether it is takeaway, and the item discount pinned to it, if any.
 */
final readonly class Line
{
    /** @param  list<SelectedOption>  $options */
    public function __construct(
        public string $id,
        public string $itemId,
        public string $categoryId,
        public Money $unitPrice,
        public int $quantity,
        public array $options = [],
        public string $note = '',
        public bool $takeaway = false,
        public ?string $discountId = null,
        public LineStatus $status = LineStatus::Unsent,
    ) {
        $unitPrice->assertNotNegative('A unit price');
        if ($quantity < 1) {
            throw InvalidQuantity::notPositive('A line quantity', $quantity);
        }
    }

    /** The unit price times the quantity: the line's share of the bill's gross. */
    public function gross(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }

    public function canMergeWith(self $other): bool
    {
        $mine = LineMergeKey::of($this);
        $theirs = LineMergeKey::of($other);

        return $mine !== null && $theirs !== null && $mine->equals($theirs);
    }

    /** This line with `$other`'s quantity added: the line kept is the first one, in its place. */
    public function mergeWith(self $other): self
    {
        if (! $this->canMergeWith($other)) {
            throw LinesCannotMerge::between($this, $other);
        }

        return $this->with(quantity: $this->quantity + $other->quantity);
    }

    public function transitionTo(LineStatus $status): self
    {
        return $this->with(status: $this->status->transitionTo($status));
    }

    private function with(?int $quantity = null, ?LineStatus $status = null): self
    {
        return new self(
            $this->id,
            $this->itemId,
            $this->categoryId,
            $this->unitPrice,
            $quantity ?? $this->quantity,
            $this->options,
            $this->note,
            $this->takeaway,
            $this->discountId,
            $status ?? $this->status,
        );
    }
}

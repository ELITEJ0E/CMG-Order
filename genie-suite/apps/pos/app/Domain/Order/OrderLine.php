<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\InvalidQuantity;
use App\Domain\Money\Money;

/**
 * A line of an order as sold: the item by its ID, with the code, name, category and price the device sold it at (from
 * its catalogue then, which may be older than the server's), the options as sold, a quantity, a note, whether it is
 * takeaway, its kitchen status, and the item discount pinned to it, if any (B6). Its unit price is the item's price plus
 * its options'; B2's Line is what the merge and the bill read. A line sent to the kitchen names its round (B9); a
 * voided one keeps its void reason's text.
 */
final readonly class OrderLine
{
    /** @param  list<SoldOption>  $options */
    public function __construct(
        public string $id,
        public string $itemId,
        public string $itemCode,
        public string $categoryId,
        public string $name,
        public Money $itemPrice,
        public int $quantity,
        public array $options = [],
        public string $note = '',
        public bool $takeaway = false,
        public LineStatus $status = LineStatus::Unsent,
        public ?string $discountId = null,
        public ?string $roundId = null,
        public ?string $voidReason = null,
    ) {
        $itemPrice->assertNotNegative('An item price');
        if ($quantity < 1) {
            throw InvalidQuantity::notPositive('A line quantity', $quantity);
        }
    }

    /** One unit: the item's price plus each option's price times its quantity. */
    public function unitPrice(): Money
    {
        return $this->itemPrice->add(Money::sum(array_map(fn (SoldOption $option) => $option->charge(), $this->options)));
    }

    /** The line as B2's rules read it, for merging and for the bill. */
    public function toLine(): Line
    {
        return new Line(
            id: $this->id,
            itemId: $this->itemId,
            categoryId: $this->categoryId,
            unitPrice: $this->unitPrice(),
            quantity: $this->quantity,
            options: array_map(fn (SoldOption $option) => $option->toSelected(), $this->options),
            note: $this->note,
            takeaway: $this->takeaway,
            discountId: $this->discountId,
            status: $this->status,
        );
    }

    public function canMergeWith(self $other): bool
    {
        return $this->toLine()->canMergeWith($other->toLine());
    }

    /**
     * @param  list<SoldOption>|null  $options
     */
    public function with(?int $quantity = null, ?array $options = null, ?string $note = null, ?bool $takeaway = null): self
    {
        return $this->copy(
            quantity: $quantity ?? $this->quantity,
            options: $options ?? $this->options,
            note: $note ?? $this->note,
            takeaway: $takeaway ?? $this->takeaway,
        );
    }

    /** This line with the item discount pinned to it, or none. */
    public function pinnedTo(?string $discountId): self
    {
        return $this->copy(discountId: $discountId);
    }

    /** This unsent line sent to the kitchen in the round (B9's `RoundSent`). */
    public function sent(string $roundId): self
    {
        return $this->copy(status: $this->status->transitionTo(LineStatus::Sent), roundId: $roundId);
    }

    /** This sent line served: its round is Ready (B12a's `RoundStatusSet`). */
    public function served(): self
    {
        return $this->copy(status: $this->status->transitionTo(LineStatus::Served));
    }

    /**
     * This sent or served line voided, with the reason's text (B9's `LineVoided`). It keeps its round; the item
     * discount pinned to it goes, as it was for that unit.
     */
    public function voided(string $reason): self
    {
        return $this->copy(status: $this->status->transitionTo(LineStatus::Voided), discountId: null, voidReason: $reason);
    }

    /** This line eaten here or taken away (`p80-tk`, `p80-alltk`), sent or not. */
    public function withTakeaway(bool $takeaway): self
    {
        return $this->copy(takeaway: $takeaway);
    }

    private function copy(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Order\OrderLine;
use App\Domain\Order\SoldOption;
use App\Domain\Sync\PayloadReader;

/**
 * A line as a device adds it: a new ID, the item, and what the device sold it as (its code, name, category and
 * price, and each option's name and price, from the device's catalogue).
 */
final readonly class NewLine
{
    /** @param  list<SoldOption>  $options */
    public function __construct(
        public string $lineId,
        public string $itemId,
        public string $itemCode,
        public string $categoryId,
        public string $name,
        public Money $itemPrice,
        public int $quantity,
        public array $options,
        public string $note,
        public bool $takeaway,
    ) {}

    /** Reads one line; its problems go to the payload's reader. */
    public static function read(PayloadReader $line): self
    {
        return new self(
            lineId: $line->uuid7('line_id'),
            itemId: $line->uuid('item_id'),
            itemCode: $line->string('item_code', 20, 1),
            categoryId: $line->uuid('category_id'),
            name: $line->string('name', 100, 1),
            itemPrice: Money::sen($line->sen('item_price')),
            quantity: max(1, $line->int('quantity', 1, Read::MAX_QUANTITY)),
            options: Read::options($line),
            note: $line->string('note', Read::MAX_LINE_NOTE),
            takeaway: $line->bool('takeaway'),
        );
    }

    public function toOrderLine(): OrderLine
    {
        return new OrderLine(
            id: $this->lineId,
            itemId: $this->itemId,
            itemCode: $this->itemCode,
            categoryId: $this->categoryId,
            name: $this->name,
            itemPrice: $this->itemPrice,
            quantity: $this->quantity,
            options: $this->options,
            note: $this->note,
            takeaway: $this->takeaway,
        );
    }
}

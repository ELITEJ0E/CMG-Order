<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Money\Money;
use App\Domain\Money\Rate;

/**
 * What a discount takes, as the catalogue defines it: its level, a percentage (with an optional cap) or a flat amount,
 * and an item discount's category. An order keeps the terms it was sold with; the server compares them with its
 * catalogue's now (flag `discount_differs`).
 */
final readonly class DiscountTerms
{
    public function __construct(
        public DiscountLevel $level,
        public ?Rate $rate,
        public ?Money $amount,
        public ?Money $cap,
        public ?string $categoryId,
    ) {}

    /** B2's discount, as the bill prices it. */
    public function toDiscount(string $id): Discount
    {
        return match (true) {
            $this->level === DiscountLevel::Bill && $this->rate !== null => Discount::billPercentage($id, $this->rate, $this->cap),
            $this->level === DiscountLevel::Bill => Discount::billAmount($id, $this->amount ?? Money::zero()),
            $this->rate !== null => Discount::itemPercentage($id, (string) $this->categoryId, $this->rate, $this->cap),
            default => Discount::itemAmount($id, (string) $this->categoryId, $this->amount ?? Money::zero()),
        };
    }

    /** @return array{level: string, percent_bp: int|null, amount: int|null, cap: int|null, category_id: string|null} */
    public function toArray(): array
    {
        return [
            'level' => $this->level->value,
            'percent_bp' => $this->rate?->basisPoints,
            'amount' => $this->amount?->sen,
            'cap' => $this->cap?->sen,
            'category_id' => $this->categoryId,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }
}

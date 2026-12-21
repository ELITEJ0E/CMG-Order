<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Money\Money;
use App\Domain\Money\Rate;

/**
 * A discount the POS owns (its DISCOUNTS list): a percentage, with an optional cap, or a flat amount, off the bill or
 * off one item of a category. Member vouchers, points, rewards, partner vouchers and the staff meal are not POS
 * discounts: they come with the CDP's contract (plan C3).
 */
final readonly class Discount
{
    private function __construct(
        public string $id,
        public DiscountLevel $level,
        public ?Rate $rate,
        public ?Money $amount,
        public ?Money $cap,
        public ?string $categoryId,
    ) {
        $amount?->assertNotNegative('A discount amount');
        $cap?->assertNotNegative('A discount cap');
    }

    /** Senior Citizen 10 %, at most RM 20. */
    public static function billPercentage(string $id, Rate $rate, ?Money $cap = null): self
    {
        return new self($id, DiscountLevel::Bill, $rate, null, $cap, null);
    }

    /** Service Recovery RM 5. */
    public static function billAmount(string $id, Money $amount): self
    {
        return new self($id, DiscountLevel::Bill, null, $amount, null, null);
    }

    /** Burger Tuesday 20 % off one burger. */
    public static function itemPercentage(string $id, string $categoryId, Rate $rate, ?Money $cap = null): self
    {
        return new self($id, DiscountLevel::Item, $rate, null, $cap, $categoryId);
    }

    /** Student Combo RM 5 off one combo. */
    public static function itemAmount(string $id, string $categoryId, Money $amount): self
    {
        return new self($id, DiscountLevel::Item, null, $amount, null, $categoryId);
    }

    public function isBillLevel(): bool
    {
        return $this->level === DiscountLevel::Bill;
    }

    /**
     * What this discount takes off `$base` (the bill so far, or one unit's price): the rate, half-up to the sen and
     * then capped, or the flat amount; never more than the base, so nothing is ever priced below zero.
     */
    public function valueOn(Money $base): Money
    {
        if ($this->rate !== null) {
            $value = $base->applyRate($this->rate);
            if ($this->cap !== null) {
                $value = $value->min($this->cap);
            }
        } else {
            $value = $this->amount;
        }

        return $value->min($base)->max(Money::zero());
    }
}

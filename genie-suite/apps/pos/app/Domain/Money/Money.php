<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * An amount of Malaysian ringgit in whole sen. Every POS figure is one: integers only, so a bill adds up the same on
 * the server and on any client. Negative amounts exist (an adjustment, a refund); prices and discounts check their own
 * sign where they are made.
 */
final readonly class Money
{
    /** The POS sells in one currency; the CDP's events name it. */
    public const string CURRENCY = 'MYR';

    private function __construct(public int $sen) {}

    public static function sen(int $sen): self
    {
        return new self($sen);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /** @param  iterable<self>  $amounts */
    public static function sum(iterable $amounts): self
    {
        $sen = 0;
        foreach ($amounts as $amount) {
            $sen += $amount->sen;
        }

        return new self($sen);
    }

    public function add(self $other): self
    {
        return new self($this->sen + $other->sen);
    }

    public function subtract(self $other): self
    {
        return new self($this->sen - $other->sen);
    }

    public function multiply(int $factor): self
    {
        return new self($this->sen * $factor);
    }

    public function negate(): self
    {
        return new self(-$this->sen);
    }

    /**
     * The rate's share of this amount, half-up to the sen (half a sen goes away from zero). Every percentage on a bill
     * (a discount, the service charge, SST) is one call, made once on the bill's figure and never per line.
     */
    public function applyRate(Rate $rate): self
    {
        return new self(self::divideHalfUp($this->sen * $rate->basisPoints, Rate::WHOLE));
    }

    /**
     * Splits this amount in proportion to the weights by the largest remainder: each part gets its whole share, then
     * the sen left over go one each to the largest remainders (the earlier weight on a tie). The parts always add up
     * to the amount, a zero weight always gets zero, and no part is ever more than its exact share rounded up. The
     * parts keep the weights' keys and order.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return array<TKey, self>
     */
    public function allocate(array $weights): array
    {
        if ($weights === []) {
            throw InvalidAllocation::noWeights();
        }

        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw InvalidAllocation::negativeWeight($weight);
            }
        }

        $total = array_sum($weights);
        if ($this->sen === 0) {
            return array_map(fn () => self::zero(), $weights);
        }

        if ($total === 0) {
            throw InvalidAllocation::allWeightsZero($this);
        }

        // Allocate the magnitude, then give the sign back, so a negative amount splits as its mirror image.
        $sign = $this->sen < 0 ? -1 : 1;
        $amount = abs($this->sen);

        $shares = [];
        $remainders = [];
        foreach ($weights as $key => $weight) {
            $shares[$key] = intdiv($amount * $weight, $total);
            $remainders[$key] = ($amount * $weight) % $total;
        }

        $position = array_flip(array_keys($weights));
        $byRemainder = array_keys($weights);
        usort($byRemainder, fn ($a, $b) => $remainders[$b] <=> $remainders[$a] ?: $position[$a] <=> $position[$b]);

        $left = $amount - array_sum($shares);
        foreach (array_slice($byRemainder, 0, $left) as $key) {
            $shares[$key]++;
        }

        return array_map(fn (int $share) => new self($sign * $share), $shares);
    }

    public function min(self $other): self
    {
        return $this->sen <= $other->sen ? $this : $other;
    }

    public function max(self $other): self
    {
        return $this->sen >= $other->sen ? $this : $other;
    }

    public function compareTo(self $other): int
    {
        return $this->sen <=> $other->sen;
    }

    public function equals(self $other): bool
    {
        return $this->sen === $other->sen;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->sen > $other->sen;
    }

    public function isLessThan(self $other): bool
    {
        return $this->sen < $other->sen;
    }

    public function isZero(): bool
    {
        return $this->sen === 0;
    }

    public function isPositive(): bool
    {
        return $this->sen > 0;
    }

    public function isNegative(): bool
    {
        return $this->sen < 0;
    }

    /** Throws when this amount is below zero; `$what` names it in the message ("A unit price"). */
    public function assertNotNegative(string $what): self
    {
        if ($this->sen < 0) {
            throw InvalidAmount::negative($what, $this);
        }

        return $this;
    }

    /** Integer division rounded half away from zero, so a half sen rounds the same way for a charge and a refund. */
    private static function divideHalfUp(int $numerator, int $denominator): int
    {
        $sign = $numerator < 0 ? -1 : 1;

        return $sign * intdiv(abs($numerator) * 2 + $denominator, $denominator * 2);
    }
}

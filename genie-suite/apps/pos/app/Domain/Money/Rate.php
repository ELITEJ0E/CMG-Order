<?php

declare(strict_types=1);

namespace App\Domain\Money;

/** A rate in basis points: 1000 is 10 %, 600 is 6 %. Rates are integers so no figure ever passes through a float. */
final readonly class Rate
{
    public const int WHOLE = 10_000;

    private function __construct(public int $basisPoints) {}

    public static function basisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0 || $basisPoints > self::WHOLE) {
            throw InvalidRate::outOfRange($basisPoints);
        }

        return new self($basisPoints);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function isZero(): bool
    {
        return $this->basisPoints === 0;
    }
}

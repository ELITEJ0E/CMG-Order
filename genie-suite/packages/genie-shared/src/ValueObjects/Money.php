<?php

declare(strict_types=1);

namespace Genie\Shared\ValueObjects;

use InvalidArgumentException;

/**
 * Immutable money value object stored in minor units (cents).
 * Shared across apps so pricing/formatting stays consistent.
 */
final class Money
{
    public function __construct(
        public readonly int $amountCents,
        public readonly string $currency = 'USD',
    ) {
        if ($currency === '' || strlen($currency) !== 3) {
            throw new InvalidArgumentException('Currency must be a 3-letter ISO code.');
        }
    }

    public static function fromCents(int $cents, string $currency = 'USD'): self
    {
        return new self($cents, strtoupper($currency));
    }

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountCents + $other->amountCents, $this->currency);
    }

    public function format(): string
    {
        return sprintf('%s %0.2f', $this->currency, $this->amountCents / 100);
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException('Cannot operate on different currencies.');
        }
    }
}

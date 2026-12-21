<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use InvalidArgumentException;

/**
 * An e-invoice's number (B14a): its series, the issue year in Malaysia and the supplier's count in that series and
 * year, five digits padded and wider past 99,999, never wrapped: `INV-2026-00418`, `RN-2026-00003`,
 * `INV-2026-100000`.
 */
final readonly class InvoiceNumber
{
    private const PATTERN = '/^(INV|RN|CN)-([0-9]{4})-([0-9]{5,})$/D';

    private function __construct(
        public Series $series,
        public int $year,
        public int $count,
    ) {}

    public static function format(Series $series, int $year, int $count): string
    {
        if ($year < 1000 || $year > 9999) {
            throw new InvalidArgumentException("An invoice number's year has four digits: {$year}.");
        }
        if ($count < 1) {
            throw new InvalidArgumentException("An invoice number counts from 1: {$count}.");
        }

        return sprintf('%s-%04d-%05d', $series->value, $year, $count);
    }

    public static function parse(string $number): self
    {
        if (preg_match(self::PATTERN, $number, $match) !== 1 || ltrim($match[3], '0') === '' || (strlen($match[3]) > 5 && $match[3][0] === '0')) {
            throw new InvalidArgumentException("Not an invoice number: {$number}.");
        }

        return new self(Series::from($match[1]), (int) $match[2], (int) $match[3]);
    }

    public function toString(): string
    {
        return self::format($this->series, $this->year, $this->count);
    }
}

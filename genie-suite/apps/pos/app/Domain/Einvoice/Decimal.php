<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use JsonSerializable;

/**
 * A two-decimal number in an e-invoice (an amount in ringgit, a tax percent), held as whole hundredths so it never
 * passes through a float: EinvoiceDocument::encode() writes it as a JSON number with two decimals (`151.58`, `10.00`,
 * `6.00`). Encoded on its own, json_encode() sees a marker that encode() replaces.
 */
final readonly class Decimal implements JsonSerializable
{
    public const MARKER = '/"@@decimal:(-?[0-9]+)@@"/';

    private function __construct(public int $hundredths) {}

    public static function money(Money $money): self
    {
        return new self($money->sen);
    }

    /** A rate in percent: 600 basis points is 6.00. */
    public static function percent(Rate $rate): self
    {
        return new self($rate->basisPoints);
    }

    public function jsonSerialize(): string
    {
        return "@@decimal:{$this->hundredths}@@";
    }

    /** `151.58`, `-0.02`, `10.00`. */
    public static function write(int $hundredths): string
    {
        $sign = $hundredths < 0 ? '-' : '';
        $magnitude = abs($hundredths);

        return sprintf('%s%d.%02d', $sign, intdiv($magnitude, 100), $magnitude % 100);
    }
}

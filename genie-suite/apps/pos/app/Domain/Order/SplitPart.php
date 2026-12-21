<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Money\Money;

/**
 * One part of a split bill (B10), named by the device (a UUIDv7), its amount fixed when the split is set (C8). An
 * equal part has no lines and no bill; a check of a split by item has its share of each of its lines and its own bill,
 * as the device worked them (ADR-050: the device's figures stand). Its number on screen and receipt is its position.
 */
final readonly class SplitPart
{
    /** @param  list<SplitPartLine>  $lines */
    public function __construct(
        public string $id,
        public Money $amount,
        public array $lines,
        public ?BillTotals $bill,
    ) {}

    /** The share of the line this part holds, if any. */
    public function line(string $lineId): ?SplitPartLine
    {
        foreach ($this->lines as $line) {
            if ($line->lineId === $lineId) {
                return $line;
            }
        }

        return null;
    }

    /** @return array{id: string, amount: int, lines: list<array<string, mixed>>, bill: array<string, int>|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount->sen,
            'lines' => array_map(fn (SplitPartLine $line) => $line->toArray(), $this->lines),
            'bill' => $this->bill?->toArray(),
        ];
    }

    /** @param  array{id: string, amount: int, lines: list<array<string, mixed>>, bill: array<string, int>|null}  $part */
    public static function fromArray(array $part): self
    {
        return new self(
            id: $part['id'],
            amount: Money::sen($part['amount']),
            lines: array_map(fn (array $line) => new SplitPartLine(
                $line['line_id'],
                $line['weight'],
                Money::sen($line['gross']),
                Money::sen($line['discount']),
                Money::sen($line['net']),
            ), $part['lines']),
            bill: $part['bill'] === null ? null : BillTotals::fromArray($part['bill']),
        );
    }
}

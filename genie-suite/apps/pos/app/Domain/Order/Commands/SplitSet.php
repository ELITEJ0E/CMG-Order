<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Order\SplitMode;
use App\Domain\Order\SplitPart;
use App\Domain\Order\SplitPartLine;
use App\Domain\Sync\PayloadReader;

/**
 * The bill split (B10), as the cashier set it at Continue to pay: its mode and its parts, each named by the device and
 * its amount fixed now (C8). Sent again with a new `split_id`, it replaces the order's split (Change split).
 *
 * - **equal**: 2 to 6 parts, each `{part_id, amount, lines: [], bill: null}`.
 * - **item**: 2 checks or more, each with its share of each of its lines (`{line_id, weight, gross, discount, net}`,
 *   B2's LineShare weight and CheckLine figures) and its own `bill`, whose total is its `amount`: the device's figures.
 * - **amount**: no parts (`[]`): each payment on the split is its own part, typed as it is paid.
 *
 * Beyond the schema: each part is named once, a line once within a part, and a check's bill totals its amount.
 */
final readonly class SplitSet implements OrderCommand
{
    /** The most parts: a check for each guest of the largest table. */
    public const MAX_PARTS = Read::MAX_GUESTS;

    /** The most a share of a line weighs: its units counted on a check (B2's LineShare). */
    public const MAX_WEIGHT = 9999;

    /** @param  list<SplitPart>  $parts */
    public function __construct(
        public string $orderId,
        public string $splitId,
        public SplitMode $mode,
        public array $parts,
    ) {}

    public static function type(): string
    {
        return 'SplitSet';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $splitId = $reader->uuid7('split_id');
        $mode = SplitMode::from($reader->oneOf('mode', SplitMode::values()));

        $parts = [];
        $partReaders = $reader->objects('parts', 0, self::MAX_PARTS);
        foreach ($partReaders as $index => $part) {
            $parts[] = self::part($part, $mode);
            if (in_array($parts[$index]->id, array_map(fn (SplitPart $each) => $each->id, array_slice($parts, 0, $index)), true)) {
                $reader->problem("parts.{$index}.part_id", 'is listed twice: each part has its own ID');
            }
        }
        if ($mode === SplitMode::Amount && $partReaders !== []) {
            $reader->problem('parts', 'a split by amount sets no parts ahead: each payment is its own part, so must be []');
        }
        $reader->finish();

        return new self($orderId, $splitId, $mode, $parts);
    }

    private static function part(PayloadReader $part, SplitMode $mode): SplitPart
    {
        $id = $part->uuid7('part_id');
        $amount = $part->sen('amount');

        $lines = [];
        foreach ($part->objects('lines', 0, Read::MAX_LINE_IDS) as $index => $line) {
            $lineId = $line->uuid7('line_id');
            if (in_array($lineId, array_map(fn (SplitPartLine $each) => $each->lineId, $lines), true)) {
                $part->problem("lines.{$index}.line_id", 'is listed twice: a line is shared once within a part, by its weight');
            }
            $lines[] = new SplitPartLine(
                $lineId,
                max(1, $line->int('weight', 1, self::MAX_WEIGHT)),
                Money::sen($line->sen('gross')),
                Money::sen($line->sen('discount')),
                Money::sen($line->sen('net')),
            );
        }

        $billReader = $part->object('bill', nullable: true);
        $bill = $billReader === null ? null : BillTotals::fromArray(array_map(
            fn (string $field) => $billReader->sen($field),
            array_combine(BillTotals::FIELDS, BillTotals::FIELDS),
        ));

        if ($mode === SplitMode::Item) {
            if ($bill === null) {
                $part->problem('bill', 'a check by item carries its bill');
            } elseif ($bill !== null && $bill->total->sen !== $amount) {
                $part->problem('bill.total', "is the check's amount, {$amount} sen");
            }
        } else {
            if ($lines !== []) {
                $part->problem('lines', 'a part split equally has no lines: must be []');
            }
            if ($bill !== null) {
                $part->problem('bill', 'a part split equally has no bill of its own: must be null');
            }
        }

        return new SplitPart($id, Money::sen($amount), $lines, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

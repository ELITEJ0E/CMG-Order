<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * Lines added to an open order, in order, and the bill the device showed after. Each merges into the first like
 * unsent line (B2's merge key) while the order merges lines; otherwise it is added at the end.
 */
final readonly class LinesAdded implements OrderCommand
{
    public const MAX_LINES = 50;

    /** @param  list<NewLine>  $lines */
    public function __construct(public string $orderId, public array $lines, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'LinesAdded';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $lines = array_map(NewLine::read(...), $reader->objects('lines', 1, self::MAX_LINES));
        $bill = Read::bill($reader);

        $ids = array_map(fn (NewLine $line) => $line->lineId, $lines);
        foreach (array_keys(array_diff_assoc($ids, array_unique($ids))) as $index) {
            $reader->problem("lines.{$index}.line_id", 'is the ID of another line in this command');
        }
        $reader->finish();

        return new self($orderId, $lines, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

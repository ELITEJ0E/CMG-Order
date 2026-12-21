<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * A table's lines, sent or not, set to takeaway or back to eating in (`p80-tk`, "all items to takeaway" `p80-alltk`),
 * and the bill the device showed after: a takeaway line pays no service charge. Lines never merge on it.
 */
final readonly class LinesTakeawaySet implements OrderCommand
{
    /** @param  list<string>  $lineIds */
    public function __construct(public string $orderId, public array $lineIds, public bool $takeaway, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'LinesTakeawaySet';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $lineIds = $reader->uuid7s('line_ids', 1, Read::MAX_LINE_IDS);
        $takeaway = $reader->bool('takeaway');
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $lineIds, $takeaway, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Order\SoldOption;
use App\Domain\Sync\PayloadReader;

/**
 * An unsent line edited: its quantity, options (as sold now), note and takeaway flag, all given, and the bill the device
 * showed after. The item and its price stay as first sold. An edited line does not merge into another.
 */
final readonly class LineChanged implements OrderCommand
{
    /** @param  list<SoldOption>  $options */
    public function __construct(
        public string $orderId,
        public string $lineId,
        public int $quantity,
        public array $options,
        public string $note,
        public bool $takeaway,
        public BillTotals $bill,
    ) {}

    public static function type(): string
    {
        return 'LineChanged';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $lineId = $reader->uuid7('line_id');
        $quantity = $reader->int('quantity', 1, Read::MAX_QUANTITY);
        $options = Read::options($reader);
        $note = $reader->string('note', Read::MAX_LINE_NOTE);
        $takeaway = $reader->bool('takeaway');
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $lineId, $quantity, $options, $note, $takeaway, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

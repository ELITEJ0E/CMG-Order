<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * A takeaway ticket seated at a table (`p80-pickt`): the order becomes dine-in in place, keeping its ID, number and
 * lines, and the bill the device showed after (the service charge now applies).
 */
final readonly class OrderSeated implements OrderCommand
{
    public function __construct(public string $orderId, public string $tableId, public int $guests, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'OrderSeated';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $tableId = $reader->uuid('table_id');
        $guests = $reader->int('guests', 1, Read::MAX_GUESTS);
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $tableId, $guests, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

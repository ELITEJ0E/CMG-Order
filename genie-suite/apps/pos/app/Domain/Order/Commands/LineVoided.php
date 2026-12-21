<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * A line the kitchen has (sent or served) voided (`p80-void`), with a void reason's text and the manager's
 * `void_sent_line`, and the bill the device showed after. The line stays on the order, off the bill; the item
 * discount pinned to it goes. An unsent line is removed instead (LinesRemoved).
 */
final readonly class LineVoided implements OrderCommand
{
    public function __construct(public string $orderId, public string $lineId, public string $reason, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'LineVoided';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $lineId = $reader->uuid7('line_id');
        $reason = $reader->string('reason', 200, 1);
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $lineId, $reason, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

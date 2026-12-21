<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\PayloadReader;

/**
 * Unsent lines taken off an open order (the trash on a line, or "Clear new items"), and the bill the device showed
 * after. A sent line is voided instead, with a manager's approval (B9).
 */
final readonly class LinesRemoved implements OrderCommand
{
    public const MAX_LINES = 100;

    /** @param  list<string>  $lineIds */
    public function __construct(public string $orderId, public array $lineIds, public BillTotals $bill) {}

    public static function type(): string
    {
        return 'LinesRemoved';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $lineIds = $reader->uuid7s('line_ids', 1, self::MAX_LINES);
        $bill = Read::bill($reader);
        $reader->finish();

        return new self($orderId, $lineIds, $bill);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

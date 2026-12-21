<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\BillTotals;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * An open order paid and completed: the customer has left with it. It carries the bill the device showed at the end,
 * and the e-receipt token the device made (128 random bits, 32 lowercase hex characters), so the QR e-receipt works
 * before the order reaches the server.
 *
 * Its payments are not checked against the bill to refuse it: an order completed with payments that settle less than
 * its total is completed and flagged `underpaid` (more, `overpaid`). Filed under the device's `business_date`: the day
 * whose Z-report counts its sales (B7).
 */
final readonly class OrderCompleted implements DatedCommand, OrderCommand
{
    public const TOKEN = '/^[0-9a-f]{32}$/D';

    public function __construct(public string $orderId, public BillTotals $bill, public string $receiptToken, public string $businessDate) {}

    public static function type(): string
    {
        return 'OrderCompleted';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $bill = Read::bill($reader);
        $token = $reader->string('receipt_token', 32, 32);
        if ($token !== '' && preg_match(self::TOKEN, $token) !== 1) {
            $reader->problem('receipt_token', 'must be 32 lowercase hex characters (128 random bits)');
        }
        $businessDate = $reader->date('business_date');
        $reader->finish();

        return new self($orderId, $bill, $token, $businessDate);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}

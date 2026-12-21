<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Order\OrderType;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * A new order, named by the ID the device made and numbered from its counter's sequence, which restarts each business
 * day (B7): the order is filed under the device's `business_date`. Sent with the first line: an empty ticket keeps its
 * number for the next order. A dine-in order is seated at a table of the outlet's floor with its guests (B9): the
 * prototype has no guest prompt, so the device sends the table's seats. A takeaway order names no table. The tablet's
 * practice orders name the device's open training session (`training_session_id`, B15); the server refuses any that
 * does (`training_mode`): practice orders stay on the tablet (B15r). A real order sends null or leaves it out.
 */
final readonly class OrderOpened implements DatedCommand, OrderCommand
{
    /** The highest order number of a counter. */
    public const MAX_NUMBER = 99_999_999;

    public function __construct(
        public string $orderId,
        public OrderType $orderType,
        public int $number,
        public string $businessDate,
        public ?string $tableId = null,
        public ?int $guests = null,
        public ?string $trainingSessionId = null,
    ) {}

    public static function type(): string
    {
        return 'OrderOpened';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $type = OrderType::from($reader->oneOf('type', [OrderType::Takeaway->value, OrderType::DineIn->value]));
        $number = $reader->int('number', 1, self::MAX_NUMBER);
        $businessDate = $reader->date('business_date');
        [$tableId, $guests] = [null, null];
        $trainingSessionId = ! $reader->has('training_session_id') || $reader->isNull('training_session_id') ? null : $reader->uuid7('training_session_id');

        if ($type === OrderType::DineIn) {
            $tableId = $reader->uuid('table_id');
            $guests = $reader->int('guests', 1, Read::MAX_GUESTS);
        } else {
            foreach (['table_id', 'guests'] as $field) {
                if ($reader->has($field)) {
                    $reader->problem($field, 'is for a dine-in order only');
                }
            }
        }
        $reader->finish();

        return new self($orderId, $type, $number, $businessDate, $tableId, $guests, $trainingSessionId);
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

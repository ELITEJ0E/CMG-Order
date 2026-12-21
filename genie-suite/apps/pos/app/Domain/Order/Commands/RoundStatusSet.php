<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Kitchen\KitchenStatus;
use App\Domain\Sync\PayloadReader;

/**
 * A kitchen round moved on the Queue (B12a): Start (`preparing`), Ready (`ready`, its lines served) or Collected
 * (`collected`, off the board), from any device at the outlet. Forward only: a move to the round's status or behind it
 * is accepted and changes nothing.
 */
final readonly class RoundStatusSet implements OrderCommand
{
    /** The statuses a device moves a round to: a round is sent New. */
    public const array STATUSES = ['preparing', 'ready', 'collected'];

    public function __construct(public string $orderId, public string $roundId, public KitchenStatus $status) {}

    public static function type(): string
    {
        return 'RoundStatusSet';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $roundId = $reader->uuid7('round_id');
        $status = KitchenStatus::from($reader->oneOf('status', self::STATUSES));
        $reader->finish();

        return new self($orderId, $roundId, $status);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

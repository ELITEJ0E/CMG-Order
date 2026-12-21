<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The Undo after Collected (B12a): the round back to Ready, on the board again. Its lines stay served. The one move
 * back a round has, so a stale forward move never undoes anything.
 */
final readonly class RoundUncollected implements OrderCommand
{
    public function __construct(public string $orderId, public string $roundId) {}

    public static function type(): string
    {
        return 'RoundUncollected';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $roundId = $reader->uuid7('round_id');
        $reader->finish();

        return new self($orderId, $roundId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

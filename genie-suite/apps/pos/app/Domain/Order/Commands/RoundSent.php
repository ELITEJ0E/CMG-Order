<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A table's unsent lines sent to the kitchen as one round, named by the device (Send). The bill is unchanged. Rounds
 * only append, so two devices sending to one table both keep theirs.
 */
final readonly class RoundSent implements OrderCommand
{
    /** @param  list<string>  $lineIds */
    public function __construct(public string $orderId, public string $roundId, public array $lineIds) {}

    public static function type(): string
    {
        return 'RoundSent';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $roundId = $reader->uuid7('round_id');
        $lineIds = $reader->uuid7s('line_ids', 1, Read::MAX_LINE_IDS);
        $reader->finish();

        return new self($orderId, $roundId, $lineIds);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

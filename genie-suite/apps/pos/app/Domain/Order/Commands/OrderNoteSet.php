<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/** The order note, printed on the kitchen ticket for the whole order; an empty note removes it. */
final readonly class OrderNoteSet implements OrderCommand
{
    public function __construct(public string $orderId, public string $note) {}

    public static function type(): string
    {
        return 'OrderNoteSet';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $note = $reader->string('note', Read::MAX_ORDER_NOTE);
        $reader->finish();

        return new self($orderId, $note);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Money\Money;
use App\Domain\Sync\PayloadReader;

/**
 * Cash taken out of an open drawer to the safe, with the reason the device showed from the outlet's pickup reasons.
 * Needs `cash_pickup`, by role or approval. The device keeps a pickup within the cash in the drawer; the server does
 * not refuse one past it (the count's variance shows it).
 */
final readonly class CashPickedUp implements DrawerCommand
{
    public function __construct(public string $drawerSessionId, public Money $amount, public string $reason) {}

    public static function type(): string
    {
        return 'CashPickedUp';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('drawer_session_id');
        $amount = $reader->int('amount', 1, Read::MAX_AMOUNT);
        $reason = Read::reason($reader);
        $reader->finish();

        return new self($id, Money::sen($amount), $reason);
    }

    public function drawerSessionId(): string
    {
        return $this->drawerSessionId;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Money\Money;
use App\Domain\Sync\PayloadReader;

/**
 * Cash added to an open drawer (change money), with the reason the device showed from the outlet's add-float reasons.
 * Needs `add_float`, by role or approval.
 */
final readonly class FloatAdded implements DrawerCommand
{
    public function __construct(public string $drawerSessionId, public Money $amount, public string $reason) {}

    public static function type(): string
    {
        return 'FloatAdded';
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

<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Money\Money;
use App\Domain\Sync\PayloadReader;

/**
 * The drawer counted and closed: the cash counted, and the reason the device showed from the outlet's variance
 * reasons when it differs from expected (null when it does not, or when none was given: flagged). The server works
 * out expected and the variance itself. Needs `close_drawer`, by role or approval.
 */
final readonly class DrawerCounted implements DrawerCommand
{
    public function __construct(public string $drawerSessionId, public Money $counted, public ?string $reason) {}

    public static function type(): string
    {
        return 'DrawerCounted';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('drawer_session_id');
        $counted = $reader->int('counted', 0, Read::MAX_AMOUNT);
        $reason = $reader->isNull('reason') ? null : Read::reason($reader);
        $reader->finish();

        return new self($id, Money::sen($counted), $reason);
    }

    public function drawerSessionId(): string
    {
        return $this->drawerSessionId;
    }
}

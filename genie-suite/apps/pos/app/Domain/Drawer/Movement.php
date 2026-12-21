<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

use App\Domain\Money\Money;
use DateTimeImmutable;

/**
 * One entry of a drawer session's log: named by the command that made it. `amount` is never negative: its kind says
 * which way the cash went. `approvedBy` is the manager whose PIN approved it, if any.
 */
final readonly class Movement
{
    public function __construct(
        public string $commandId,
        public MovementKind $kind,
        public Money $amount,
        public ?string $reason,
        public string $staffId,
        public ?string $approvedBy,
        public DateTimeImmutable $occurredAt,
    ) {}
}

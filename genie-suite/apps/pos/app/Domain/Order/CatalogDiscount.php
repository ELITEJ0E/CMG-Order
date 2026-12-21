<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Staff\Permission;

/**
 * A discount as the server's catalogue has it now, to check one a device applied from its copy: its terms, the
 * permission it needs a manager's approval for, the days it is offered on, and whether it is still active.
 */
final readonly class CatalogDiscount
{
    public function __construct(
        public string $id,
        public DiscountTerms $terms,
        public ?Permission $requiresPermission,
        public DiscountSchedule $schedule,
        public bool $active,
    ) {}
}

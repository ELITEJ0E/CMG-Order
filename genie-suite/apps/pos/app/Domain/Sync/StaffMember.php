<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Staff\Role;

/**
 * A staff member as a command's checks need them: their role (for approvals), whether they are still active, and
 * whether they work at the device's outlet.
 */
final readonly class StaffMember
{
    public function __construct(
        public string $id,
        public Role $role,
        public bool $active = true,
        public bool $worksAtOutlet = true,
    ) {}
}

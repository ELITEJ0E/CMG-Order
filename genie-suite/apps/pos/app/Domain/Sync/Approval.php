<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Staff\Permission;

/**
 * A manager's PIN on the device for a gated action: who approved it, and for which permission. The device checked the
 * PIN offline; the server checks the approver's role holds the permission, and flags the command when it does not
 * (it is applied all the same: the till already did it).
 */
final readonly class Approval
{
    public function __construct(public string $staffId, public Permission $permission) {}
}

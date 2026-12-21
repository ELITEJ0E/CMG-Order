<?php

namespace App\Staff;

use App\Domain\Staff\Permission;
use App\Domain\Sync\Approval;
use App\Http\Api\ApiProblem;
use App\Models\Staff;

/**
 * What a manager does online from a till (close the day, save the floor): the staff member signed in holds the
 * permission, or the approval is a manager's PIN for it; either way active and working at the outlet.
 */
final class ManagerApproval
{
    /** @throws ApiProblem 403 `manager_approval_required` with `$message` */
    public static function assert(string $outletId, string $staffId, ?Approval $approval, Permission $permission, string $message): void
    {
        $permitted = fn (?Staff $staff) => $staff !== null
            && $staff->active
            && $staff->role->can($permission)
            && $staff->outlets()->whereKey($outletId)->exists();

        if ($permitted(Staff::query()->find($staffId))) {
            return;
        }

        if ($approval?->permission === $permission && $permitted(Staff::query()->find($approval->staffId))) {
            return;
        }

        throw new ApiProblem(403, 'manager_approval_required', $message);
    }
}

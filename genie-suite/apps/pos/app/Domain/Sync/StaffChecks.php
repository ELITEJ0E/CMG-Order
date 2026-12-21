<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Staff\Permission;

/**
 * The checks every reducer makes of who did a command, and who approved it. An unknown staff member is refused (there
 * is no one to file it under); anything else is flagged, as the till already did it (ADR-050).
 */
final class StaffChecks
{
    /**
     * The staff member who did it.
     *
     * @throws CommandRejected `staff_not_found`
     */
    public static function actor(CommandEnvelope $envelope, OutletContext $context): StaffMember
    {
        return $context->staff($envelope->staffId)
            ?? throw CommandRejected::because(RejectionCode::StaffNotFound, "There is no staff member {$envelope->staffId}.");
    }

    /**
     * Flags for a staff member since deactivated or not at the outlet, and for an approver who is unknown, deactivated
     * or whose role lacks the permission they approved.
     *
     * @return list<Flag>
     */
    public static function flags(StaffMember $staff, CommandEnvelope $envelope, OutletContext $context): array
    {
        $detail = ['staff_id' => $staff->id];
        $flags = [
            ...($staff->active ? [] : [new Flag(FlagCode::StaffInactive, $detail, $envelope->commandId)]),
            ...($staff->worksAtOutlet ? [] : [new Flag(FlagCode::StaffNotAtOutlet, $detail, $envelope->commandId)]),
        ];

        $approval = $envelope->approval;
        if ($approval === null) {
            return $flags;
        }

        $approver = $context->staff($approval->staffId);
        $reason = match (true) {
            $approver === null => 'unknown_staff',
            ! $approver->active => 'staff_inactive',
            ! $approver->role->can($approval->permission) => 'role_lacks_permission',
            default => null,
        };

        return $reason === null ? $flags : [...$flags, new Flag(FlagCode::ApprovalNotPermitted, [
            'staff_id' => $approval->staffId,
            'permission' => $approval->permission->value,
            'reason' => $reason,
        ], $envelope->commandId)];
    }

    /**
     * A flag when an action that needs `$required` came from a staff member whose role does not hold it, without an
     * approval for it. (An approval for it by someone not permitted is flagged by `flags()`.)
     *
     * @return list<Flag>
     */
    public static function approvalMissing(StaffMember $staff, CommandEnvelope $envelope, Permission $required): array
    {
        return ! $staff->role->can($required) && $envelope->approval?->permission !== $required
            ? [new Flag(FlagCode::ApprovalMissing, ['permission' => $required->value], $envelope->commandId)]
            : [];
    }

    /**
     * The `after_day_close` flag when the record's business day is closed.
     *
     * @param  array<string, mixed>  $detail  what else names the record (a payment's ID)
     * @return list<Flag>
     */
    public static function dayClosed(string $businessDate, CommandEnvelope $envelope, OutletContext $context, array $detail = []): array
    {
        return $context->dayClosed($businessDate)
            ? [new Flag(FlagCode::AfterDayClose, ['business_date' => $businessDate, ...$detail], $envelope->commandId)]
            : [];
    }
}

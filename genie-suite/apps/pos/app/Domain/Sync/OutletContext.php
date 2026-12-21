<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * What every reducer reads besides its record and the command: the sending device, the Tenant's staff, and the state
 * of the outlet's business days, drawers and clock entries. The server answers from its database
 * (App\Sync\DatabaseContext); a device from what it holds; the shared cases from their `context`.
 */
interface OutletContext
{
    public function terminal(): Terminal;

    /** The Tenant's staff member with the ID, active or not; null when there is none. */
    public function staff(string $id): ?StaffMember;

    /** Whether the outlet's business day of the date (`YYYY-MM-DD`) is closed; false while open or not opened. */
    public function dayClosed(string $businessDate): bool;

    /** The latest business date before `$businessDate` whose day the outlet has open, if any. */
    public function openDayBefore(string $businessDate): ?string;

    /** The ID of the counter's open drawer session, if any. */
    public function openDrawer(string $counterId): ?string;

    /** The ID of the staff member's open clock entry at the outlet, other than `$exceptId`, if any. */
    public function openClockEntry(string $staffId, string $exceptId): ?string;
}

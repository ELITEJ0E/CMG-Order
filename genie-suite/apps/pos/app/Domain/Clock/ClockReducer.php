<?php

declare(strict_types=1);

namespace App\Domain\Clock;

use App\Domain\Clock\Commands\ClockCommand;
use App\Domain\Clock\Commands\StaffClockedIn;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use App\Domain\Sync\OutletContext;
use App\Domain\Sync\RejectionCode;
use App\Domain\Sync\StaffChecks;

/**
 * Applies a command to a clock entry: the same rules on a device and on the server (ADR-050), held by the shared cases
 * in resources/contracts/sync/cases/clock.json.
 *
 * It refuses only an unknown staff member, an entry made twice, and a clock-out of an entry that is not the outlet's.
 * Clocking in while clocked in already (`already_clocked_in`) or under a closed day (`after_day_close`) is applied and
 * flagged. Clocking out an entry clocked out already changes nothing. A clock-out is never flagged for a closed day:
 * staff clocking out after the close is one of the close's reasons.
 */
final readonly class ClockReducer
{
    /**
     * @param  ClockEntry|null  $entry  the entry the command names, as the store has it; null when there is none
     *
     * @throws CommandRejected
     */
    public function apply(?ClockEntry $entry, CommandEnvelope $envelope, ClockCommand $command, OutletContext $context): ClockEntry
    {
        $staff = StaffChecks::actor($envelope, $context);
        $flags = StaffChecks::flags($staff, $envelope, $context);
        $terminal = $context->terminal();

        if ($command instanceof StaffClockedIn) {
            if ($entry !== null) {
                throw CommandRejected::because(RejectionCode::ClockEntryExists, "A clock entry {$command->clockEntryId} was made already.");
            }
            $open = $context->openClockEntry($staff->id, $command->clockEntryId);
            if ($open !== null) {
                $flags[] = new Flag(FlagCode::AlreadyClockedIn, ['clock_entry_id' => $open], $envelope->commandId);
            }

            return new ClockEntry(
                id: $command->clockEntryId,
                outletId: $terminal->outletId,
                counterId: $terminal->counterId,
                staffId: $staff->id,
                businessDate: $command->businessDate,
                clockedInAt: $envelope->occurredAt,
                clockedOutAt: null,
                clockedOutBy: null,
                flags: [...$flags, ...StaffChecks::dayClosed($command->businessDate, $envelope, $context)],
                changedAt: $envelope->occurredAt,
                revision: 1,
            );
        }

        if ($entry === null || $entry->outletId !== $terminal->outletId) {
            throw CommandRejected::because(RejectionCode::ClockEntryNotFound, "There is no clock entry {$command->clockEntryId()} at this outlet.");
        }

        if (! $entry->isOpen()) {
            return $entry;
        }

        return $entry->with(
            clockedOutAt: $envelope->occurredAt,
            clockedOutBy: $envelope->staffId,
            flags: [...$entry->flags, ...$flags],
            changedAt: $envelope->occurredAt,
            revision: $entry->revision + 1,
        );
    }
}

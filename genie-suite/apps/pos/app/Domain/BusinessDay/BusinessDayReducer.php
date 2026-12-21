<?php

declare(strict_types=1);

namespace App\Domain\BusinessDay;

use App\Domain\BusinessDay\Commands\BusinessDayOpened;
use App\Domain\Staff\Permission;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use App\Domain\Sync\OutletContext;
use App\Domain\Sync\RejectionCode;
use App\Domain\Sync\StaffChecks;
use DateTimeImmutable;

/**
 * Opens and closes an outlet's business days: the same rules on a device and on the server (ADR-050), held by the
 * shared cases in resources/contracts/sync/cases/day.json.
 *
 * Opening refuses only an unknown staff member, and a device in training mode (`training_mode`, B15). A date already open is a no-op (the same day, unchanged). What the
 * till did that the server disagrees with is applied and flagged: opened without a manager (`approval_missing`), while
 * an earlier day is still open (`previous_day_open`), or after the day was closed (`after_day_close`, on the closed
 * day: it stays closed, and the till's records go in a supplementary Z-report).
 */
final readonly class BusinessDayReducer
{
    /**
     * @param  BusinessDay|null  $day  the outlet's day of the command's date, if any
     *
     * @throws CommandRejected
     */
    public function open(?BusinessDay $day, CommandEnvelope $envelope, BusinessDayOpened $command, OutletContext $context): BusinessDay
    {
        $staff = StaffChecks::actor($envelope, $context);
        if ($context->terminal()->trainingSessionId !== null) {
            throw CommandRejected::because(RejectionCode::TrainingMode, 'The counter is in training mode: practice opens no business day.');
        }

        if ($day?->status === BusinessDayStatus::Open) {
            return $day;
        }

        if ($day !== null) {
            return $day->with(
                flags: [...$day->flags, new Flag(FlagCode::AfterDayClose, ['business_date' => $day->businessDate], $envelope->commandId)],
                changedAt: $envelope->occurredAt,
                revision: $day->revision + 1,
            );
        }

        return $this->new($command->businessDate, $envelope, $context, [
            ...StaffChecks::flags($staff, $envelope, $context),
            ...StaffChecks::approvalMissing($staff, $envelope, Permission::OpenBusinessDay),
        ]);
    }

    /**
     * The day a sale or drawer command names when the outlet has none for its date: opened by it, and flagged, so the
     * record lands in a Z-report. (A device opens its day before it trades, and its commands arrive in order, so it is
     * rare.)
     */
    public function openedByRecord(string $businessDate, CommandEnvelope $envelope, OutletContext $context): BusinessDay
    {
        return $this->new($businessDate, $envelope, $context, [
            new Flag(FlagCode::DayOpenedByRecord, ['command_type' => $envelope->type], $envelope->commandId),
        ]);
    }

    /**
     * The day closed by a manager, at the end of day (the API's close, which needs the network): through `closing`,
     * as BusinessDayStatus allows.
     */
    public function close(BusinessDay $day, string $staffId, DateTimeImmutable $at): BusinessDay
    {
        $closing = $day->status->transitionTo(BusinessDayStatus::Closing);

        return $day->with(
            status: $closing->transitionTo(BusinessDayStatus::Closed),
            closedBy: $staffId,
            closedAt: $at,
            changedAt: $at,
            revision: $day->revision + 1,
        );
    }

    /** @param  list<Flag>  $flags */
    private function new(string $businessDate, CommandEnvelope $envelope, OutletContext $context, array $flags): BusinessDay
    {
        $outletId = $context->terminal()->outletId;
        $previous = $context->openDayBefore($businessDate);
        if ($previous !== null) {
            $flags[] = new Flag(FlagCode::PreviousDayOpen, ['business_date' => $previous], $envelope->commandId);
        }

        return new BusinessDay(
            id: BusinessDay::idFor($outletId, $businessDate),
            outletId: $outletId,
            businessDate: $businessDate,
            status: BusinessDayStatus::NotOpened->transitionTo(BusinessDayStatus::Open),
            openedBy: $envelope->staffId,
            openedAt: $envelope->occurredAt,
            closedBy: null,
            closedAt: null,
            flags: $flags,
            changedAt: $envelope->occurredAt,
            revision: 1,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Training;

use App\Domain\Staff\Permission;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\OutletContext;
use App\Domain\Sync\RejectionCode;
use App\Domain\Sync\StaffChecks;
use App\Domain\Training\Commands\TrainingCommand;
use App\Domain\Training\Commands\TrainingStarted;

/**
 * Applies a command to a training session (B15): the same rules on a device and on the server (ADR-050), held by the
 * shared cases in resources/contracts/sync/cases/training.json.
 *
 * It refuses only an unknown staff member, a session started twice, a start while the device has a session open
 * (`training_in_progress`), and an end of a session that is not the device's (`training_session_not_found`). A start
 * without `start_training_mode` is applied and flagged `approval_missing`, as the till already did it. Ending a session
 * ended already changes nothing.
 */
final readonly class TrainingReducer
{
    /**
     * @param  TrainingSession|null  $session  the session the command names, as the store has it; null when there is none
     *
     * @throws CommandRejected
     */
    public function apply(?TrainingSession $session, CommandEnvelope $envelope, TrainingCommand $command, OutletContext $context): TrainingSession
    {
        $staff = StaffChecks::actor($envelope, $context);
        $flags = StaffChecks::flags($staff, $envelope, $context);
        $terminal = $context->terminal();

        if ($command instanceof TrainingStarted) {
            if ($session !== null) {
                throw CommandRejected::because(RejectionCode::TrainingSessionExists, "A training session {$command->trainingSessionId} was started already.");
            }
            if ($terminal->trainingSessionId !== null) {
                throw CommandRejected::because(RejectionCode::TrainingInProgress, "The device's training session {$terminal->trainingSessionId} is open: end it first.");
            }

            return new TrainingSession(
                id: $command->trainingSessionId,
                outletId: $terminal->outletId,
                counterId: $terminal->counterId,
                deviceId: $terminal->deviceId,
                startedAt: $envelope->occurredAt,
                startedBy: $staff->id,
                approvedBy: $envelope->approval?->permission === Permission::StartTrainingMode ? $envelope->approval->staffId : null,
                endedAt: null,
                endedBy: null,
                flags: [...$flags, ...StaffChecks::approvalMissing($staff, $envelope, Permission::StartTrainingMode)],
                changedAt: $envelope->occurredAt,
                revision: 1,
            );
        }

        if ($session === null || $session->deviceId !== $terminal->deviceId) {
            throw CommandRejected::because(RejectionCode::TrainingSessionNotFound, "The device has no training session {$command->trainingSessionId()}.");
        }

        if (! $session->isOpen()) {
            return $session;
        }

        return $session->with(
            endedAt: $envelope->occurredAt,
            endedBy: $envelope->staffId,
            flags: [...$session->flags, ...$flags],
            changedAt: $envelope->occurredAt,
            revision: $session->revision + 1,
        );
    }
}

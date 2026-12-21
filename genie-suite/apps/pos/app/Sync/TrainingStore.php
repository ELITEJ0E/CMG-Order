<?php

namespace App\Sync;

use App\Domain\Training\TrainingDocument;
use App\Domain\Training\TrainingSession;
use App\Models\Device;
use App\Models\TrainingSession as TrainingSessionRecord;

/**
 * Training sessions as the server keeps them (B15): the document the reducer answered, and its columns, written
 * together, and the device's open session on its row. Read across Tenants on purpose, as orders are: session IDs are
 * made by devices.
 */
final class TrainingStore
{
    /** The session with the ID, locked for the rest of the transaction; null when there is none. */
    public function lockForUpdate(string $id): ?TrainingSession
    {
        $record = TrainingSessionRecord::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($id);

        return $record === null ? null : TrainingDocument::fromArray($record->document);
    }

    public function save(TrainingSession $session, int $tenantId): void
    {
        $record = TrainingSessionRecord::query()->find($session->id) ?? (new TrainingSessionRecord)->forceFill(['id' => $session->id, 'tenant_id' => $tenantId]);

        $record->forceFill([
            'outlet_id' => $session->outletId,
            'counter_id' => $session->counterId,
            'device_id' => $session->deviceId,
            'started_by' => $session->startedBy,
            'approved_by' => $session->approvedBy,
            'started_at' => $session->startedAt,
            'ended_at' => $session->endedAt,
            'ended_by' => $session->endedBy,
            'flagged' => $session->flags !== [],
            'changed_at' => $session->changedAt,
            'revision' => $session->revision,
            'document' => TrainingDocument::toArray($session),
        ])->save();

        // By a query: the command's processor saves its own copy of the device row afterwards, with only its sequence
        // dirty, so this column is never written back as it was.
        Device::query()->whereKey($session->deviceId)->update(['training_session_id' => $session->isOpen() ? $session->id : null]);
    }
}

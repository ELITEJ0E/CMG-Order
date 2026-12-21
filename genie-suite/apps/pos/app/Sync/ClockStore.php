<?php

namespace App\Sync;

use App\Domain\Clock\ClockDocument;
use App\Domain\Clock\ClockEntry;
use App\Models\ClockEntry as ClockEntryRecord;

/**
 * Clock entries as the server keeps them: the document the reducer answered, and its columns, written together. Read
 * across Tenants on purpose, as orders are: entry IDs are made by devices.
 */
final class ClockStore
{
    /** The entry with the ID, locked for the rest of the transaction; null when there is none. */
    public function lockForUpdate(string $id): ?ClockEntry
    {
        $record = ClockEntryRecord::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($id);

        return $record === null ? null : ClockDocument::fromArray($record->document);
    }

    public function save(ClockEntry $entry, int $tenantId): void
    {
        $record = ClockEntryRecord::query()->find($entry->id) ?? (new ClockEntryRecord)->forceFill(['id' => $entry->id, 'tenant_id' => $tenantId]);

        $record->forceFill([
            'outlet_id' => $entry->outletId,
            'counter_id' => $entry->counterId,
            'staff_id' => $entry->staffId,
            'business_date' => $entry->businessDate,
            'clocked_in_at' => $entry->clockedInAt,
            'clocked_out_at' => $entry->clockedOutAt,
            'clocked_out_by' => $entry->clockedOutBy,
            'flagged' => $entry->flags !== [],
            'changed_at' => $entry->changedAt,
            'revision' => $entry->revision,
            'document' => ClockDocument::toArray($entry),
        ])->save();
    }
}

<?php

namespace App\Sync;

use App\Domain\BusinessDay\BusinessDay;
use App\Domain\BusinessDay\BusinessDayDocument;
use App\Models\BusinessDay as BusinessDayRecord;

/**
 * Business days as the server keeps them: the document the reducer answered, and its columns, written together.
 *
 * A command filed under a day holds the day's row with a share lock for the rest of its transaction; the close takes
 * it for update. So a command either commits before the close counts the day's records, or waits and finds the day
 * closed (and is flagged, and counted by a supplementary Z-report).
 */
final class BusinessDayStore
{
    /** The outlet's day of the date, share-locked: commands filed under it go on together; a close waits. */
    public function lockForShare(string $outletId, string $businessDate): ?BusinessDay
    {
        $record = BusinessDayRecord::query()->where(['outlet_id' => $outletId, 'business_date' => $businessDate])->sharedLock()->first();

        return $record === null ? null : BusinessDayDocument::fromArray($record->document);
    }

    /** The outlet's day of the date, locked for update: to open, close or report it. */
    public function lockForUpdate(string $outletId, string $businessDate): ?BusinessDay
    {
        $record = BusinessDayRecord::query()->where(['outlet_id' => $outletId, 'business_date' => $businessDate])->lockForUpdate()->first();

        return $record === null ? null : BusinessDayDocument::fromArray($record->document);
    }

    public function save(BusinessDay $day, int $tenantId): void
    {
        $record = BusinessDayRecord::query()->find($day->id) ?? (new BusinessDayRecord)->forceFill(['id' => $day->id, 'tenant_id' => $tenantId]);

        $record->forceFill([
            'outlet_id' => $day->outletId,
            'business_date' => $day->businessDate,
            'status' => $day->status,
            'opened_by' => $day->openedBy,
            'opened_at' => $day->openedAt,
            'closed_by' => $day->closedBy,
            'closed_at' => $day->closedAt,
            'flagged' => $day->flags !== [],
            'changed_at' => $day->changedAt,
            'revision' => $day->revision,
            'document' => BusinessDayDocument::toArray($day),
        ])->save();
    }
}

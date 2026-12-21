<?php

declare(strict_types=1);

namespace App\Domain\Clock;

use App\Domain\Sync\Flag;
use App\Domain\Sync\Time;
use DateTimeImmutable;

/**
 * A clock entry as JSON (resources/contracts/sync/clock-entry.schema.json): what the change feed carries (record type
 * `clock_entry`), what the server keeps, and what the shared cases expect.
 */
final class ClockDocument
{
    /** @return array<string, mixed> */
    public static function toArray(ClockEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'outlet_id' => $entry->outletId,
            'counter_id' => $entry->counterId,
            'staff_id' => $entry->staffId,
            'business_date' => $entry->businessDate,
            'clocked_in_at' => Time::format($entry->clockedInAt),
            'clocked_out_at' => Time::nullable($entry->clockedOutAt),
            'clocked_out_by' => $entry->clockedOutBy,
            'flags' => Flag::listToArray($entry->flags),
            'changed_at' => Time::format($entry->changedAt),
            'revision' => $entry->revision,
        ];
    }

    /** @param  array<string, mixed>  $document  one this code wrote */
    public static function fromArray(array $document): ClockEntry
    {
        return new ClockEntry(
            id: $document['id'],
            outletId: $document['outlet_id'],
            counterId: $document['counter_id'],
            staffId: $document['staff_id'],
            businessDate: $document['business_date'],
            clockedInAt: new DateTimeImmutable($document['clocked_in_at']),
            clockedOutAt: Time::parse($document['clocked_out_at']),
            clockedOutBy: $document['clocked_out_by'],
            flags: Flag::listFromArray($document['flags']),
            changedAt: new DateTimeImmutable($document['changed_at']),
            revision: $document['revision'],
        );
    }
}

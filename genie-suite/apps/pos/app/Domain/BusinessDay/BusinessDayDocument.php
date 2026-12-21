<?php

declare(strict_types=1);

namespace App\Domain\BusinessDay;

use App\Domain\Sync\Flag;
use App\Domain\Sync\Time;
use DateTimeImmutable;

/**
 * A business day as JSON (resources/contracts/sync/business-day.schema.json): what the change feed carries (record
 * type `business_day`), what the server keeps, and what the shared cases expect.
 */
final class BusinessDayDocument
{
    /** @return array<string, mixed> */
    public static function toArray(BusinessDay $day): array
    {
        return [
            'id' => $day->id,
            'outlet_id' => $day->outletId,
            'business_date' => $day->businessDate,
            'status' => $day->status->value,
            'opened_by' => $day->openedBy,
            'opened_at' => Time::format($day->openedAt),
            'closed_by' => $day->closedBy,
            'closed_at' => Time::nullable($day->closedAt),
            'flags' => Flag::listToArray($day->flags),
            'changed_at' => Time::format($day->changedAt),
            'revision' => $day->revision,
        ];
    }

    /** @param  array<string, mixed>  $document  one this code wrote */
    public static function fromArray(array $document): BusinessDay
    {
        return new BusinessDay(
            id: $document['id'],
            outletId: $document['outlet_id'],
            businessDate: $document['business_date'],
            status: BusinessDayStatus::from($document['status']),
            openedBy: $document['opened_by'],
            openedAt: new DateTimeImmutable($document['opened_at']),
            closedBy: $document['closed_by'],
            closedAt: Time::parse($document['closed_at']),
            flags: Flag::listFromArray($document['flags']),
            changedAt: new DateTimeImmutable($document['changed_at']),
            revision: $document['revision'],
        );
    }
}

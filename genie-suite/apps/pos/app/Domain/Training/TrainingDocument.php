<?php

declare(strict_types=1);

namespace App\Domain\Training;

use App\Domain\Sync\Flag;
use App\Domain\Sync\Time;
use DateTimeImmutable;

/**
 * A training session as JSON (resources/contracts/sync/training-session.schema.json): what the change feed carries to
 * its own device only (record type `training_session`), what the server keeps, and what the shared cases expect.
 */
final class TrainingDocument
{
    /** @return array<string, mixed> */
    public static function toArray(TrainingSession $session): array
    {
        return [
            'id' => $session->id,
            'outlet_id' => $session->outletId,
            'counter_id' => $session->counterId,
            'device_id' => $session->deviceId,
            'started_at' => Time::format($session->startedAt),
            'started_by' => $session->startedBy,
            'approved_by' => $session->approvedBy,
            'ended_at' => Time::nullable($session->endedAt),
            'ended_by' => $session->endedBy,
            'flags' => Flag::listToArray($session->flags),
            'changed_at' => Time::format($session->changedAt),
            'revision' => $session->revision,
        ];
    }

    /** @param  array<string, mixed>  $document  one this code wrote */
    public static function fromArray(array $document): TrainingSession
    {
        return new TrainingSession(
            id: $document['id'],
            outletId: $document['outlet_id'],
            counterId: $document['counter_id'],
            deviceId: $document['device_id'],
            startedAt: new DateTimeImmutable($document['started_at']),
            startedBy: $document['started_by'],
            approvedBy: $document['approved_by'],
            endedAt: Time::parse($document['ended_at']),
            endedBy: $document['ended_by'],
            flags: Flag::listFromArray($document['flags']),
            changedAt: new DateTimeImmutable($document['changed_at']),
            revision: $document['revision'],
        );
    }
}

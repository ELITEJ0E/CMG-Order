<?php

declare(strict_types=1);

namespace App\Domain\Clock\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The envelope's staff member clocked in at the device's outlet, under the device's business day: a new entry. A
 * clock-in does not open a day the outlet does not have (it is in no Z-report); under a closed one it is flagged.
 */
final readonly class StaffClockedIn implements ClockCommand
{
    public function __construct(public string $clockEntryId, public string $businessDate) {}

    public static function type(): string
    {
        return 'StaffClockedIn';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('clock_entry_id');
        $businessDate = $reader->date('business_date');
        $reader->finish();

        return new self($id, $businessDate);
    }

    public function clockEntryId(): string
    {
        return $this->clockEntryId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}

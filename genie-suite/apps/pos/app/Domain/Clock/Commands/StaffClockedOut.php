<?php

declare(strict_types=1);

namespace App\Domain\Clock\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A clock entry ended: by its staff member, or by a manager clocking them out from the end of day (the prototype's
 * g09), so by anyone at the outlet. An entry already clocked out stays as it was.
 */
final readonly class StaffClockedOut implements ClockCommand
{
    public function __construct(public string $clockEntryId) {}

    public static function type(): string
    {
        return 'StaffClockedOut';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('clock_entry_id');
        $reader->finish();

        return new self($id);
    }

    public function clockEntryId(): string
    {
        return $this->clockEntryId;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Clock;

use App\Domain\Sync\Flag;
use DateTimeImmutable;
use LogicException;

/**
 * A staff member's shift at an outlet, from clock-in to clock-out (B7, the prototype's a05): named by the ID the
 * device made, filed under the business day it began on, at the counter of the device it was clocked in on. The end of
 * day's "Staff clocked out" check reads the ones still open. Its document form is ClockDocument.
 */
final readonly class ClockEntry
{
    /** @param  list<Flag>  $flags */
    public function __construct(
        public string $id,
        public string $outletId,
        public string $counterId,
        public string $staffId,
        public string $businessDate,
        public DateTimeImmutable $clockedInAt,
        public ?DateTimeImmutable $clockedOutAt,
        public ?string $clockedOutBy,
        public array $flags,
        public DateTimeImmutable $changedAt,
        public int $revision,
    ) {}

    public function isOpen(): bool
    {
        return $this->clockedOutAt === null;
    }

    /** This entry with the named properties changed. */
    public function with(mixed ...$changes): self
    {
        $properties = get_object_vars($this);

        foreach ($changes as $name => $value) {
            if (! array_key_exists((string) $name, $properties)) {
                throw new LogicException("A clock entry has no {$name}.");
            }
            $properties[$name] = $value;
        }

        return new self(...$properties);
    }
}

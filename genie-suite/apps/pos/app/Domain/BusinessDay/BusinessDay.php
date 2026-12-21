<?php

declare(strict_types=1);

namespace App\Domain\BusinessDay;

use App\Domain\Sync\Flag;
use DateTimeImmutable;
use LogicException;
use Ramsey\Uuid\Uuid;

/**
 * An outlet's business day (B7): the day its tills trade under, keyed by its business date in the outlet's time zone,
 * the date it was opened (so it can run past midnight). Opened by a device's BusinessDayOpened, offline; closed by a
 * manager through the API, which issues its Z-report. Its document form is BusinessDayDocument.
 *
 * Its ID is a UUIDv5 of the outlet's ID and the date ({@see self::idFor()}), so every device names it as the server
 * does: two devices opening the same date make one day.
 */
final readonly class BusinessDay
{
    /** @param  list<Flag>  $flags */
    public function __construct(
        public string $id,
        public string $outletId,
        public string $businessDate,
        public BusinessDayStatus $status,
        public string $openedBy,
        public DateTimeImmutable $openedAt,
        public ?string $closedBy,
        public ?DateTimeImmutable $closedAt,
        public array $flags,
        public DateTimeImmutable $changedAt,
        public int $revision,
    ) {}

    /** The day's ID: a UUIDv5 in the outlet's ID as namespace, of the date (`YYYY-MM-DD`). */
    public static function idFor(string $outletId, string $businessDate): string
    {
        return Uuid::uuid5($outletId, $businessDate)->toString();
    }

    public function isClosed(): bool
    {
        return $this->status === BusinessDayStatus::Closed;
    }

    /** This day with the named properties changed, as `$day->with(status: BusinessDayStatus::Closed)`. */
    public function with(mixed ...$changes): self
    {
        $properties = get_object_vars($this);

        foreach ($changes as $name => $value) {
            if (! array_key_exists((string) $name, $properties)) {
                throw new LogicException("A business day has no {$name}.");
            }
            $properties[$name] = $value;
        }

        return new self(...$properties);
    }
}

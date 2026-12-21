<?php

declare(strict_types=1);

namespace App\Domain\Training;

use App\Domain\Sync\Flag;
use DateTimeImmutable;
use LogicException;

/**
 * A device's training session (B15): from `TrainingStarted` to `TrainingEnded`, the device's orders are practice
 * (training orders, kept in their own ledger) and it touches no real order, drawer or business day. It is the device's,
 * not its staff member's: Lock, sign-ins and restarts keep it; only `TrainingEnded` ends it. `approvedBy` is the manager
 * whose approval the start carried (null when the starter is a manager, or for none: then flagged `approval_missing`).
 * Its document form is TrainingDocument.
 */
final readonly class TrainingSession
{
    /** @param  list<Flag>  $flags */
    public function __construct(
        public string $id,
        public string $outletId,
        public string $counterId,
        public string $deviceId,
        public DateTimeImmutable $startedAt,
        public string $startedBy,
        public ?string $approvedBy,
        public ?DateTimeImmutable $endedAt,
        public ?string $endedBy,
        public array $flags,
        public DateTimeImmutable $changedAt,
        public int $revision,
    ) {}

    public function isOpen(): bool
    {
        return $this->endedAt === null;
    }

    /** This session with the named properties changed. */
    public function with(mixed ...$changes): self
    {
        $properties = get_object_vars($this);

        foreach ($changes as $name => $value) {
            if (! array_key_exists((string) $name, $properties)) {
                throw new LogicException("A training session has no {$name}.");
            }
            $properties[$name] = $value;
        }

        return new self(...$properties);
    }
}

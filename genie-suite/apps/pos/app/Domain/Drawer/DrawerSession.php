<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

use App\Domain\Money\Money;
use App\Domain\Sync\Flag;
use DateTimeImmutable;
use LogicException;

/**
 * A counter's cash drawer from its opening float to its count (B7): named by the ID the device made, filed under the
 * business day it was opened on. Its document form is DrawerDocument.
 *
 * - `expected()` is the cash that should be in it: the opening float, the floats added and the cash sales (each cash
 *   payment's amount and rounding, late ones included until B8 refunds them), less the pickups and the cash refunds
 *   (B8). It is kept current, so a device that pairs again mid-day reads it from the snapshot.
 * - Counting closes it: `counted`, and `variance` (counted − expected), are stored at the count, with the reason the
 *   till gave for a variance. Nothing changes it after.
 */
final readonly class DrawerSession
{
    /**
     * @param  list<Movement>  $movements
     * @param  list<Flag>  $flags
     */
    public function __construct(
        public string $id,
        public string $outletId,
        public string $counterId,
        public string $deviceId,
        public string $businessDate,
        public DrawerStatus $status,
        public Money $openingFloat,
        public Money $floatsAdded,
        public Money $cashSales,
        public Money $cashRefunds,
        public Money $pickups,
        public ?Money $counted,
        public ?Money $variance,
        public ?string $varianceReason,
        public array $movements,
        public array $flags,
        public string $openedBy,
        public DateTimeImmutable $openedAt,
        public ?string $countedBy,
        public ?DateTimeImmutable $countedAt,
        public DateTimeImmutable $changedAt,
        public int $revision,
    ) {}

    /** The cash that should be in the drawer: float + floats added + cash sales − pickups − cash refunds. */
    public function expected(): Money
    {
        return Money::sum([$this->openingFloat, $this->floatsAdded, $this->cashSales])
            ->subtract($this->pickups)
            ->subtract($this->cashRefunds);
    }

    public function isOpen(): bool
    {
        return $this->status === DrawerStatus::Open;
    }

    /** This session with the named properties changed, as `$drawer->with(pickups: $pickups)`. */
    public function with(mixed ...$changes): self
    {
        $properties = get_object_vars($this);

        foreach ($changes as $name => $value) {
            if (! array_key_exists((string) $name, $properties)) {
                throw new LogicException("A drawer session has no {$name}.");
            }
            $properties[$name] = $value;
        }

        return new self(...$properties);
    }
}

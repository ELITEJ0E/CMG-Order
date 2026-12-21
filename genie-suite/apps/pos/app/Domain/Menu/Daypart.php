<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * The part of the day an item is sold in ("Breakfast", 07:00 to 11:00), in the outlet's own time. It starts at
 * `starts` and ends before `ends`; one that ends before it starts runs past midnight (22:00 to 02:00). An item with no
 * daypart is sold all day.
 */
final readonly class Daypart
{
    public function __construct(
        public string $name,
        /** "HH:MM", 24-hour. */
        public string $starts,
        /** "HH:MM", 24-hour; not the same as `starts`. */
        public string $ends,
    ) {
        if (! self::isTime($starts) || ! self::isTime($ends) || $starts === $ends) {
            throw new InvalidArgumentException("A daypart runs from one HH:MM time to another, not {$starts} to {$ends}.");
        }
    }

    public static function isTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) === 1;
    }

    /** Whether an item of this daypart is sold at `$localTime`, the outlet's wall-clock time. */
    public function includes(DateTimeInterface $localTime): bool
    {
        $time = $localTime->format('H:i');

        return $this->starts < $this->ends
            ? $time >= $this->starts && $time < $this->ends
            : $time >= $this->starts || $time < $this->ends;
    }
}

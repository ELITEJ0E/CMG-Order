<?php

declare(strict_types=1);

namespace App\Domain\Order;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * The days a discount is offered on, in the outlet's own time: every day, or some days of the week (Burger Tuesday,
 * "Only on Tuesdays"). The smallest model that holds the prototype's one case; a time of day (a happy hour) would be a
 * new field. Whether a discount may be applied is eligibility, checked when it is applied (B5), not a money rule.
 */
final readonly class DiscountSchedule
{
    /** @var list<int> ISO days of the week, 1 (Monday) to 7 (Sunday), in order; empty for every day */
    public array $days;

    /** @param  list<int>  $days  ISO days of the week, 1 (Monday) to 7 (Sunday); none for every day */
    public function __construct(array $days = [])
    {
        foreach ($days as $day) {
            if ($day < 1 || $day > 7) {
                throw new InvalidArgumentException("A day of the week is 1 (Monday) to 7 (Sunday), not {$day}.");
            }
        }

        $days = array_values(array_unique($days));
        sort($days);
        $this->days = $days === [1, 2, 3, 4, 5, 6, 7] ? [] : $days;
    }

    public function isEveryDay(): bool
    {
        return $this->days === [];
    }

    /** Whether the discount is offered at `$localTime`, the outlet's wall-clock time. */
    public function isOfferedOn(DateTimeInterface $localTime): bool
    {
        return $this->isEveryDay() || in_array((int) $localTime->format('N'), $this->days, true);
    }
}

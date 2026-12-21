<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/**
 * A rush in the day: a Gaussian bump of orders, `weight` high at its peak, centred on `at`. atMinute counts from the
 * trading day's midnight, so a peak after midnight in an outlet that trades past it is above 1440.
 */
final readonly class Peak
{
    public function __construct(
        public int $atMinute,
        public float $spreadMinutes,
        public float $weight,
    ) {}
}

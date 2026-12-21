<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Genie\TenantGenerator\Core\Archetype\Archetype;

/** One run's inputs. The period is the $days days ending on $anchorDate, both inclusive. */
final readonly class GenerationRequest
{
    public string $periodFrom;

    public function __construct(
        public Archetype $archetype,
        public int $randomSeed,
        public string $anchorDate,
        public int $days,
    ) {
        $anchor = \DateTimeImmutable::createFromFormat('!Y-m-d', $anchorDate, new \DateTimeZone('UTC'));
        if ($anchor === false || $anchor->format('Y-m-d') !== $anchorDate) {
            throw new \InvalidArgumentException("The anchor date must be a date YYYY-MM-DD (got '{$anchorDate}')");
        }
        if ($days < 1) {
            throw new \InvalidArgumentException("days must be at least 1 (got {$days})");
        }
        $this->periodFrom = $anchor->modify('-'.($days - 1).' days')->format('Y-m-d');
    }

    /** @return list<string> every business date of the period, ascending */
    public function dates(): array
    {
        $dates = [];
        $date = new \DateTimeImmutable($this->periodFrom.'T00:00:00Z');
        for ($i = 0; $i < $this->days; $i++) {
            $dates[] = $date->format('Y-m-d');
            $date = $date->modify('+1 day');
        }

        return $dates;
    }
}

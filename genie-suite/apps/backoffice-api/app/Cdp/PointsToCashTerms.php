<?php

declare(strict_types=1);

namespace App\Cdp;

/**
 * How a Tenant's points pay as money off (the CDP's `points_to_cash`, consumer
 * contract §3.2): whole units of `pointsPerUnit` points, each worth `unitValue`
 * sen, at least `minUnits` at a time, paying at most `maxShare` % of the amount
 * due (the subtotal).
 */
final readonly class PointsToCashTerms
{
    public function __construct(
        public int $pointsPerUnit,
        public int $unitValue,
        public int $minUnits,
        public int $maxShare,
    ) {
    }

    /**
     * The CDP's `points_to_cash` object, or null when it is not one: each figure an
     * integer of at least 1, and the share at most 100 (as the CDP saves them).
     */
    public static function fromArray(mixed $terms): ?self
    {
        if (! is_array($terms)) {
            return null;
        }

        $figures = [];
        foreach (['points_per_unit', 'unit_value', 'min_units', 'max_share'] as $key) {
            $value = $terms[$key] ?? null;
            if (! is_int($value) || $value < 1) {
                return null;
            }
            $figures[] = $value;
        }
        if ($figures[3] > 100) {
            return null;
        }

        return new self(...$figures);
    }

    /** @return array{points_per_unit: int, unit_value: int, min_units: int, max_share: int} */
    public function toArray(): array
    {
        return [
            'points_per_unit' => $this->pointsPerUnit,
            'unit_value' => $this->unitValue,
            'min_units' => $this->minUnits,
            'max_share' => $this->maxShare,
        ];
    }
}

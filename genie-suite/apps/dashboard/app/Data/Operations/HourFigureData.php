<?php

namespace App\Data\Operations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A time measure in one hour of the day (hi-fi v0.1 "By Hour"), or in one
 * hour of one weekday ("Weekday and Hour", `weekday` 1 Monday to 7 Sunday),
 * over the period, with the orders it averages.
 */
#[TypeScript(location: ['Operations'])]
class HourFigureData extends Data
{
    public function __construct(
        public readonly ?int $weekday,
        public readonly int $hour,
        public readonly float $value,
        public readonly int $orders,
    ) {}
}

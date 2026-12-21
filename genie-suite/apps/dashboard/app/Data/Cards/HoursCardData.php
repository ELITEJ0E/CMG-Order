<?php

namespace App\Data\Cards;

use App\Data\Operations\HourFigureData;
use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Operations time's trend card, as its measure page's first panel takes
 * it (MeasureHoursPanel): the period's figure, then the time through the
 * day, by hour and by weekday and hour.
 */
#[TypeScript(location: ['Cards'])]
class HoursCardData extends Data
{
    public function __construct(
        public readonly MetricData $metric,
        /** @var list<HourFigureData> */
        public readonly array $byHour,
        /** @var list<HourFigureData> */
        public readonly array $byWeekdayHour,
    ) {}
}

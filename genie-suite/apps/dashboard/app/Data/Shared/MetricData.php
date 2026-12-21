<?php

namespace App\Data\Shared;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One measure for the selected period: its value, the comparison period's value,
 * and both as series for the card's spark line and the trend chart. Raw numbers
 * only: the measure's name, unit and which way is good live in the frontend
 * registry (resources/js/data/metrics.ts), keyed by the measure's id.
 *
 * A null value means the measure has no figure for this scope, which the page
 * shows as "—"; a measure with no source at all is marked in the registry, not here.
 */
#[TypeScript(location: ['Shared'])]
class MetricData extends Data
{
    public function __construct(
        public readonly ?float $value,
        public readonly ?float $previous,
        /** @var list<float> The period, a value a point (TrendPoints), up to the point today is in. */
        public readonly array $series = [],
        /** @var list<float|null> The comparison period, aligned by position with the series. */
        public readonly array $previousSeries = [],
        /** The record behind the figure, such as the outlet with the slowest prep time. */
        public readonly ?string $context = null,
        /** What each point of the series covers: an hour, a day, a week, a month or a year. */
        public readonly TrendInterval $interval = TrendInterval::Day,
    ) {}

    public static function none(): self
    {
        return new self(value: null, previous: null);
    }

    /**
     * @param  list<float|int>  $series
     * @param  list<float|int|null>  $previousSeries
     */
    public static function of(
        float|int|null $value,
        float|int|null $previous,
        array $series = [],
        array $previousSeries = [],
        ?string $context = null,
        TrendInterval $interval = TrendInterval::Day,
    ): self {
        return new self(
            value: $value === null ? null : (float) $value,
            previous: $previous === null ? null : (float) $previous,
            series: array_map(fn ($point) => (float) $point, $series),
            previousSeries: array_map(fn ($point) => $point === null ? null : (float) $point, $previousSeries),
            context: $context,
            interval: $interval,
        );
    }
}

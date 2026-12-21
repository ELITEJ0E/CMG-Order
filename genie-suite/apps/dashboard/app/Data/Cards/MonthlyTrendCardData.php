<?php

namespace App\Data\Cards;

use App\Data\Rewards\MonthPointData;
use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Member AOV Uplift's trend card, as its measure page's first panel takes
 * it (MonthlyTrendPanel): the period's figure, then the 12 months to the
 * period's end.
 */
#[TypeScript(location: ['Cards'])]
class MonthlyTrendCardData extends Data
{
    public function __construct(
        public readonly MetricData $metric,
        /** @var list<MonthPointData> */
        public readonly array $months,
    ) {}
}

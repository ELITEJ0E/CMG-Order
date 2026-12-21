<?php

namespace App\Data\Sales;

use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * My Dashboard's Live Updates band: the latest trading day so far against the
 * same weekday a week before, to the same hour, and which outlets have
 * reported.
 */
#[TypeScript(location: ['Sales'])]
class LiveTradingData extends Data
{
    public function __construct(
        /** The latest trading day in scope (Y-m-d); null when nothing has reported. */
        public readonly ?string $day,
        /** The last hour reported that day, 0–23. */
        public readonly ?int $throughHour,
        public readonly ?string $comparisonDay,
        public readonly MetricData $todaySales,
        public readonly MetricData $todayOrders,
        public readonly int $outletsInScope,
        /** @var list<array{id: string, name: string, lastReportedDay: string|null}> Operating outlets with no report on the day. */
        public readonly array $notReporting,
        /** When the hourly feed was last refreshed (ISO 8601). */
        public readonly ?string $lastSyncAt,
    ) {}
}

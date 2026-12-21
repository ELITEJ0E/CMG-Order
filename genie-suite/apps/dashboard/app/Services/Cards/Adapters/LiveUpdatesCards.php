<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Sales\LiveTradingData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\LiveTradingQuery;

/** Live Updates: today's trading so far, under the outlet and channel filters. */
final class LiveUpdatesCards implements CardAdapter
{
    public function __construct(private readonly LiveTradingQuery $liveTradingQuery) {}

    public static function cards(): array
    {
        return [CardId::TodayLiveUpdates];
    }

    /** @return array<string, LiveTradingData> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        return [CardId::TodayLiveUpdates->value => $this->liveTradingQuery->snapshot($filters)];
    }
}

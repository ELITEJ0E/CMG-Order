<?php

namespace App\Services\Cards\Adapters;

use App\Data\Brief\DailyBriefData;
use App\Data\Cards\CardId;
use App\Models\DailyBrief;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;

/**
 * Today's Brief: the Tenant's latest Daily Business Brief from the AI Engine,
 * null until one is written. It is written ahead, so My Dashboard sends it
 * with the page, not deferred.
 */
final class TodaysBriefCards implements CardAdapter
{
    public static function cards(): array
    {
        return [CardId::TodayBrief];
    }

    /** @return array<string, DailyBriefData|null> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $tenantId = $filters->tenantId();
        $brief = $tenantId === null ? null : DailyBrief::latestFor($tenantId);

        return [CardId::TodayBrief->value => $brief === null ? null : DailyBriefData::fromModel($brief)];
    }
}

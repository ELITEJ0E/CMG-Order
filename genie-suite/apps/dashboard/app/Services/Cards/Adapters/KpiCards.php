<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Data\Cards\KpiCardData;
use App\Data\Outlets\NewOutletsSummaryData;
use App\Services\Cards\AreaKpis;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\TopItemsShare;
use App\Services\Outlets\OutletGrowth;

/**
 * The KPI cards: each measure's figures (KpiCardData), picked from its
 * area's KPI service as its page reads it (AreaKpis). A service computes
 * its area's measures together and reads once per request (bound scoped),
 * so the cards of one area cost one read however many are on the board.
 *
 * New Outlet Performance is the one KPI card that is not a measure: its
 * figures are NewOutletsSummaryData, as the Growth page draws them.
 * Items with No Sales is not built (HITL 48 a).
 */
final class KpiCards implements CardAdapter
{
    public function __construct(
        private readonly AreaKpis $areaKpis,
        private readonly OutletGrowth $outletGrowth,
        private readonly MenuLedgerQuery $menuLedger,
        private readonly TopItemsShare $topItemsShare,
    ) {}

    public static function cards(): array
    {
        $cards = [];

        foreach (AreaKpis::measures() as $area => $measures) {
            $area = Area::from($area);

            foreach ($measures as $measure) {
                $cards[] = AreaKpis::card($area, $measure);
            }

            // The cards over other services, after their area's measures.
            $cards = [...$cards, ...match ($area) {
                Area::Operations => [CardId::OutletsSameStoreGrowth, CardId::OutletsSalesPerOutlet, CardId::OutletsNewOutletPerformance],
                Area::Menu => [CardId::MenuTop10ItemsShare],
                default => [],
            }];
        }

        return array_values(array_filter($cards));
    }

    /** @return array<string, KpiCardData|NewOutletsSummaryData> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $figures = [];
        $asked = fn (?CardId $card) => $card !== null && in_array($card, $cards, true);

        foreach (AreaKpis::measures() as $area => $measures) {
            $area = Area::from($area);
            $mine = array_filter($measures, fn ($measure) => $asked(AreaKpis::card($area, $measure)));

            // An area's service is read only when one of its cards is asked for.
            if ($mine === []) {
                continue;
            }

            $kpis = $this->areaKpis->for($area, $filters);

            foreach ($mine as $measure) {
                $figures[AreaKpis::card($area, $measure)->value] = new KpiCardData($kpis['metrics'][$measure->metricId()], $kpis['notes']);
            }
        }

        if ($asked(CardId::OutletsSameStoreGrowth)) {
            $figures[CardId::OutletsSameStoreGrowth->value] = new KpiCardData($this->outletGrowth->sameStoreMetric($filters));
        }

        if ($asked(CardId::OutletsSalesPerOutlet)) {
            $figures[CardId::OutletsSalesPerOutlet->value] = new KpiCardData($this->outletGrowth->salesPerOutlet($filters)['metric']);
        }

        if ($asked(CardId::OutletsNewOutletPerformance)) {
            $figures[CardId::OutletsNewOutletPerformance->value] = $this->outletGrowth->newOutletsSummary($filters);
        }

        if ($asked(CardId::MenuTop10ItemsShare)) {
            $figures[CardId::MenuTop10ItemsShare->value] = new KpiCardData(
                $this->topItemsShare->metric($filters, $this->menuLedger->for($filters)),
            );
        }

        return $figures;
    }
}

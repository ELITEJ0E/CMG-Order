<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Members\FunnelStageData;
use App\Data\Menu\MenuEngineeringData;
use App\Data\Outlets\NewOutletRowData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberFunnel;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuEngineering;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Outlets\OutletGrowth;
use InvalidArgumentException;

/**
 * The cards no other card is like, each its page's own panel: Sales Since
 * Opening is New Outlet Performance's chart (one read, shared with the New
 * Outlets table and the New Outlet Performance card); Menu Engineering is
 * Margin's plot over the menu's items; Acquisition Funnel is Members' funnel,
 * in the Members scope.
 */
final class OneOffCards implements CardAdapter
{
    public function __construct(
        private readonly OutletGrowth $outletGrowth,
        private readonly MenuLedgerQuery $menuLedger,
        private readonly MemberFunnel $memberFunnel,
    ) {}

    public static function cards(): array
    {
        return [
            CardId::OutletsSalesSinceOpening,
            CardId::MenuEngineering,
            CardId::MembersAcquisitionFunnel,
        ];
    }

    /** @return array<string, array{outlets: list<NewOutletRowData>, matureCount: int, maturePerWeek: float|null}|MenuEngineeringData|list<FunnelStageData>> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $figures = [];

        foreach ($cards as $card) {
            $figures[$card->value] = match ($card) {
                CardId::OutletsSalesSinceOpening => $this->outletGrowth->newOutlets($filters),
                CardId::MenuEngineering => MenuEngineering::of($this->menuLedger->for($filters)->items()),
                CardId::MembersAcquisitionFunnel => $this->memberFunnel->for(MemberScope::of($filters)),
                default => throw new InvalidArgumentException("{$card->value} is not a one-off card"),
            };
        }

        return $figures;
    }
}

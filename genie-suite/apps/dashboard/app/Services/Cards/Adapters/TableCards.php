<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Outlets\OutletSalesRowData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberMeasureBreakdown;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuEngineering;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Operations\OutletOperationsQuery;
use App\Services\Outlets\OutletGrowth;
use App\Services\Rewards\RewardTiers;
use App\Services\Sales\SalesMetricsQuery;
use InvalidArgumentException;

/**
 * The table cards: each a page's table, with the rows that page gives it.
 * Outlets by Time and Outlets by Rate are the Operations pages' outlet rows
 * (one read, shared with the Operations KPI cards); All Outlets is each
 * outlet's sales and operations; New Outlets is New Outlet Performance's
 * outlets; Items is All Items' three lists and the Menu Engineering groups;
 * Recency Distribution is Members at Risk's bands in the Members scope;
 * Members by Tier is Rewards' tiers (RewardTiers applies the scope itself).
 */
final class TableCards implements CardAdapter
{
    public function __construct(
        private readonly OutletOperationsQuery $outletOperations,
        private readonly SalesMetricsQuery $salesMetrics,
        private readonly OutletGrowth $outletGrowth,
        private readonly MenuLedgerQuery $menuLedger,
        private readonly MemberMeasureBreakdown $members,
        private readonly RewardTiers $rewardTiers,
    ) {}

    public static function cards(): array
    {
        return [
            CardId::OperationsOutletsByTime,
            CardId::OperationsOutletsByRate,
            CardId::OutletsAll,
            CardId::OutletsNewOutlets,
            CardId::MenuItems,
            CardId::MembersRecencyDistribution,
            CardId::RewardsMembersByTier,
        ];
    }

    /** @return array<string, array<mixed>> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $figures = [];

        foreach ($cards as $card) {
            $figures[$card->value] = match ($card) {
                CardId::OperationsOutletsByTime, CardId::OperationsOutletsByRate => $this->outletOperations->byOutlet($filters),
                CardId::OutletsAll => [
                    'sales' => array_map(OutletSalesRowData::fromPerformance(...), $this->salesMetrics->outletPerformance($filters)['outlets']),
                    'operations' => $this->outletOperations->byOutlet($filters),
                ],
                CardId::OutletsNewOutlets => $this->outletGrowth->newOutlets($filters)['outlets'],
                CardId::MenuItems => $this->items($filters),
                CardId::MembersRecencyDistribution => $this->members->recency(MemberScope::of($filters)),
                CardId::RewardsMembersByTier => $this->rewardTiers->for($filters),
                default => throw new InvalidArgumentException("{$card->value} is not a table card"),
            };
        }

        return $figures;
    }

    /**
     * All Items' lists, and each item's Menu Engineering group against the
     * whole menu.
     *
     * @return array{items: array<mixed>, categories: array<mixed>, subcategories: array<mixed>, groups: array<string, mixed>}
     */
    private function items(DashboardFilters $filters): array
    {
        $ledger = $this->menuLedger->for($filters);

        return [
            'items' => $ledger->items(),
            'categories' => $ledger->categories(),
            'subcategories' => $ledger->subcategories(),
            'groups' => MenuEngineering::groupsOf($ledger->items()),
        ];
    }
}

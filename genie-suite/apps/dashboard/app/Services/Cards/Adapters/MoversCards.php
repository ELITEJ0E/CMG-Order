<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Menu\MenuMoverRowData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuLedgerQuery;

/** Movers: the items gaining and losing share of the menu's units. */
final class MoversCards implements CardAdapter
{
    /** Movers each way; the card shows the rows that fit, then Show All. */
    private const MOVERS = 20;

    public function __construct(private readonly MenuLedgerQuery $menuLedgerQuery) {}

    public static function cards(): array
    {
        return [CardId::MenuMovers];
    }

    /** @return array<string, array{rising: list<MenuMoverRowData>, falling: list<MenuMoverRowData>}> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        return [CardId::MenuMovers->value => $this->menuLedgerQuery->for($filters)->movers(self::MOVERS)];
    }
}

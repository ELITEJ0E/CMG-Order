<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuEngineering;
use App\Services\Menu\MenuKpis;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\TopItemsShare;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu ▸ Margin and Menu ▸ Popularity (hi-fi v0.1 `margin`, `popularity`):
 * is the menu earning, and is it selling? Each with its KPI cards, then Menu
 * Engineering or the Movers. And Top 10 Items' Share's own page
 * (`top-10-items-share`), whose breakdown is its ten items and each outlet's
 * share, not the measure split as on the other measure pages.
 */
class MenuPagesController extends Controller
{
    use ProvidesDashboardPage;

    /** Movers each way; the table shows the first few and opens to all. */
    private const MOVERS = 50;

    public function margin(Request $request, MenuKpis $menuKpis, MenuLedgerQuery $menuLedgerQuery): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $kpis = $menuKpis->for($filters);

        return Inertia::render('Menu/MarginView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metrics' => [
                'foodCost' => $kpis['foodCost'],
                'avgSellingPrice' => $kpis['avgSellingPrice'],
                'recipeCostPerUnit' => $kpis['recipeCostPerUnit'],
            ],
            'menuEngineering' => MenuEngineering::of($menuLedgerQuery->for($filters)->items()),
        ]));
    }

    public function popularity(Request $request, MenuKpis $menuKpis, MenuLedgerQuery $menuLedgerQuery, TopItemsShare $topItemsShare): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $ledger = $menuLedgerQuery->for($filters);

        return Inertia::render('Menu/PopularityView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metrics' => [
                'unitsSold' => $menuKpis->for($filters)['unitsSold'],
                'topItemsShare' => $topItemsShare->metric($filters, $ledger),
            ],
            'movers' => $ledger->movers(self::MOVERS),
        ]));
    }

    public function topItemsShare(Request $request, MenuLedgerQuery $menuLedgerQuery, TopItemsShare $topItemsShare): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $ledger = $menuLedgerQuery->for($filters);

        return Inertia::render('Menu/TopItemsShareView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metric' => $topItemsShare->metric($filters, $ledger),
            'items' => $ledger->topByUnits(TopItemsShare::COUNT),
            'outlets' => $topItemsShare->outlets($filters, $ledger),
        ]));
    }
}

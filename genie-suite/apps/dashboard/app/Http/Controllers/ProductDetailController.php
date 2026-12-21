<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuItemSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Item Details (IA v0.3, /menu/item?code=): the item's summary, the
 * same as its slide-in (hi-fi v0.1).
 */
class ProductDetailController extends Controller
{
    use ProvidesDashboardPage;

    public function show(Request $request, MenuItemSummary $menuItemSummary): Response
    {
        $code = $request->string('code')->toString();

        if ($code === '') {
            abort(404);
        }

        $summary = $menuItemSummary->for(DashboardFilters::fromRequest($request), $code);

        if ($summary === null) {
            abort(404);
        }

        return Inertia::render('Menu/ItemView', $this->dashboardPageProps($request, Coverage::LastSync, $summary));
    }

    public function redirectLegacy(Request $request, string $product): RedirectResponse
    {
        $params = array_merge($request->query(), ['code' => $product]);

        return redirect()->route('menu.item.show', $params);
    }
}

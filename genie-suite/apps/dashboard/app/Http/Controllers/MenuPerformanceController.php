<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /menu: Menu has no page of its own (hi-fi v0.1 rail: Margin, Popularity,
 * All Items; its row only opens and closes the group), so it opens All Items
 * with the same filters, as /outlets is All Outlets (HITL 21 a). Links from the IA v0.2
 * catalogue, under /menu's query string, open All Items on their category.
 */
class MenuPerformanceController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return $this->redirectLegacyCatalogueUrl($request)
            ?? redirect()->to(DashboardFilters::fromRequest($request)->appendTo(route('menu.items.index')));
    }

    /**
     * The catalogue used to live under /menu's query string (IA v0.2 and the
     * wireframe's own URLs); send those links to All Items, opened on the
     * category as the retired catalogue pages are.
     */
    private function redirectLegacyCatalogueUrl(Request $request): ?RedirectResponse
    {
        $category = (string) ($request->query('cat') ?? '');
        $subcategory = (string) ($request->query('sub') ?? '');
        $view = (string) ($request->query('view') ?? '');
        $tab = (string) ($request->query('tab') ?? '');
        $query = $request->query();
        unset($query['cat'], $query['sub'], $query['tab']);

        $to = fn (string $view, ?string $search) => redirect()->route(
            'menu.items.index',
            MenuCatalogueController::itemsQuery($query, $view, $search),
        );

        return match (true) {
            $category !== '' && $subcategory !== '' => $to('sub-category', $category),
            $category !== '' => $to('category', $category),
            in_array('category', [$view, $tab], true), $tab === 'categories' => $to('category', null),
            $tab === 'items' => $to('item', null),
            default => null,
        };
    }
}

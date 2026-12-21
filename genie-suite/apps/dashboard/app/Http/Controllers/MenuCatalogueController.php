<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuEngineering;
use App\Services\Menu\MenuLedgerQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All Items (hi-fi v1.2): every item in one table, grouped By Category or By
 * Sub-category, or listed By Item, all read from the menu ledger so its
 * figures agree with the rest of Menu. The view and the search are the
 * page's own query (`view`, `q`), so a link can open the page on a category.
 *
 * Every item carries its Menu Engineering group against the whole menu
 * (`groups`, by item key), so an item reads the same group on every page.
 *
 * The catalogue's earlier pages (All Categories, Category Details and
 * Sub-Category Details) are retired; their URLs open All Items on the
 * category instead.
 */
class MenuCatalogueController extends Controller
{
    use ProvidesDashboardPage;

    /** All Items' views, the first the default. */
    public const VIEWS = ['category', 'sub-category', 'item'];

    public function items(Request $request, MenuLedgerQuery $menuLedgerQuery): Response
    {
        $ledger = $menuLedgerQuery->for(DashboardFilters::fromRequest($request));
        $view = $request->query('view');
        $search = $request->query('q');

        return Inertia::render('Menu/AllItemsView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'view' => in_array($view, self::VIEWS, true) ? $view : self::VIEWS[0],
            'search' => is_string($search) ? mb_substr(trim($search), 0, 100) : '',
            'items' => $ledger->items(),
            'categories' => $ledger->categories(),
            'subcategories' => $ledger->subcategories(),
            'groups' => MenuEngineering::groupsOf($ledger->items()),
        ]));
    }

    /**
     * All Categories, Category Details and Sub-Category Details: All Items
     * By Category, or By Sub-category on a sub-category, searched for the
     * category. Search reads names of items and categories, not of
     * sub-categories, so a sub-category opens on its category's.
     */
    public function redirectRetired(Request $request, ?string $category = null, ?string $subcategory = null): RedirectResponse
    {
        return redirect()->route('menu.items.index', self::itemsQuery(
            $request->query(),
            $subcategory === null ? 'category' : 'sub-category',
            $category,
        ));
    }

    /**
     * The query of All Items opened on a view and a search, keeping the rest.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public static function itemsQuery(array $query, string $view, ?string $search): array
    {
        unset($query['view'], $query['q']);

        return array_filter([
            ...$query,
            'view' => $view === self::VIEWS[0] ? null : $view,
            'q' => $search,
        ], fn ($value) => $value !== null && $value !== '');
    }
}

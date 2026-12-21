<?php

namespace App\Services\Menu;

use App\Models\Core\DimProduct;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the menu ledger: every item sold in scope for the period and its
 * comparison, with item_class 'Merchandise' left out. Add-ons count as menu
 * items (HITL 25 c): IA v0.3 left them out too, but the mart has no add-on
 * class to filter on. The
 * sub-category comes from dim_products, bucketed to 'Uncategorized', so the
 * catalogue rail and its tables agree.
 */
class MenuLedgerQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * Narrows a menu mart query to menu items: merchandise left out.
     */
    public static function menuItemsOnly(Builder $query): Builder
    {
        return $query->whereRaw("item_class IS DISTINCT FROM 'Merchandise'");
    }

    public function for(DashboardFilters $filters): MenuLedger
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): MenuLedger => $this->load($filters));
    }

    private function load(DashboardFilters $filters): MenuLedger
    {
        $comparison = $filters->comparison();
        $items = $this->items($filters);
        $previousItems = $comparison === null ? null : $this->items($comparison);

        $subcategories = $this->subcategoryByProduct($filters, array_keys($items + ($previousItems ?? [])));

        return new MenuLedger(
            self::withSubcategory($items, $subcategories),
            $previousItems === null ? null : self::withSubcategory($previousItems, $subcategories),
        );
    }

    /**
     * @return array<string, array{name: string, category: string, itemType: ?string, units: int, netSales: float, grossProfit: float}>
     */
    private function items(DashboardFilters $filters): array
    {
        return self::menuItemsOnly($this->martQuery->builder(MartFamily::Menu, $filters))
            ->selectRaw('product_id')
            ->selectRaw('MAX(product_name) as product_name')
            ->selectRaw('MAX(category_name) as category_name')
            ->selectRaw("MAX(NULLIF(TRIM(item_class), '')) as item_type")
            ->selectRaw('COALESCE(SUM(quantity), 0) as units')
            ->selectRaw('COALESCE(SUM(gross_amount), 0) as net_sales')
            ->selectRaw('COALESCE(SUM(gross_profit), 0) as gross_profit')
            ->groupBy('product_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->product_id => [
                'name' => (string) ($row->product_name ?? $row->product_id),
                'category' => (string) ($row->category_name ?? 'Uncategorized'),
                'itemType' => $row->item_type === null ? null : (string) $row->item_type,
                'units' => (int) $row->units,
                'netSales' => (float) $row->net_sales,
                'grossProfit' => (float) $row->gross_profit,
            ]])
            ->all();
    }

    /**
     * @param  list<string|int>  $productIds
     * @return array<string, string>
     */
    private function subcategoryByProduct(DashboardFilters $filters, array $productIds): array
    {
        $tenantId = $filters->tenantId();

        if ($tenantId === null || $tenantId <= 0 || $productIds === []) {
            return [];
        }

        return DimProduct::forTenant($tenantId)
            ->whereIn('source_product_code', array_map('strval', $productIds))
            ->selectRaw('source_product_code as product_id')
            ->selectRaw("COALESCE(NULLIF(TRIM(source_product_subcategory), ''), 'Uncategorized') as subcategory")
            ->pluck('subcategory', 'product_id')
            ->map(fn ($subcategory) => (string) $subcategory)
            ->all();
    }

    /**
     * @param  array<string, array{name: string, category: string, itemType: ?string, units: int, netSales: float, grossProfit: float}>  $items
     * @param  array<string, string>  $subcategories
     * @return array<string, array{name: string, category: string, subcategory: string, itemType: ?string, units: int, netSales: float, grossProfit: float}>
     */
    private static function withSubcategory(array $items, array $subcategories): array
    {
        foreach ($items as $code => $item) {
            $items[$code]['subcategory'] = $subcategories[$code] ?? 'Uncategorized';
        }

        return $items;
    }
}

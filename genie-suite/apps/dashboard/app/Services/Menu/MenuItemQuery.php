<?php

namespace App\Services\Menu;

use App\Data\Menu\MenuItemData;
use App\Data\Menu\UnitEconomicsData;
use App\Models\Core\DimProduct;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;

/**
 * One menu item for Menu Item Details: its Item Line and its profit per unit.
 * Category and sub-category read as the ledger reads them, so the page's
 * links land on the catalogue pages that list the item.
 */
class MenuItemQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    public function find(DashboardFilters $filters, string $code): ?MenuItemData
    {
        $tenantId = $filters->tenantId();

        if ($tenantId === null || $tenantId <= 0) {
            return null;
        }

        $product = DimProduct::forTenant($tenantId)
            ->where('source_product_code', $code)
            ->first();

        if ($product === null) {
            return null;
        }

        $listPrice = $this->martQuery->builder(Mart::DimProductListPrices, $filters)
            ->where('product_id', $code)
            ->orderBy('sort_order')
            ->value('price');

        return new MenuItemData(
            code: $code,
            name: (string) ($product->display_name ?: $product->product_name ?: $product->source_product_name ?: $code),
            category: (string) ($product->source_product_category ?: $product->category_name ?: 'Uncategorized'),
            subcategory: filled(trim((string) $product->source_product_subcategory))
                ? trim((string) $product->source_product_subcategory)
                : 'Uncategorized',
            itemType: filled(trim((string) $product->item_class)) ? trim((string) $product->item_class) : null,
            listPrice: $listPrice === null ? null : (float) $listPrice,
        );
    }

    public function unitEconomics(DashboardFilters $filters, string $code): UnitEconomicsData
    {
        $row = $this->martQuery->builder(MartFamily::Menu, $filters)
            ->where('product_id', $code)
            ->selectRaw('COALESCE(SUM(gross_amount), 0) as sales')
            ->selectRaw('COALESCE(SUM(ideal_food_cost), 0) as cost')
            ->selectRaw('COALESCE(SUM(quantity), 0) as units')
            ->toBase()
            ->first();

        return UnitEconomicsData::of((float) ($row->sales ?? 0), (float) ($row->cost ?? 0), (int) ($row->units ?? 0));
    }
}

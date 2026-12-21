<?php

namespace App\Catalog;

use App\Models\Area;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Reason;
use App\Models\Staff;
use App\Models\TenderOption;
use Illuminate\Database\Eloquent\Collection;

/**
 * What one outlet's devices get, loaded by TerminalCatalog: the active records only, each list in its order, with
 * what a deactivated record hides already left out (the items of an inactive category, an inactive group's links).
 */
final readonly class CatalogContents
{
    /**
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Item>  $items  with their active links (and the links' groups with active options) and their availability at the outlet
     * @param  Collection<int, ModifierGroup>  $modifierGroups  with their active options
     * @param  Collection<int, Discount>  $discounts
     * @param  Collection<int, Reason>  $reasons
     * @param  Collection<int, TenderOption>  $tenderOptions  those offered at the outlet
     * @param  Collection<int, Area>  $areas  with their active tables
     * @param  Collection<int, Staff>  $staff
     */
    public function __construct(
        public Outlet $outlet,
        public OutletSettings $settings,
        public Collection $categories,
        public Collection $items,
        public Collection $modifierGroups,
        public Collection $discounts,
        public Collection $reasons,
        public Collection $tenderOptions,
        public Collection $areas,
        public Collection $staff,
        public string $version = '',
    ) {}
}

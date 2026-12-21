<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Menu items within a category: base fields + image, sizes (own price), modifier
 * groups + modifiers (with images), and the per-size modifier-group mapping.
 * Items are ordered by sort_order (drag-and-drop).
 *
 * Sizes/groups/modifiers are managed in-form and rebuilt on save. Child rows are
 * hard-deleted-and-recreated (they carry transient client ids), which keeps the
 * logic simple; the parent item keeps soft-delete for recoverability.
 */
class MenuItemController extends Controller
{
    private function category(Request $request, int $menu, int $category): MenuCategory
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected.');

        /** @var Menu $menuModel */
        $menuModel = $business->menus()->findOrFail($menu);

        return $menuModel->categories()->findOrFail($category);
    }

    public function index(Request $request, int $menu, int $category): View
    {
        $cat = $this->category($request, $menu, $category);

        return view('menu.items.index', [
            'menu' => $cat->menu,
            'category' => $cat,
            'items' => $cat->items()->with('tierPrices')->get(),
        ]);
    }

    /**
     * JSON list of a category's items — used by the two-pane menu view to fill
     * the right-hand "Items" pane when a category is selected.
     */
    public function listJson(Request $request, int $menu, int $category): JsonResponse
    {
        $cat = $this->category($request, $menu, $category);
        $currency = $this->currency($request);

        $items = $cat->items()->with('tierPrices')->orderBy('sort_order')->get()->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->name,
            'status' => (bool) $item->status,
            'price_from' => $item->tierPrices->isNotEmpty() ? (float) $item->tierPrices->min('price') : null,
            'edit_url' => route('portal.menus.categories.items.edit', [$menu, $category, $item->id]),
        ])->values();

        return response()->json([
            'category' => ['id' => $cat->id, 'name' => $cat->name],
            'currency' => $currency,
            'items' => $items,
            'create_url' => route('portal.menus.categories.items.create', [$menu, $category]),
            'reorder_url' => route('portal.menus.categories.items.reorder', [$menu, $category]),
        ]);
    }

    public function create(Request $request, int $menu, int $category): View
    {
        $cat = $this->category($request, $menu, $category);

        return view('menu.items.form', [
            'menu' => $cat->menu,
            'category' => $cat,
            'item' => new MenuItem(['status' => true]),
            'currency' => $this->currency($request),
            'menuTiers' => $cat->menu->tiers()->pluck('tier')->sort()->values()->all(),
            'itemData' => ['tierPrices' => [], 'groups' => [], 'availabilities' => [], 'storeOverrides' => []],
            'stores' => $this->stores($request),
        ]);
    }

    public function store(Request $request, int $menu, int $category): RedirectResponse
    {
        $cat = $this->category($request, $menu, $category);
        $data = $this->validateItem($request);

        DB::transaction(function () use ($cat, $request, $data) {
            $data['attributes']['sort_order'] = (int) $cat->items()->max('sort_order') + 1;
            if ($request->hasFile('image')) {
                $data['attributes']['image'] = $request->file('image')->store('menu/items', 'public');
            }
            $item = $cat->items()->create($data['attributes']);
            $this->syncChildren($request, $item);
        });

        return redirect()->route('portal.menus.show', $menu)->with('status', 'Item created.');
    }

    public function edit(Request $request, int $menu, int $category, int $item): View
    {
        $cat = $this->category($request, $menu, $category);
        $model = $cat->items()->with(['tierPrices', 'modifierGroups.modifiers', 'availabilities', 'storeOverrides'])->findOrFail($item);

        // Tier prices keyed by tier.
        $tierPrices = $model->tierPrices->mapWithKeys(fn ($p) => [$p->tier => (float) $p->price])->all();

        $groups = $model->modifierGroups->map(fn ($g) => [
            'name' => $g->name,
            'required' => (bool) $g->required,
            'min_select' => $g->min_select,
            'max_select' => $g->max_select,
            'modifiers' => $g->modifiers->map(fn ($m) => [
                'name' => $m->name,
                'price' => (float) $m->price,
                'image' => $m->image,
            ])->values(),
        ])->values();

        // Time windows keyed by day; store overrides keyed by store id.
        $availabilities = $model->availabilities->map(fn ($a) => [
            'day' => $a->day_of_week,
            'start' => $a->start_time ? substr((string) $a->start_time, 0, 5) : '',
            'end' => $a->end_time ? substr((string) $a->end_time, 0, 5) : '',
        ])->values();

        $storeOverrides = $model->storeOverrides->mapWithKeys(fn ($o) => [$o->store_id => (bool) $o->available])->all();

        return view('menu.items.form', [
            'menu' => $cat->menu,
            'category' => $cat,
            'item' => $model,
            'currency' => $this->currency($request),
            'menuTiers' => $cat->menu->tiers()->pluck('tier')->sort()->values()->all(),
            'itemData' => ['tierPrices' => $tierPrices, 'groups' => $groups, 'availabilities' => $availabilities, 'storeOverrides' => $storeOverrides],
            'stores' => $this->stores($request),
        ]);
    }

    public function update(Request $request, int $menu, int $category, int $item): RedirectResponse
    {
        $cat = $this->category($request, $menu, $category);
        $model = $cat->items()->findOrFail($item);
        $data = $this->validateItem($request);

        DB::transaction(function () use ($model, $request, $data) {
            if ($request->hasFile('image')) {
                $data['attributes']['image'] = $request->file('image')->store('menu/items', 'public');
            }
            $model->update($data['attributes']);
            $this->syncChildren($request, $model);
        });

        return redirect()->route('portal.menus.categories.items.edit', [$menu, $category, $item])->with('status', 'Item updated.');
    }

    public function destroy(Request $request, int $menu, int $category, int $item): RedirectResponse
    {
        $cat = $this->category($request, $menu, $category);
        $cat->items()->findOrFail($item)->delete();

        return redirect()->route('portal.menus.show', $menu)->with('status', 'Item deleted.');
    }

    public function reorder(Request $request, int $menu, int $category): JsonResponse
    {
        $cat = $this->category($request, $menu, $category);
        $validated = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']]);
        $ids = $cat->items()->pluck('id')->all();

        DB::transaction(function () use ($validated, $ids, $cat) {
            $pos = 0;
            foreach ($validated['order'] as $id) {
                if (in_array((int) $id, $ids, true)) {
                    $cat->items()->whereKey($id)->update(['sort_order' => $pos++]);
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    private function currency(Request $request): string
    {
        /** @var Business $business */
        $business = $request->attributes->get('current_business');

        return $business->currency ?: 'MYR';
    }

    /**
     * The current business's stores (for the per-store availability control).
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Store>
     */
    private function stores(Request $request)
    {
        /** @var Business $business */
        $business = $request->attributes->get('current_business');

        return $business->stores()->orderBy('name')->get();
    }

    /**
     * @return array{attributes: array<string, mixed>}
     */
    private function validateItem(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'image', 'max:4096'],

            // Base price per tier (keyed by tier number).
            'tier_prices' => ['sometimes', 'array'],
            'tier_prices.*' => ['nullable', 'numeric', 'min:0'],

            'groups' => ['sometimes', 'array'],
            'groups.*.name' => ['required_with:groups', 'string', 'max:255'],
            'groups.*.min_select' => ['nullable', 'integer', 'min:0'],
            'groups.*.max_select' => ['nullable', 'integer', 'min:0'],
            'groups.*.modifiers' => ['sometimes', 'array'],
            'groups.*.modifiers.*.name' => ['required_with:groups.*.modifiers', 'string', 'max:255'],
            'groups.*.modifiers.*.price' => ['required_with:groups.*.modifiers', 'numeric', 'min:0'],

            // Time control: per-day windows.
            'availability' => ['sometimes', 'array'],
            'availability.*.enabled' => ['sometimes'],
            'availability.*.start' => ['nullable', 'date_format:H:i'],
            'availability.*.end' => ['nullable', 'date_format:H:i'],

            // Store control: per-store availability.
            'store_available' => ['sometimes', 'array'],
        ]);

        return [
            'attributes' => [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'status' => $request->boolean('status'),
            ],
        ];
    }

    /**
     * Rebuild tier prices, modifier groups + modifiers, availabilities, and
     * store overrides from the submitted form. Child rows are rebuilt wholesale.
     */
    private function syncChildren(Request $request, MenuItem $item): void
    {
        $this->syncTierPrices($request, $item);

        // Modifier groups + modifiers (rebuilt wholesale).
        foreach ($item->modifierGroups()->withTrashed()->get() as $g) {
            $g->modifiers()->withTrashed()->forceDelete();
        }
        $item->modifierGroups()->withTrashed()->forceDelete();

        $groupSort = 0;
        $groupFiles = $request->file('groups', []);
        foreach ((array) $request->input('groups', []) as $gKey => $group) {
            if (empty($group['name'])) {
                continue;
            }
            $createdGroup = $item->modifierGroups()->create([
                'name' => $group['name'],
                'required' => ! empty($group['required']),
                'min_select' => $group['min_select'] ?? 0,
                'max_select' => ($group['max_select'] ?? '') === '' ? null : (int) $group['max_select'],
                'sort_order' => $groupSort++,
            ]);

            $modSort = 0;
            foreach ((array) ($group['modifiers'] ?? []) as $mKey => $mod) {
                if (empty($mod['name'])) {
                    continue;
                }
                $image = null;
                $file = $groupFiles[$gKey]['modifiers'][$mKey]['image'] ?? null;
                if ($file) {
                    $image = $file->store('menu/modifiers', 'public');
                }
                $createdGroup->modifiers()->create([
                    'name' => $mod['name'],
                    'price' => $mod['price'] ?? 0, // additional charge
                    'image' => $image,
                    'status' => ! isset($mod['status']) || $mod['status'],
                    'sort_order' => $modSort++,
                ]);
            }
        }

        $this->syncAvailabilities($request, $item);
        $this->syncStoreOverrides($request, $item);
    }

    /**
     * Base price per tier. A tier with a provided price gets a row; blank tiers
     * are skipped (no price set for that tier).
     */
    private function syncTierPrices(Request $request, MenuItem $item): void
    {
        $item->tierPrices()->withTrashed()->forceDelete();

        foreach ((array) $request->input('tier_prices', []) as $tier => $price) {
            if ($price === null || $price === '') {
                continue;
            }
            $item->tierPrices()->create([
                'tier' => (int) $tier,
                'price' => (float) $price,
            ]);
        }
    }

    /**
     * Time control: rebuild per-day availability windows. A day with "enabled"
     * ticked and a start/end gets a row; everything else means "always"
     * (no rows for that day).
     */
    private function syncAvailabilities(Request $request, MenuItem $item): void
    {
        $item->availabilities()->withTrashed()->forceDelete();

        foreach ((array) $request->input('availability', []) as $day => $row) {
            if (empty($row['enabled'])) {
                continue;
            }
            if (! in_array($day, \Genie\Shared\Enums\DayOfWeek::values(), true)) {
                continue;
            }
            $item->availabilities()->create([
                'day_of_week' => $day,
                'start_time' => $row['start'] ?: null,
                'end_time' => $row['end'] ?: null,
            ]);
        }
    }

    /**
     * Store control: a row is written only when the owner explicitly marks a
     * store unavailable (false). Available (default) stores need no row.
     */
    private function syncStoreOverrides(Request $request, MenuItem $item): void
    {
        $item->storeOverrides()->withTrashed()->forceDelete();

        $flags = (array) $request->input('store_available', []);
        $business = $item->category->menu->business;
        $storeIds = $business->stores()->pluck('id')->all();

        foreach ($storeIds as $storeId) {
            // Checkbox present+checked => available (no row). Absent => unavailable.
            $available = ! empty($flags[$storeId]);
            if (! $available) {
                $item->storeOverrides()->create(['store_id' => $storeId, 'available' => false]);
            }
        }
    }
}

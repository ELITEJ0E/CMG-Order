<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Menu management for the current business. A menu is assigned to numeric store
 * tiers; its categories (and their items) are ordered via drag-and-drop
 * (sort_order), which the mini program reflects.
 */
class MenuController extends Controller
{
    private function business(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    public function index(Request $request): View
    {
        $menus = $this->business($request)->menus()->with('tiers')->latest()->get();

        return view('menu.index', ['menus' => $menus]);
    }

    public function create(Request $request): View
    {
        $this->business($request);

        return view('menu.form', ['menu' => new Menu(['status' => true]), 'tiers' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $this->business($request);
        $data = $this->validateMenu($request);

        $menu = DB::transaction(function () use ($business, $data) {
            $menu = $business->menus()->create($data['attributes']);
            $this->syncTiers($menu, $data['tiers']);

            return $menu;
        });

        return redirect()->route('portal.menus.show', $menu->id)->with('status', 'Menu created.');
    }

    public function show(Request $request, int $menu): View
    {
        $model = $this->business($request)->menus()
            ->with(['tiers', 'categories' => fn ($q) => $q->withCount('items')])
            ->findOrFail($menu);

        return view('menu.show', ['menu' => $model]);
    }

    public function edit(Request $request, int $menu): View
    {
        $model = $this->business($request)->menus()->with('tiers')->findOrFail($menu);

        return view('menu.form', [
            'menu' => $model,
            'tiers' => $model->tiers->pluck('tier')->all(),
        ]);
    }

    public function update(Request $request, int $menu): RedirectResponse
    {
        $business = $this->business($request);
        $model = $business->menus()->findOrFail($menu);
        $data = $this->validateMenu($request, $model);

        DB::transaction(function () use ($model, $data) {
            $model->update($data['attributes']);
            $this->syncTiers($model, $data['tiers']);
        });

        return redirect()->route('portal.menus.show', $model->id)->with('status', 'Menu updated.');
    }

    public function destroy(Request $request, int $menu): RedirectResponse
    {
        $model = $this->business($request)->menus()->findOrFail($menu);
        $model->delete();

        return redirect()->route('portal.menus.index')->with('status', 'Menu deleted.');
    }

    /**
     * @return array{attributes: array<string, mixed>, tiers: array<int, int>}
     */
    private function validateMenu(Request $request, ?Menu $menu = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'boolean'],
            'tiers' => ['sometimes', 'array'],
            'tiers.*' => ['integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $attributes = [
            'name' => $validated['name'],
            'status' => $request->boolean('status'),
        ];

        if ($request->hasFile('image')) {
            $attributes['image'] = $request->file('image')->store('menus', 'public');
        }

        $tiers = array_values(array_unique(array_map('intval', (array) ($validated['tiers'] ?? []))));

        return ['attributes' => $attributes, 'tiers' => $tiers];
    }

    /**
     * Replace the menu's tier assignments (restore-if-trashed to dodge the
     * unique index clash with soft-deleted rows).
     *
     * @param  array<int, int>  $tiers
     */
    private function syncTiers(Menu $menu, array $tiers): void
    {
        $existing = $menu->tiers()->pluck('tier')->all();

        foreach (array_diff($tiers, $existing) as $tier) {
            $trashed = $menu->tiers()->onlyTrashed()->where('tier', $tier)->first();
            $trashed ? $trashed->restore() : $menu->tiers()->create(['tier' => $tier]);
        }

        $toRemove = array_diff($existing, $tiers);
        if ($toRemove !== []) {
            $menu->tiers()->whereIn('tier', $toRemove)->delete();
        }
    }
}

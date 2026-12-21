<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Menu;
use App\Models\MenuCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Categories within a menu. Ordered via sort_order; the portal reorders them by
 * drag-and-drop (persisted through the `reorder` endpoint). Each category has an
 * active and an inactive image.
 */
class MenuCategoryController extends Controller
{
    private function menu(Request $request, int $menu): Menu
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected.');

        return $business->menus()->findOrFail($menu);
    }

    public function create(Request $request, int $menu): View
    {
        $model = $this->menu($request, $menu);

        return view('menu.category-form', ['menu' => $model, 'category' => new MenuCategory(['status' => true])]);
    }

    public function store(Request $request, int $menu): RedirectResponse
    {
        $model = $this->menu($request, $menu);
        $data = $this->validateCategory($request);

        $data['sort_order'] = (int) $model->categories()->max('sort_order') + 1;
        $model->categories()->create($data);

        return redirect()->route('portal.menus.show', $model->id)->with('status', 'Category created.');
    }

    public function edit(Request $request, int $menu, int $category): View
    {
        $model = $this->menu($request, $menu);
        $cat = $model->categories()->findOrFail($category);

        return view('menu.category-form', ['menu' => $model, 'category' => $cat]);
    }

    public function update(Request $request, int $menu, int $category): RedirectResponse
    {
        $model = $this->menu($request, $menu);
        $cat = $model->categories()->findOrFail($category);
        $cat->update($this->validateCategory($request));

        return redirect()->route('portal.menus.show', $model->id)->with('status', 'Category updated.');
    }

    public function destroy(Request $request, int $menu, int $category): RedirectResponse
    {
        $model = $this->menu($request, $menu);
        $model->categories()->findOrFail($category)->delete();

        return redirect()->route('portal.menus.show', $model->id)->with('status', 'Category deleted.');
    }

    /**
     * Persist a new drag-and-drop order. Receives an ordered list of category ids.
     */
    public function reorder(Request $request, int $menu): JsonResponse
    {
        $model = $this->menu($request, $menu);

        $validated = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['integer'],
        ]);

        $ids = $model->categories()->pluck('id')->all();

        DB::transaction(function () use ($validated, $ids, $model) {
            $position = 0;
            foreach ($validated['order'] as $id) {
                if (in_array((int) $id, $ids, true)) {
                    $model->categories()->whereKey($id)->update(['sort_order' => $position++]);
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCategory(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'boolean'],
            'image_active' => ['nullable', 'image', 'max:4096'],
            'image_inactive' => ['nullable', 'image', 'max:4096'],
        ]);

        $data = [
            'name' => $validated['name'],
            'status' => $request->boolean('status'),
        ];

        if ($request->hasFile('image_active')) {
            $data['image_active'] = $request->file('image_active')->store('menu/categories', 'public');
        }
        if ($request->hasFile('image_inactive')) {
            $data['image_inactive'] = $request->file('image_inactive')->store('menu/categories', 'public');
        }

        return $data;
    }
}

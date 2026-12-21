<?php

namespace App\Http\Admin;

use App\Models\Category;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class CategoryController
{
    /**
     * The menu's categories.
     *
     * Every category, deactivated ones too, in menu order.
     */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->orderBy('sort')->orderBy('code')->get());
    }

    /**
     * Create a category.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example BURGERS
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** @example Burgers */
            'name' => ['required', 'string', 'max:100'],
            /**
             * The heading it sits under on the menu rail.
             *
             * @example Core menu
             */
            'group' => ['sometimes', 'nullable', 'string', 'max:50'],
            /** Lower first; 0 when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $category = Category::query()->create($data);

        return (new CategoryResource($category->refresh()))->response()->setStatusCode(201);
    }

    /**
     * A category.
     */
    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category);
    }

    /**
     * Change a category.
     *
     * Only the fields sent change. `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Category $category): CategoryResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($category)],
            'name' => ['sometimes', 'string', 'max:100'],
            'group' => ['sometimes', 'nullable', 'string', 'max:50'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $category->fill($data)->save();

        return new CategoryResource($category);
    }

    /**
     * Deactivate a category.
     *
     * It stays on record, with its items, but they are off every device at its next sync.
     */
    public function destroy(Category $category): CategoryResource
    {
        $category->fill(['active' => false])->save();

        return new CategoryResource($category);
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('categories', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}

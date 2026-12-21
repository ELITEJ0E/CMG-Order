<?php

namespace App\Http\Admin;

use App\Catalog\DefaultOptions;
use App\Domain\Menu\ItemBadge;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class ItemController
{
    private const FIELDS = ['category_id', 'code', 'name', 'subcategory', 'description', 'price', 'size', 'station', 'badge', 'combo_contents', 'sort', 'active'];

    /**
     * The menu's items.
     *
     * Every item, deactivated ones too, in menu order, each with its modifier groups.
     */
    public function index(): AnonymousResourceCollection
    {
        return ItemResource::collection(Item::query()->inMenuOrder()->with('modifierGroupLinks')->get());
    }

    /**
     * Create an item.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example BUR-001
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** One of the Tenant's categories. */
            'category_id' => ['required', 'uuid', $this->category()],
            /** @example Classic Beef Burger */
            'name' => ['required', 'string', 'max:100'],
            /** @example Burgers */
            'subcategory' => ['sometimes', 'nullable', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            /**
             * Sen, at every outlet.
             *
             * @example 1720
             */
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            /** @example Regular */
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            /**
             * The kitchen station its tickets go to.
             *
             * @example Grill
             */
            'station' => ['sometimes', 'nullable', 'string', 'max:50'],
            /**
             * When it is sold, in the outlet's time, from `starts` until before `ends` ("HH:MM"); null for all day.
             *
             * @var array{name: string, starts: string, ends: string}|null
             */
            'daypart' => ['sometimes', 'nullable', 'array:name,starts,ends'],
            'daypart.name' => ['required_with:daypart', 'string', 'max:50'],
            'daypart.starts' => ['required_with:daypart', 'date_format:H:i'],
            'daypart.ends' => ['required_with:daypart', 'date_format:H:i', 'different:daypart.starts'],
            'badge' => ['sometimes', 'nullable', Rule::enum(ItemBadge::class)],
            /**
             * A combo's contents.
             *
             * @var list<string>|null
             */
            'combo_contents' => ['sometimes', 'nullable', 'array', 'max:20'],
            'combo_contents.*' => ['string', 'max:100'],
            /** Lower first; 0 when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            ...$this->linkRules(),
        ]);
        $links = $this->links($data);

        $item = DB::transaction(function () use ($data, $links): Item {
            $item = new Item([...Arr::only($data, self::FIELDS), ...$this->daypart($data)]);
            $item->save();
            $item->linkModifierGroups($links ?? []);

            return $item;
        });

        return (new ItemResource($item->refresh()->load('modifierGroupLinks')))->response()->setStatusCode(201);
    }

    /**
     * An item.
     */
    public function show(Item $item): ItemResource
    {
        return new ItemResource($item->load('modifierGroupLinks'));
    }

    /**
     * Change an item.
     *
     * Only the fields sent change; `modifier_groups` replaces the list. A sold line keeps the price it was sold at.
     * `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Item $item): ItemResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($item)],
            'category_id' => ['sometimes', 'uuid', $this->category()],
            'name' => ['sometimes', 'string', 'max:100'],
            'subcategory' => ['sometimes', 'nullable', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'price' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'station' => ['sometimes', 'nullable', 'string', 'max:50'],
            /** @var array{name: string, starts: string, ends: string}|null */
            'daypart' => ['sometimes', 'nullable', 'array:name,starts,ends'],
            'daypart.name' => ['required_with:daypart', 'string', 'max:50'],
            'daypart.starts' => ['required_with:daypart', 'date_format:H:i'],
            'daypart.ends' => ['required_with:daypart', 'date_format:H:i', 'different:daypart.starts'],
            'badge' => ['sometimes', 'nullable', Rule::enum(ItemBadge::class)],
            /** @var list<string>|null */
            'combo_contents' => ['sometimes', 'nullable', 'array', 'max:20'],
            'combo_contents.*' => ['string', 'max:100'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
            ...$this->linkRules(),
        ]);
        $links = $this->links($data);

        DB::transaction(function () use ($item, $data, $links): void {
            $item->fill([...Arr::only($data, self::FIELDS), ...(array_key_exists('daypart', $data) ? $this->daypart($data) : [])])->save();

            if ($links !== null) {
                $item->linkModifierGroups($links);
            }
        });

        return new ItemResource($item->load('modifierGroupLinks'));
    }

    /**
     * Deactivate an item.
     *
     * It stays on record, but is off every device at its next sync.
     */
    public function destroy(Item $item): ItemResource
    {
        $item->fill(['active' => false])->save();

        return new ItemResource($item->load('modifierGroupLinks'));
    }

    /**
     * @return array<string, mixed>
     */
    private function linkRules(): array
    {
        return [
            /**
             * Its modifier groups, in the order the popup shows them: each group once, with whether the item requires
             * it even when the group's min is 0, and the options the popup opens with (each an active option of the
             * group, no more in all than its max; null or left out for the group's own defaults).
             *
             * @var list<array{modifier_group_id: string, required?: bool, default_options?: list<array{option_id: string, quantity?: int}>}>
             */
            'modifier_groups' => ['sometimes', 'array', 'max:20'],
            'modifier_groups.*' => ['array:modifier_group_id,required,default_options'],
            'modifier_groups.*.modifier_group_id' => ['required', 'uuid', 'distinct', Rule::exists('modifier_groups', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            'modifier_groups.*.required' => ['sometimes', 'boolean'],
            'modifier_groups.*.default_options' => ['sometimes', 'nullable', 'array', 'max:'.ModifierGroup::MAX_CHOICES],
            'modifier_groups.*.default_options.*' => ['array:option_id,quantity'],
            'modifier_groups.*.default_options.*.option_id' => ['required', 'uuid'],
            'modifier_groups.*.default_options.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:'.ModifierGroup::MAX_CHOICES],
        ];
    }

    /**
     * The item's links as sent, each with its own defaults checked against its group. Null when the request sends no
     * `modifier_groups`.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{modifier_group_id: string, required: bool, default_options: list<array{option_id: string, quantity: int}>|null}>|null
     *
     * @throws ValidationException
     */
    private function links(array $data): ?array
    {
        if (! array_key_exists('modifier_groups', $data)) {
            return null;
        }

        $groups = ModifierGroup::query()->with('options')->findMany(array_column($data['modifier_groups'], 'modifier_group_id'))->keyBy('id');
        $links = [];
        $errors = [];

        foreach ($data['modifier_groups'] as $i => $link) {
            $group = $groups[$link['modifier_group_id']];
            $required = (bool) ($link['required'] ?? false);
            $defaults = isset($link['default_options'])
                ? array_map(fn (array $default): array => ['option_id' => $default['option_id'], 'quantity' => (int) ($default['quantity'] ?? 1)], $link['default_options'])
                : null;

            foreach (DefaultOptions::problems($group->toDomain($required), $defaults ?? []) as $problem) {
                $errors["modifier_groups.{$i}.default_options"][] = $problem;
            }

            $links[] = ['modifier_group_id' => $group->id, 'required' => $required, 'default_options' => $defaults];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $links;
    }

    /**
     * The daypart's columns from the request's `daypart`: all three, or none for all day.
     *
     * @param  array<string, mixed>  $data
     * @return array{daypart_name: ?string, daypart_starts: ?string, daypart_ends: ?string}
     */
    private function daypart(array $data): array
    {
        $daypart = $data['daypart'] ?? null;

        return [
            'daypart_name' => $daypart['name'] ?? null,
            'daypart_starts' => $daypart['starts'] ?? null,
            'daypart_ends' => $daypart['ends'] ?? null,
        ];
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('items', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }

    private function category(): Exists
    {
        return Rule::exists('categories', 'id')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}

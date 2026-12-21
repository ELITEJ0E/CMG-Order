<?php

namespace App\Http\Terminal\Catalog;

use App\Catalog\ItemImages;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\ItemModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
final class CatalogItemResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            /** @example BUR-001 */
            'code' => $this->code,
            /** @format uuid */
            'category_id' => $this->category_id,
            /** @example Classic Beef Burger */
            'name' => $this->name,
            /** @example Burgers */
            'subcategory' => $this->subcategory,
            'description' => $this->description,
            /**
             * Its photo; null for none (the till shows an icon). A URL reference: resolve it against the API's address,
             * as it may be a path alone (`/catalog-images/…`). The path changes whenever the photo does, so a device may
             * keep the file for as long as its catalogue lists the path.
             *
             * @var string|null
             *
             * @example /catalog-images/items/3/5f1c0e8b9a2d4c6e7f8091a2b3c4d5e6f708192a3b4c5d6e7f8091a2b3c4d5e6.jpg
             */
            'image_url' => app(ItemImages::class)->reference($this->image),
            /**
             * Sen.
             *
             * @example 1720
             */
            'price' => $this->price,
            /** @example Regular */
            'size' => $this->size,
            /**
             * The kitchen station its tickets go to.
             *
             * @example Grill
             */
            'station' => $this->station,
            /**
             * When it is sold, in the outlet's time: from `starts` until before `ends`, past midnight when `ends` is
             * earlier. Null: all day.
             *
             * @var array{name: string, starts: string, ends: string}|null
             */
            'daypart' => $this->daypart_name === null ? null : ['name' => $this->daypart_name, 'starts' => $this->daypart_starts, 'ends' => $this->daypart_ends],
            /** The menu tile's tag; null for a core item. */
            'badge' => $this->badge,
            /** A combo's contents. */
            'combo_contents' => $this->combo_contents,
            /**
             * Its modifier groups, in the order the popup shows them. `required`: the item needs a choice from the
             * group (the group's min, or the item's own say). `defaults`: the options the popup opens with.
             *
             * @var list<array{modifier_group_id: string, required: bool, defaults: list<array{option_id: string, quantity: int}>}>
             */
            'modifier_groups' => $this->modifierGroupLinks->map(fn (ItemModifierGroup $link): array => [
                'modifier_group_id' => $link->modifier_group_id,
                'required' => $link->required || $link->modifierGroup->min > 0,
                'defaults' => $link->effectiveDefaults(),
            ])->values()->all(),
            /**
             * Whether the outlet sells it now, on each of its channels (the 86 state).
             *
             * @var array{pos: bool, kiosk: bool, mini_program: bool, mobile_app: bool}
             */
            'availability' => [
                ...ItemAvailability::everywhere(),
                ...$this->availability->mapWithKeys(fn (ItemAvailability $row): array => [$row->channel->value => $row->available])->all(),
            ],
        ];
    }
}

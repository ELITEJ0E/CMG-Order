<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Item;
use App\Models\ItemModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
final class ItemResource extends JsonResource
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
             * Sen, at every outlet.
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
             * When it is sold, in the outlet's time: from `starts` until before `ends`. Null: all day.
             *
             * @var array{name: string, starts: string, ends: string}|null
             */
            'daypart' => $this->daypart_name === null ? null : ['name' => $this->daypart_name, 'starts' => $this->daypart_starts, 'ends' => $this->daypart_ends],
            /** The menu tile's tag; null for a core item. */
            'badge' => $this->badge,
            /** A combo's contents. */
            'combo_contents' => $this->combo_contents,
            /**
             * Its modifier groups, in the order the popup shows them. `default_options`: the options the popup opens
             * with; null for the group's own defaults.
             */
            'modifier_groups' => $this->modifierGroupLinks->map(fn (ItemModifierGroup $link): array => [
                'modifier_group_id' => $link->modifier_group_id,
                'required' => $link->required,
                'default_options' => $link->default_options,
            ])->values()->all(),
            /** Lower first, in its category. */
            'sort' => $this->sort,
            /** False once deactivated: it is off every device. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}

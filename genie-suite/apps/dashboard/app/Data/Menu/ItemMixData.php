<?php

namespace App\Data\Menu;

use App\Data\Sales\MixRowData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One item's net sales split five ways (hi-fi v1.2 item slide-in, HITL 44):
 * by outlet and by region against each one's size (Outlet Mix), and by order
 * type, channel and daypart, each largest first. The channels are also its
 * Profile's Sold At.
 */
#[TypeScript(location: ['Menu'])]
class ItemMixData extends Data
{
    /**
     * @param  list<ItemPlaceRowData>  $outlets
     * @param  list<ItemPlaceRowData>  $regions
     * @param  list<MixRowData>  $orderTypes
     * @param  list<MixRowData>  $channels
     * @param  list<MixRowData>  $dayparts
     */
    public function __construct(
        public readonly array $outlets,
        public readonly array $regions,
        public readonly array $orderTypes,
        public readonly array $channels,
        public readonly array $dayparts,
    ) {}
}

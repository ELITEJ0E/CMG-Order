<?php

namespace App\Data\Cards;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A page filter a card's figures follow. A card shows "Not filtered by …"
 * for a filter set on the page that it doesn't take (HITL 50 a). The values
 * are the filter state's keys, with `item` for the item chip (HITL 46 a).
 */
#[TypeScript(location: ['Cards'])]
enum CardFilter: string
{
    case Period = 'period';
    case Outlets = 'outlets';
    case Channels = 'channels';
    case OrderTypes = 'orderTypes';
    case Item = 'item';
}

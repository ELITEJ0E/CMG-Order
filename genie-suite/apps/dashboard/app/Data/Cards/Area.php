<?php

namespace App\Data\Cards;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A card's area: the Add Cards library's group and the first part of its id.
 * The library labels `rewards` "Loyalty".
 */
#[TypeScript(location: ['Cards'])]
enum Area: string
{
    case Today = 'today';
    case Sales = 'sales';
    case Operations = 'operations';
    case Outlets = 'outlets';
    case Menu = 'menu';
    case Members = 'members';
    case Rewards = 'rewards';

    /**
     * Whether its cards need the plan with Members and Loyalty (the CDP,
     * `CdpAccess`): without it they are left out of the library and hidden
     * from a layout (HITL 48 d).
     */
    public function needsCdp(): bool
    {
        return $this === self::Members || $this === self::Rewards;
    }
}

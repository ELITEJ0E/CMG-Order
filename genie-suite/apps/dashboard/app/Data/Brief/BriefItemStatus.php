<?php

namespace App\Data\Brief;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A Daily Business Brief item's status, as the AI Engine writes it
 * (DailyBriefItem.status). The engine also accepts "Favourable" on an
 * attachment; we send the spelling it writes.
 */
#[TypeScript(location: ['Brief'])]
enum BriefItemStatus: string
{
    case Critical = 'Critical';
    case Monitor = 'Monitor';
    case Favorable = 'Favorable';
}

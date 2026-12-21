<?php

namespace App\Data\Shared;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How far a dashboard page's or card's figures run (see Mart for which marts
 * read which layers).
 */
#[TypeScript(location: ['Shared'])]
enum Coverage: string
{
    /** Closed Days and Open Days: the serving views, to the last Sync. */
    case LastSync = 'last-sync';

    /** Closed Days only: the batch marts, to the Watermark ("to 21 Oct"). */
    case Watermark = 'watermark';
}

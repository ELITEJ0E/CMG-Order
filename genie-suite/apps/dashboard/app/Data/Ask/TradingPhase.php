<?php

namespace App\Data\Ask;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where the merchant's day stands, which sets Ask Beely's starter questions
 * (Today's Brief + Ask Beely Guidelines v1.0, §3.0).
 */
#[TypeScript(location: ['Ask'])]
enum TradingPhase: string
{
    case BeforeOpening = 'before_opening';
    case DuringTrading = 'during_trading';
    case AfterClose = 'after_close';
}

<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The line under a Rewards card: the points behind Points Outstanding's
 * value, as of the end of the period; null when the mart holds none.
 */
#[TypeScript(location: ['Rewards'])]
class RewardNotesData extends Data
{
    public function __construct(
        public readonly ?int $pointsOutstanding,
    ) {}
}

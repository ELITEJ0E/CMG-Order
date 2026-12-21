<?php

namespace App\Data\Members;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The line under Active Members, as of the end of the period: its share of
 * all members in scope. Null when no member is in scope. Members at Risk has
 * no line (hi-fi v1.2).
 */
#[TypeScript(location: ['Members'])]
class MemberNotesData extends Data
{
    public function __construct(
        public readonly ?float $activeSharePct,
    ) {}
}

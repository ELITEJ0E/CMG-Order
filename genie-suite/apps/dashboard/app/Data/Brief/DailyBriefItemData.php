<?php

namespace App\Data\Brief;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One line of Today's Brief: its status dot and text.
 */
#[TypeScript(location: ['Brief'])]
class DailyBriefItemData extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly string $text,
        public readonly BriefItemStatus $status,
    ) {}
}

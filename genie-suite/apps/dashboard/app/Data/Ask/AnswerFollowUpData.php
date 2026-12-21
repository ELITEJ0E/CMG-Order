<?php

namespace App\Data\Ask;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The either/or question Beely offers after a card (StructuredAnswer.follow_up):
 * two choices, each sent back as the next question.
 */
#[TypeScript(location: ['Ask'])]
class AnswerFollowUpData extends Data
{
    public function __construct(
        public readonly string $question,
        /** @var list<string> Two choices. */
        public readonly array $options,
    ) {}
}

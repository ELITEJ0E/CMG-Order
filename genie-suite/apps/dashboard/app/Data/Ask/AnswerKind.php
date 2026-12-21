<?php

namespace App\Data\Ask;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A quick reply (one or two plain sentences) or a card (a Point, why and
 * evidence, then a follow-up), as the guidelines answer a question.
 */
#[TypeScript(location: ['Ask'])]
enum AnswerKind: string
{
    case Quick = 'quick';
    case Card = 'card';
}

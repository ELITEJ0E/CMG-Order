<?php

namespace App\Data\Ask;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How big a change Beely's card answer describes, judged against its usual
 * swing (the guidelines' status: StructuredAnswer.status). The engine spells
 * it "Favourable" here, unlike the brief's "Favorable".
 */
#[TypeScript(location: ['Ask'])]
enum AnswerStatus: string
{
    case Critical = 'Critical';
    case Monitor = 'Monitor';
    case Normal = 'Normal';
    case Favourable = 'Favourable';
}

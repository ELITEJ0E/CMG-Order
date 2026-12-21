<?php

namespace App\Data\Ask;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An outlet or item an answer names (StructuredAnswer.evidence), with the
 * key its detail slide-in opens by: the outlet's id or the item's code. The
 * key is null when the name matches no single outlet or item the person can
 * see, and the name is then shown without a link.
 */
#[TypeScript(location: ['Ask'])]
class AnswerEvidenceData extends Data
{
    public function __construct(
        public readonly EvidenceKind $kind,
        public readonly string $name,
        /** A figure for the row, when the engine gives one. */
        public readonly ?string $value,
        public readonly ?string $key,
    ) {}

    public function withKey(?string $key): self
    {
        return new self($this->kind, $this->name, $this->value, $key);
    }
}

<?php

namespace App\Services\AiData\Shapes;

use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;
use UnexpectedValueException;

/** An outlet's or product's id, written as its Mask Token: the id itself never goes. */
final class TokenShape extends Shape
{
    public function __construct(public readonly EntityKind $kind) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new UnexpectedValueException("Expected a {$this->kind->value} id, got ".get_debug_type($value).'.');
        }

        return $writing->token($this->kind, (string) $value);
    }

    public function schema(Components $components): array
    {
        return [
            'type' => 'string',
            'pattern' => MaskToken::pattern($this->kind),
            'description' => "The {$this->kind->value}'s Mask Token; masking/map holds its name.",
        ];
    }
}

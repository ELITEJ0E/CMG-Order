<?php

namespace App\Services\AiData\Shapes;

use UnexpectedValueException;

/** A number, string or boolean, written as it is. */
final class ScalarShape extends Shape
{
    /** @param 'integer'|'number'|'string'|'boolean' $type */
    public function __construct(public readonly string $type) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        $fits = match ($this->type) {
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'string' => is_string($value),
            'boolean' => is_bool($value),
        };

        if (! $fits) {
            throw new UnexpectedValueException("Expected {$this->type}, got ".get_debug_type($value).'.');
        }

        return $value;
    }

    public function schema(Components $components): array
    {
        return ['type' => $this->type];
    }
}

<?php

namespace App\Services\AiData\Shapes;

use BackedEnum;
use UnexpectedValueException;

final class EnumShape extends Shape
{
    /** @param class-string<BackedEnum> $class */
    public function __construct(public readonly string $class) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! $value instanceof $this->class) {
            throw new UnexpectedValueException("Expected {$this->class}, got ".get_debug_type($value).'.');
        }

        return $value->value;
    }

    public function schema(Components $components): array
    {
        $values = array_map(fn (BackedEnum $case): int|string => $case->value, $this->class::cases());

        return ['type' => is_int($values[0] ?? null) ? 'integer' : 'string', 'enum' => $values];
    }
}

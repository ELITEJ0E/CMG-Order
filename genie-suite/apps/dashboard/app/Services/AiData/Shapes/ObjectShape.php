<?php

namespace App\Services\AiData\Shapes;

use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Named values, every one present: written from an array by key. A name is
 * snake_case, read from the array's camelCase key where the array has no
 * key of that name, as the Data properties are written.
 */
final class ObjectShape extends Shape
{
    /**
     * @param  array<string, Shape>  $properties
     * @param  array<string, string>  $sources  the key each property is read from, where it isn't its own name
     */
    public function __construct(
        public readonly array $properties,
        public readonly array $sources = [],
    ) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! is_array($value)) {
            throw new UnexpectedValueException('Expected an array, got '.get_debug_type($value).'.');
        }

        $written = [];

        foreach ($this->properties as $name => $shape) {
            $source = $this->sources[$name] ?? (array_key_exists($name, $value) ? $name : Str::camel($name));

            if (! array_key_exists($source, $value)) {
                throw new UnexpectedValueException("Expected the key {$source}.");
            }

            $written[$name] = $shape->write($value[$source], $writing);
        }

        return $written;
    }

    public function schema(Components $components): array
    {
        return [
            'type' => 'object',
            'properties' => array_map(fn (Shape $shape): array => $shape->schema($components), $this->properties),
            'required' => array_keys($this->properties),
            'additionalProperties' => false,
        ];
    }

    public function hasRows(): bool
    {
        foreach ($this->properties as $shape) {
            if ($shape->hasRows()) {
                return true;
            }
        }

        return false;
    }
}

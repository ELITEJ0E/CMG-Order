<?php

namespace App\Services\AiData\Shapes;

use UnexpectedValueException;

final class ListShape extends Shape
{
    public function __construct(public readonly Shape $item) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! is_array($value)) {
            throw new UnexpectedValueException('Expected a list, got '.get_debug_type($value).'.');
        }

        return array_map(fn (mixed $item): mixed => $this->item->write($item, $writing), array_values($value));
    }

    public function schema(Components $components): array
    {
        return ['type' => 'array', 'items' => $this->item->schema($components)];
    }

    public function hasRows(): bool
    {
        return $this->item->hasRows();
    }
}

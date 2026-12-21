<?php

namespace App\Services\AiData\Shapes;

use UnexpectedValueException;

/** One of several Data classes, written by whichever the value is. */
final class OneOfShape extends Shape
{
    /** @param list<DataShape> $shapes */
    public function __construct(public readonly array $shapes) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        foreach ($this->shapes as $shape) {
            if ($value instanceof $shape->class) {
                return $shape->write($value, $writing);
            }
        }

        throw new UnexpectedValueException('No shape takes '.get_debug_type($value).'.');
    }

    public function schema(Components $components): array
    {
        return ['oneOf' => array_map(fn (Shape $shape): array => $shape->schema($components), $this->shapes)];
    }
}

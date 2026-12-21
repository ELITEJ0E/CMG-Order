<?php

namespace App\Services\AiData\Shapes;

final class NullableShape extends Shape
{
    public function __construct(public readonly Shape $shape) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        return $value === null ? null : $this->shape->write($value, $writing);
    }

    public function schema(Components $components): array
    {
        $schema = $this->shape->schema($components);

        // A plain type takes null beside it; a reference or a choice is one of two.
        if (isset($schema['type']) && is_string($schema['type']) && ! isset($schema['enum'])) {
            $schema['type'] = [$schema['type'], 'null'];

            return $schema;
        }

        return ['anyOf' => [$schema, ['type' => 'null']]];
    }

    public function hasRows(): bool
    {
        return $this->shape->hasRows();
    }
}

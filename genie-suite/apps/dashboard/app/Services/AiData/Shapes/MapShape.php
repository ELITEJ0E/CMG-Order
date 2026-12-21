<?php

namespace App\Services\AiData\Shapes;

use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;
use stdClass;
use UnexpectedValueException;

/** Values by key; an outlet's or product's id as key is written as its Mask Token. */
final class MapShape extends Shape
{
    public function __construct(
        public readonly Shape $value,
        public readonly ?EntityKind $keys = null,
    ) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! is_array($value)) {
            throw new UnexpectedValueException('Expected a map, got '.get_debug_type($value).'.');
        }

        $written = [];

        foreach ($value as $key => $item) {
            $key = $this->keys === null ? (string) $key : $writing->token($this->keys, (string) $key);
            $written[$key] = $this->value->write($item, $writing);
        }

        // An empty map is still an object in the JSON, never [].
        return $written === [] ? new stdClass : $written;
    }

    public function schema(Components $components): array
    {
        $schema = ['type' => 'object', 'additionalProperties' => $this->value->schema($components)];

        if ($this->keys !== null) {
            $schema['propertyNames'] = ['pattern' => MaskToken::pattern($this->keys)];
        }

        return $schema;
    }

    public function hasRows(): bool
    {
        return $this->value->hasRows();
    }
}

<?php

namespace App\Services\AiData\Shapes;

use UnexpectedValueException;

/**
 * A table's rows, in the table's order: the first `limit`, and how many
 * after them were left out, so the AI Engine can say "and 40 more" or ask
 * again with a larger limit.
 */
final class RowsShape extends Shape
{
    public function __construct(public readonly Shape $row) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! is_array($value)) {
            throw new UnexpectedValueException('Expected rows, got '.get_debug_type($value).'.');
        }

        $rows = array_values($value);
        $kept = $writing->limit === null ? $rows : array_slice($rows, 0, $writing->limit);

        return [
            'rows' => array_map(fn (mixed $row): mixed => $this->row->write($row, $writing), $kept),
            'omitted' => count($rows) - count($kept),
        ];
    }

    public function schema(Components $components): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'rows' => ['type' => 'array', 'items' => $this->row->schema($components)],
                'omitted' => [
                    'type' => 'integer',
                    'minimum' => 0,
                    'description' => 'The rows after these that `limit` left out.',
                ],
            ],
            'required' => ['rows', 'omitted'],
            'additionalProperties' => false,
        ];
    }

    public function hasRows(): bool
    {
        return true;
    }
}

<?php

namespace App\Services\AiData\Shapes;

use Closure;

/**
 * The OpenAPI document's `components.schemas`: each Data class's schema
 * once, named by reference wherever it is used.
 */
final class Components
{
    /** @var array<string, array<string, mixed>> */
    private array $schemas = [];

    /**
     * A reference to `$name`, its schema built the first time it is named.
     *
     * @param  Closure(): array<string, mixed>  $schema
     * @return array{'$ref': string}
     */
    public function ref(string $name, Closure $schema): array
    {
        if (! array_key_exists($name, $this->schemas)) {
            // Held first, so a schema that names itself doesn't build twice.
            $this->schemas[$name] = [];
            $this->schemas[$name] = $schema();
        }

        return ['$ref' => '#/components/schemas/'.$name];
    }

    /** @return array<string, array<string, mixed>> by name */
    public function all(): array
    {
        $schemas = $this->schemas;
        ksort($schemas);

        return $schemas;
    }
}

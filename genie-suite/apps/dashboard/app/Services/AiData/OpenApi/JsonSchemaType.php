<?php

namespace App\Services\AiData\OpenApi;

use Dedoc\Scramble\Support\Generator\Types\Type;

/**
 * A JSON Schema written by the card Shapes, put into Scramble's document as it is: OpenAPI 3.1's schemas are JSON
 * Schema 2020-12, so a Shape's schema needs no translation. The CDP's POS event schemas go in the same way.
 */
final class JsonSchemaType extends Type
{
    /**
     * @param  array<string, mixed>  $schema
     */
    public function __construct(private readonly array $schema)
    {
        parent::__construct('object');
    }

    public function serializeAs31(): mixed
    {
        return $this->schema;
    }

    public function serializeAs32(): mixed
    {
        return $this->schema;
    }
}

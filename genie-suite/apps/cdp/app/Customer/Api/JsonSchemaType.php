<?php

namespace App\Customer\Api;

use Dedoc\Scramble\Support\Generator\Types\Type;

/**
 * A JSON Schema written by hand, put into an OpenAPI document as it is: OpenAPI 3.1's schemas are JSON Schema
 * 2020-12, so the event schemas need no translation.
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

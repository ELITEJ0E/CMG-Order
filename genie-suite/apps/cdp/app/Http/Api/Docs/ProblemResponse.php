<?php

namespace App\Http\Api\Docs;

use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * An error response of the Genie POS API in the OpenAPI spec: `application/problem+json` (RFC 9457), as Problems
 * renders it, with the codes it can carry and when.
 */
final class ProblemResponse
{
    /**
     * @param  array<string, string>  $codes  when each code is given, by code
     */
    public static function make(Components $components, int $status, array $codes): Response
    {
        $description = collect($codes)->map(fn (string $when, string $code): string => "- `{$code}`: {$when}")->implode("\n");

        return Response::make($status)
            ->setDescription($description)
            ->setContent('application/problem+json', Schema::fromType(self::schema($components)));
    }

    private static function schema(Components $components): Reference
    {
        if ($components->hasSchema('Problem')) {
            return new Reference('schemas', 'Problem', $components);
        }

        $problem = (new ObjectType)
            ->addProperty('type', (new StringType)->setDescription('Always `about:blank`: `code` says what went wrong.'))
            ->addProperty('title', (new StringType)->setDescription('The HTTP status phrase.'))
            ->addProperty('status', new IntegerType)
            ->addProperty('detail', (new StringType)->setDescription('For people: what went wrong, in English.'))
            ->addProperty('code', (new StringType)->setDescription('For code: what went wrong. Stable (contract §6).'))
            ->addProperty('request_id', (new StringType)->format('uuid')->setDescription('The `Genie-Request-Id` of the request, for support.'))
            ->addProperty('errors', (new ObjectType)
                ->setDescription('For `invalid_request` from a bad body or query: what is wrong, by field.')
                ->additionalProperties((new ArrayType)->setItems(new StringType)))
            ->setRequired(['type', 'title', 'status', 'detail', 'code', 'request_id']);

        return $components->addSchema('Problem', Schema::fromType($problem));
    }
}

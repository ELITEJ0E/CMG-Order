<?php

namespace App\Http\Api\Docs;

use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * An error response of the POS APIs in the OpenAPI document: `application/problem+json` (RFC 9457), as Problems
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

    /**
     * Document the codes under the status on the operation. A problem response already there keeps its codes, with
     * these added; any other response under the status (Scramble's own, as for a throttle) gives way. The operation
     * gets a response of its own, so one shared with other operations is never changed.
     *
     * @param  array<string, string>  $codes  when each code is given, by code
     */
    public static function addTo(Operation $operation, Components $components, int $status, array $codes): Response
    {
        $kept = [];
        $documented = [];

        foreach ($operation->responses ?? [] as $response) {
            $resolved = $response instanceof Reference ? $response->resolve() : $response;

            if ((int) $resolved->code !== $status) {
                $kept[] = $response;

                continue;
            }

            if (isset($resolved->content['application/problem+json'])) {
                $documented = self::codesIn($resolved);
            }
        }

        // A code given for two reasons (a header the group checks, and one the endpoint checks) lists both.
        foreach ($codes as $code => $when) {
            $documented[$code] = isset($documented[$code]) && $documented[$code] !== $when ? "{$documented[$code]} Or: {$when}" : $when;
        }

        $operation->responses = $kept;
        $response = self::make($components, $status, $documented);
        $operation->addResponse($response);

        return $response;
    }

    /**
     * The codes a problem response made by make() lists.
     *
     * @return array<string, string>
     */
    private static function codesIn(Response $response): array
    {
        preg_match_all('/^- `([a-z0-9_]+)`: (.*)$/m', $response->description, $matches, PREG_SET_ORDER);

        return array_column($matches, 2, 1);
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
            ->addProperty('code', (new StringType)->setDescription('For code: what went wrong. Stable.'))
            ->addProperty('request_id', (new StringType)->format('uuid')->setDescription('The `Genie-Request-Id` of the request, for support.'))
            ->addProperty('minimum_version', (new StringType)->setDescription('For `app_update_required`: the oldest app version the service serves.'))
            ->addProperty('errors', (new ObjectType)
                ->setDescription('For `validation_failed`: what is wrong, by field.')
                ->additionalProperties((new ArrayType)->setItems(new StringType)))
            ->setRequired(['type', 'title', 'status', 'detail', 'code', 'request_id']);

        return $components->addSchema('Problem', Schema::fromType($problem));
    }
}

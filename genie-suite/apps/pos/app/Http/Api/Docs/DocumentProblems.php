<?php

namespace App\Http\Api\Docs;

use App\Http\Api\RequireIdempotencyKey;
use App\Http\Api\RespondsWithProblem;
use App\Http\Middleware\AssignRequestId;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Adds to each operation of both POS APIs what Scramble cannot see from its controller: the request ID header every
 * request may carry, the errors any endpoint can answer with (the rate limit, an unexpected error), and a POST's
 * `Idempotency-Key` where RequireIdempotencyKey takes it. An endpoint's own errors come from its RespondsWithProblem
 * attributes.
 */
final class DocumentProblems extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $operation->addParameters([
            Parameter::make(AssignRequestId::HEADER, 'header')
                ->description('A UUID tracing the request, the same on each retry of it. Echoed on the response; made up when absent or not a UUID.')
                ->setSchema(Schema::fromType((new StringType)->format('uuid'))),
        ]);

        $problems = [
            429 => ['too_many_requests' => 'Too many requests. Wait for `Retry-After` seconds.'],
            500 => ['server_error' => 'Something went wrong in the POS. Quote `request_id` to support.'],
        ];

        if (strtoupper($operation->method) === 'POST' && RouteMiddleware::runs($routeInfo->route, RequireIdempotencyKey::class)) {
            $operation->addParameters([
                Parameter::make(RequireIdempotencyKey::HEADER, 'header')
                    ->required(true)
                    ->description('Unique per operation, reused on every retry of it (a UUID is best). The same key with the same body replays the first response, with `Idempotent-Replayed: true`, for 72 hours.')
                    ->setSchema(Schema::fromType((new StringType)->pattern('^[\x21-\x7E]{1,255}$'))),
            ]);
            $problems[400] = ['invalid_request' => 'The `Idempotency-Key` header is missing or malformed.'];
            $problems[409] = [
                'idempotency_conflict' => 'The `Idempotency-Key` was used before with a different request.',
                'request_in_progress' => 'The first request with this `Idempotency-Key` is still running. Retry shortly.',
            ];
        }

        foreach ($routeInfo->reflectionAction()?->getAttributes(RespondsWithProblem::class) ?? [] as $attribute) {
            $problem = $attribute->newInstance();
            $problems[$problem->status][$problem->code] = $problem->when;
        }

        $components = $this->openApiTransformer->getComponents();

        foreach ($problems as $status => $codes) {
            $response = ProblemResponse::addTo($operation, $components, $status, $codes);

            if ($status === 429) {
                $response->addHeader('Retry-After', new Header(
                    description: 'Seconds until the caller may send again.',
                    required: true,
                    schema: Schema::fromType(new IntegerType),
                ));
            }
        }

        usort($operation->responses, fn (Response|Reference $a, Response|Reference $b): int => self::status($a) <=> self::status($b));
    }

    private static function status(Response|Reference $response): int
    {
        return (int) ($response instanceof Reference ? $response->resolve()->code : $response->code);
    }
}

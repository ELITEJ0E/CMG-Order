<?php

namespace App\Customer\Api;

use App\Http\Api\Docs\ProblemResponse;
use App\Http\Api\RespondsWithProblem;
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
 * Adds what a service API's middleware group does to each of its operations, which Scramble cannot see from the
 * controllers: the headers it reads, and the errors it answers with (the POS contract's §2 and §6, which the
 * consumer API shares). An endpoint's own errors come from its RespondsWithProblem attributes.
 */
abstract class DocumentServiceApi extends OperationExtension
{
    /**
     * Who calls the API, as its docs name them mid-sentence: "Genie POS", "the mini program's backend".
     */
    abstract protected function caller(): string;

    /**
     * The errors the API's own middleware adds to those every service API shares.
     *
     * @return array<int, array<string, string>> codes and when each is answered, by status
     */
    protected function problems(): array
    {
        return [];
    }

    private function callerAtStart(): string
    {
        return ucfirst($this->caller());
    }

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $post = strtoupper($operation->method) === 'POST';

        $operation->addParameters(array_filter([
            Parameter::make('Genie-Tenant-Id', 'header')
                ->required(true)
                ->description("The Tenant the request is for. {$this->callerAtStart()} is one client acting for every Tenant.")
                ->setSchema(Schema::fromType((new StringType)->pattern('^[1-9][0-9]{0,17}$')))
                ->example('3'),
            Parameter::make('Genie-Request-Id', 'header')
                ->description('A UUID tracing the request through both systems. Echoed on the response; made up when absent.')
                ->setSchema(Schema::fromType((new StringType)->format('uuid'))),
            $post ? Parameter::make('Idempotency-Key', 'header')
                ->required(true)
                ->description('Unique per operation, reused on every retry of it (a UUID is best). The same key with the same body replays the first response, for 72 hours.')
                ->setSchema(Schema::fromType((new StringType)->pattern('^[\x21-\x7E]{1,255}$'))) : null,
        ]));

        $components = $this->openApiTransformer->getComponents();

        $problems = [
            400 => ['invalid_request' => 'A header is missing or wrong, or the body or query fails validation (`errors` says how).'],
            401 => ['unauthenticated' => "No service token, or one that is expired, not for `cdp-api`, or not from {$this->caller()}."],
            403 => ['cdp_not_entitled' => 'The Tenant does not exist, is disabled, or does not have the CDP.'],
            429 => ['rate_limited' => 'Too many requests for this Tenant. Wait for `Retry-After` seconds.'],
            503 => ['service_unavailable' => 'The CDP cannot check the token or the Tenant just now. Retry with backoff.'],
        ];

        foreach ($this->problems() as $status => $codes) {
            $problems[$status] = [...$problems[$status] ?? [], ...$codes];
        }

        if ($post) {
            $problems[409] = [
                'idempotency_conflict' => 'The `Idempotency-Key` was used before with a different request.',
                'request_in_progress' => 'The first request with this `Idempotency-Key` is still running. Retry shortly.',
            ];
        }

        foreach ($routeInfo->reflectionAction()?->getAttributes(RespondsWithProblem::class) ?? [] as $attribute) {
            $problem = $attribute->newInstance();
            $problems[$problem->status][$problem->code] = $problem->when;
        }

        $documented = array_map(self::status(...), $operation->responses ?? []);

        foreach ($problems as $status => $codes) {
            if (in_array($status, $documented, true)) {
                continue;
            }

            $response = ProblemResponse::make($components, $status, $codes);

            if ($status === 429) {
                $response->addHeader('Retry-After', new Header(
                    description: 'Seconds until the Tenant may send again.',
                    required: true,
                    schema: Schema::fromType(new IntegerType),
                ));
            }

            $operation->addResponse($response);
        }

        usort($operation->responses, fn (Response|Reference $a, Response|Reference $b): int => self::status($a) <=> self::status($b));
    }

    private static function status(Response|Reference $response): int
    {
        return (int) ($response instanceof Reference ? $response->resolve()->code : $response->code);
    }
}

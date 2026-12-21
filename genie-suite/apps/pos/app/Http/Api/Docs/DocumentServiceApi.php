<?php

namespace App\Http\Api\Docs;

use App\Http\Api\SetServiceTenant;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Adds what a service API's middleware group does to each of its operations, which Scramble cannot see from the
 * controllers: the Tenant header SetServiceTenant reads, and the errors the sign-in answers with. One subclass per
 * service API, naming its caller. Runs before DocumentProblems, which adds the errors every operation shares and sorts
 * the responses.
 */
abstract class DocumentServiceApi extends OperationExtension
{
    /** Who calls the API, as a sentence names it mid-way: "the Back Office". */
    abstract protected function caller(): string;

    /**
     * Problems the group's middleware answers with, by status: codes and when each is given.
     *
     * @return array<int, array<string, string>>
     */
    protected function problems(): array
    {
        return [
            400 => ['invalid_request' => 'The `Genie-Tenant-Id` header is missing or not a Tenant ID.'],
            401 => ['invalid_token' => "No service token, or one that is expired, not for `pos-api`, or not from {$this->caller()}."],
            403 => ['pos_not_entitled' => 'The Tenant does not exist, is disabled, or does not have the POS.'],
            503 => ['service_unavailable' => 'The POS cannot check the token or the Tenant with Keycloak just now. Retry with backoff.'],
        ];
    }

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $operation->addParameters([
            Parameter::make(SetServiceTenant::HEADER, 'header')
                ->required(true)
                ->description('The Tenant the request is for. '.ucfirst($this->caller()).' is one client acting for every Tenant.')
                ->setSchema(Schema::fromType((new StringType)->pattern('^[1-9][0-9]{0,17}$')))
                ->example('3'),
        ]);

        $components = $this->openApiTransformer->getComponents();
        foreach ($this->problems() as $status => $codes) {
            ProblemResponse::addTo($operation, $components, $status, $codes);
        }
    }
}

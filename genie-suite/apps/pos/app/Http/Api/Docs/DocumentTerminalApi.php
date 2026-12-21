<?php

namespace App\Http\Api\Docs;

use App\Http\Terminal\AuthenticateDevice;
use App\Http\Terminal\RequireMinimumVersion;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Adds the device sign-in to each terminal operation behind it, which Scramble cannot see from the controllers: the
 * device token it asks for, and the errors it answers with. The time and pairing need no token. Runs before
 * DocumentProblems, which adds the errors every operation shares and sorts the responses.
 */
final class DocumentTerminalApi extends OperationExtension
{
    public const SCHEME = 'deviceToken';

    /**
     * Problems AuthenticateDevice answers with, by status: codes and when each is given.
     */
    public const PROBLEMS = [
        401 => ['invalid_device_token' => 'No device token, or one that is unknown or revoked: pair the device again.'],
        403 => ['pos_not_entitled' => 'The device\'s Tenant no longer has the POS.'],
        503 => ['service_unavailable' => 'The POS cannot check the Tenant with Keycloak just now. Retry with backoff.'],
    ];

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (! RouteMiddleware::runs($routeInfo->route, AuthenticateDevice::class)) {
            return;
        }

        $components = $this->openApiTransformer->getComponents();
        $components->addSecurityScheme(self::SCHEME, SecurityScheme::http('bearer')
            ->setDescription('The device token pairing gave (`POST /devices/pair`).')
            ->as(self::SCHEME));
        $operation->addSecurity(new SecurityRequirement([self::SCHEME => []]));

        $operation->addParameters([
            Parameter::make(RequireMinimumVersion::HEADER, 'header')
                ->required(false)
                ->description('The app\'s build, `<version>+<build>` as in its pubspec (e.g. `0.1.0+1`); the service keeps it as the device\'s last seen. Only the part before `+` is compared with the minimum version.')
                ->setSchema(Schema::fromType((new StringType)->example('0.1.0+1'))),
        ]);

        if (RouteMiddleware::runs($routeInfo->route, RequireMinimumVersion::class)) {
            ProblemResponse::addTo($operation, $components, 426, ['app_update_required' => 'The app\'s `Genie-App-Version` is below the minimum the service serves (`minimum_version`): update the app. Never given on `POST /sync/commands`, `GET /time` or pairing, so sales are never refused.']);
        }

        foreach (self::PROBLEMS as $status => $codes) {
            ProblemResponse::addTo($operation, $components, $status, $codes);
        }
    }
}

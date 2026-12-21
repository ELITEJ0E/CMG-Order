<?php

use App\Customer\Pos\Http\DocumentPosEvents;
use App\Customer\Pos\PosEventSchemas;
use App\Customer\Pos\Producer;

/**
 * The first JSON block after the heading in the human-readable contract, decoded as the schemas need it.
 */
function contractExample(string $heading): object
{
    $contract = (string) file_get_contents(base_path('../../docs/plans/customer-data-platform/contracts/genie-pos-cdp.md'));
    $after = substr($contract, (int) strpos($contract, $heading));
    preg_match('/```json\n(.*?)\n```/s', $after, $match);

    return json_decode($match[1], false, 512, JSON_THROW_ON_ERROR);
}

test('the contract\'s example event is valid against the schemas POS is given', function () {
    $schemas = new PosEventSchemas;
    $event = contractExample('**Envelope:**');
    $event->data = contractExample('### 4.2 `OrderCompleted` v1');

    expect($schemas->envelopeErrors($event))->toBe([])
        ->and($schemas->dataErrors('OrderCompleted', 1, $event->data))->toBe([]);
});

test('each Try it example is a batch of events its API accepts', function (Producer $producer) {
    $schemas = new PosEventSchemas;
    $types = [];

    foreach ((new DocumentPosEvents($producer))->examples() as $name => $example) {
        foreach ($example['events'] as $index => $envelope) {
            $event = json_decode((string) json_encode($envelope), false, 512, JSON_THROW_ON_ERROR);
            $types[] = $event->event_type;

            expect($schemas->envelopeErrors($event))->toBe([], "{$name}'s event {$index}: its envelope")
                ->and($schemas->dataErrors($event->event_type, $event->event_version, $event->data))->toBe([], "{$name}'s event {$index}: its data")
                ->and($producer->dataErrors($event->event_type, $event->data))->toBe([], "{$name}'s event {$index}, as {$producer->value} reports it")
                ->and($event->producer)->toBe($producer->value);
        }
    }

    expect(array_values(array_unique($types)))->toEqualCanonicalizing(array_keys(PosEventSchemas::SUPPORTED));
})->with([Producer::GeniePos, Producer::MiniProgram]);

test('every schema is valid JSON, and every supported event has one', function () {
    foreach (PosEventSchemas::SUPPORTED as $type => $versions) {
        foreach ($versions as $version) {
            expect(PosEventSchemas::directory()."/{$type}.v{$version}.schema.json")->toBeReadableFile();
        }
    }

    foreach (glob(PosEventSchemas::directory().'/*.json') as $file) {
        expect(file_get_contents($file))->json();
    }
});

test('each committed OpenAPI document is the one the code generates', function (string $api, string $contract) {
    $path = tempnam(sys_get_temp_dir(), 'openapi');

    $this->artisan('scramble:export', ['--api' => $api, '--path' => $path])->assertSuccessful();

    expect(json_decode((string) file_get_contents($path), true))
        ->toEqual(json_decode((string) file_get_contents(resource_path("contracts/{$contract}/openapi.json")), true));

    unlink($path);
})->with([
    'the Genie POS API' => ['default', 'genie-pos-cdp'],
    'the consumer API' => ['consumer', 'genie-mini-program-cdp'],
])->note('Run `php artisan scramble:export` and `php artisan scramble:export --api=consumer` after changing an API.');

test('each document has only its own API\'s paths', function () {
    $paths = fn (string $contract): array => array_keys(json_decode((string) file_get_contents(resource_path("contracts/{$contract}/openapi.json")), true)['paths']);

    expect($paths('genie-pos-cdp'))->toContain('/members/lookup')->each->not->toStartWith('/consumer')
        ->and($paths('genie-mini-program-cdp'))->toBe(['/members/otp', '/members/verify', '/members/{member}/standing', '/members/{member}', '/members/{member}/consent', '/members/{member}/points', '/members/{member}/offers', '/members/{member}/addresses', '/members/{member}/addresses/{address}', '/members/{member}/devices/{device}', '/loyalty/programme', '/points/reservations', '/points/reservations/{reservation}', '/members/{member}/referral', '/members/{member}/referral-invites', '/members/{member}/vouchers', '/vouchers/reservations', '/vouchers/reservations/{reservation}', '/members/{member}/voucher-codes', '/rewards', '/rewards/{reward}/exchanges', '/content', '/events']);
});

test('the docs page shows the spec in Scalar, pinned and without its proxy', function () {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get('/docs/api')
        ->assertOk()
        ->assertSee('Genie POS ↔ CDP', false)
        ->assertSee('https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0', false)
        ->assertSee('Scalar.createApiReference', false)
        ->assertSee('"telemetry":false', false)
        ->assertSee('"agent":{"disabled":true}', false)
        ->assertDontSee('proxy.scalar.com', false);
})->note('ADR-026: every Laravel API uses the same Scalar version and settings.');

test('the consumer API has its own docs page', function () {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get('/docs/api/consumer')
        ->assertOk()
        ->assertSee('Mini program and mobile app ↔ CDP', false)
        ->assertSee('https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0', false);
});

test('staging opens both docs pages to guests, with requests sent to staging', function (string $page, string $apiPath) {
    $this->app->detectEnvironment(fn () => 'staging');

    $this->get($page)->assertOk();
    expect($this->getJson("{$page}.json")->assertOk()->json('servers'))
        ->toBe([['url' => url($apiPath), 'description' => 'Staging']]);
})->with([
    'the Genie POS API' => ['/docs/api', 'api/v1'],
    'the consumer API' => ['/docs/api/consumer', 'api/v1/consumer'],
]);

test('Authorize fetches the service token from the environment\'s Keycloak', function (string $page) {
    $tokenUrl = fn (): string => $this->getJson("{$page}.json")->assertOk()
        ->json('components.securitySchemes.serviceToken.flows.clientCredentials.tokenUrl');

    $this->app->detectEnvironment(fn () => 'local');
    expect($tokenUrl())->toBe('http://localhost:8180/realms/genie/protocol/openid-connect/token');

    $this->app->detectEnvironment(fn () => 'staging');
    config(['genie-auth.issuer' => 'http://192.0.2.37:8180/realms/genie/']);
    expect($tokenUrl())->toBe('http://192.0.2.37:8180/realms/genie/protocol/openid-connect/token');
})->with(['/docs/api', '/docs/api/consumer']);

test('Try it fills the blanked IDs and times on send, and locally Authorize has the dev client', function (string $page, string $client) {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get($page)->assertOk()
        ->assertSee('content: tryIt.blankExamples(', false)
        ->assertSee('await tryIt.fill(new Request(input, init))', false)
        ->assertSee("'x-scalar-client-id': \"{$client}\"", false)
        ->assertSee("clientSecret: \"dev-{$client}-secret\"", false);

    $this->app->detectEnvironment(fn () => 'staging');

    $this->get($page)->assertOk()
        ->assertSee('content: tryIt.blankExamples(', false)
        ->assertDontSee('x-scalar-client-id', false)
        ->assertDontSee('-secret"', false);
})->with([
    'the Genie POS API' => ['/docs/api', 'genie-pos'],
    'the consumer API' => ['/docs/api/consumer', 'genie-mini-program'],
]);

test('production keeps the docs pages closed', function (string $page) {
    $this->app->detectEnvironment(fn () => 'production');

    $this->get($page)->assertForbidden();
})->with(['/docs/api', '/docs/api/consumer']);

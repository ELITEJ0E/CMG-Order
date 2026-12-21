<?php

use Tests\Support\PipelineContract;

/*
 * The OpenAPI documents are the APIs' contract (ADR-026): any client generates its types from the committed exports,
 * so they must be what the code generates.
 */

test('each committed OpenAPI document is the one the code generates', function (string $api, string $contract) {
    $path = tempnam(sys_get_temp_dir(), 'openapi');

    $this->artisan('scramble:export', ['--api' => $api, '--path' => $path])->assertSuccessful();

    expect(json_decode((string) file_get_contents($path), true))
        ->toEqual(json_decode((string) file_get_contents(resource_path("contracts/{$contract}/openapi.json")), true));

    unlink($path);
})->with([
    'the terminal API' => ['default', 'terminal'],
    'the admin API' => ['admin', 'admin'],
    'the pipeline API' => ['pipeline', 'pipeline'],
])->note('Run `php artisan scramble:export`, `php artisan scramble:export --api=admin` and `php artisan scramble:export --api=pipeline` after changing an API.');

test('each document has only its own API\'s paths', function () {
    $paths = fn (string $contract): array => array_keys(json_decode((string) file_get_contents(resource_path("contracts/{$contract}/openapi.json")), true)['paths'] ?? []);

    expect($paths('terminal'))->toEqualCanonicalizing([
        '/availability/{item}',
        '/broadcasting/auth',
        '/business-days/{date}/close',
        '/business-days/{date}/end-of-day',
        '/business-days/{date}/z-reports',
        '/catalog',
        '/device',
        '/devices/pair',
        '/floor',
        '/loyalty/programme',
        '/members',
        '/members/lookup',
        '/orders',
        '/orders/{order}',
        '/reports/summary',
        '/staff',
        '/staff/{staff}/pin',
        '/sync/changes',
        '/sync/commands',
        '/tables/leases',
        '/tables/{table}/lease',
        '/time',
    ])
        ->and($paths('admin'))->toEqualCanonicalizing([
            '/catalog/import',
            '/categories',
            '/categories/{category}',
            '/devices/{device}',
            '/discounts',
            '/discounts/{discount}',
            '/items',
            '/items/{item}',
            '/modifier-groups',
            '/modifier-groups/{modifierGroup}',
            '/modifier-groups/{modifierGroup}/options',
            '/modifier-groups/{modifierGroup}/options/{option}',
            '/outlets',
            '/outlets/{outlet}',
            '/outlets/{outlet}/areas',
            '/outlets/{outlet}/areas/{area}',
            '/outlets/{outlet}/availability',
            '/outlets/{outlet}/availability/{item}',
            '/outlets/{outlet}/business-days',
            '/outlets/{outlet}/business-days/{date}/drawer-sessions',
            '/outlets/{outlet}/business-days/{date}/z-reports',
            '/outlets/{outlet}/counters',
            '/outlets/{outlet}/counters/{counter}',
            '/outlets/{outlet}/device-pairings',
            '/outlets/{outlet}/devices',
            '/outlets/{outlet}/orders',
            '/outlets/{outlet}/orders/{order}',
            '/outlets/{outlet}/orders/{order}/tax-invoices',
            '/outlets/{outlet}/settings',
            '/outlets/{outlet}/tables',
            '/outlets/{outlet}/tables/{table}',
            '/outlets/{outlet}/tender-options',
            '/outlets/{outlet}/tender-options/{option}',
            '/outlets/{outlet}/training-sessions',
            '/reasons',
            '/reasons/{reason}',
            '/staff',
            '/staff/{staff}',
            '/staff/{staff}/pin',
            '/suppliers',
            '/suppliers/{supplier}',
            '/tax-invoices',
            '/tax-invoices/{invoice}',
            '/tax-invoices/{invoice}/buyer',
            '/tax-invoices/{invoice}/cancel',
            '/tax-invoices/{invoice}/credit-note',
            '/tax-invoices/{invoice}/orders',
            '/tax-invoices/{invoice}/retry',
            '/tenant',
            '/tender-options',
            '/tender-options/{option}',
        ])
        ->and($paths('pipeline'))->toEqualCanonicalizing([
            '/categories',
            '/items',
            '/outlets',
            '/outlets/{outlet}/orders',
            '/outlets/{outlet}/refunds',
        ]);
});

test('errors are documented as problem documents', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')), true);
    $responses = $document['paths']['/time']['get']['responses'];

    expect(array_keys($responses))->toBe([200, 429, 500])
        ->and($responses[429]['content'])->toHaveKey('application/problem+json')
        ->and($responses[500]['content']['application/problem+json']['schema'])->toBe(['$ref' => '#/components/schemas/Problem'])
        ->and($document['components']['schemas']['Problem']['required'])->toBe(['type', 'title', 'status', 'detail', 'code', 'request_id']);
});

test('the admin document asks for the Back Office\'s token and the Tenant, and documents the sign-in\'s errors', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/admin/openapi.json')), true);
    $operation = $document['paths']['/tenant']['get'];

    expect($document['security'])->toBe([['serviceToken' => []]])
        ->and($document['components']['securitySchemes']['serviceToken']['flows']['clientCredentials']['tokenUrl'])
        ->toBe('http://localhost:8180/realms/genie/protocol/openid-connect/token')
        ->and(array_column($operation['parameters'], 'name'))->toBe(['Genie-Tenant-Id', 'Genie-Request-Id'])
        ->and(array_keys($operation['responses']))->toBe([200, 400, 401, 403, 429, 500, 503])
        ->and($operation['responses'][403]['description'])->toContain('`pos_not_entitled`');
});

test('the pipeline document asks for the data pipeline\'s token and the Tenant, and documents its cursors\' errors', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/pipeline/openapi.json')), true);
    $outlets = $document['paths']['/outlets']['get'];
    $orders = $document['paths']['/outlets/{outlet}/orders']['get'];

    expect($document['security'])->toBe([['serviceToken' => []]])
        ->and($document['components']['securitySchemes']['serviceToken']['description'])->toContain('data-pipeline')
        ->and($document['components']['securitySchemes']['serviceToken']['flows']['clientCredentials']['tokenUrl'])
        ->toBe('http://localhost:8180/realms/genie/protocol/openid-connect/token')
        ->and(array_column($outlets['parameters'], 'name'))->toBe(['cursor', 'limit', 'Genie-Tenant-Id', 'Genie-Request-Id'])
        ->and(array_keys($outlets['responses']))->toBe([200, 400, 401, 403, 422, 429, 500, 503])
        ->and($outlets['responses'][401]['description'])->toContain('the data pipeline')
        ->and($outlets['responses'][403]['description'])->toContain('`pos_not_entitled`')
        ->and($outlets['responses'][422]['description'])->toContain('`invalid_cursor`')
        ->and(array_column($orders['parameters'], 'name'))->toBe(['outlet', 'cursor', 'limit', 'Genie-Tenant-Id', 'Genie-Request-Id'])
        ->and(array_keys($orders['responses']))->toBe([200, 400, 401, 403, 404, 409, 422, 429, 500, 503])
        ->and($orders['responses'][409]['description'])->toContain('`cursor_ahead`');

    foreach ($document['paths'] as $operations) {
        expect(array_keys($operations))->toBe(['get']);
    }
});

test('each example page of the pipeline is valid, and its documents refer to each other', function () {
    $pages = [];
    foreach (array_keys(PipelineContract::RESOURCES) as $resource) {
        $pages[$resource] = PipelineContract::example($resource);
        PipelineContract::assertPage($resource, $pages[$resource]);
    }

    $outlets = array_column($pages['outlets']['outlets'], 'outlet_id');
    $categories = array_column($pages['categories']['categories'], 'category_id');
    $items = array_column($pages['items']['items'], 'category_id', 'item_id');
    $lines = [];
    foreach ($pages['orders']['orders'] as $order) {
        expect($outlets)->toContain($order['outlet_id']);
        foreach ($order['lines'] as $line) {
            expect($items)->toHaveKey($line['item_id'])
                ->and($line['category_id'])->toBe($items[$line['item_id']]);
            $lines[$order['pos_order_id']][] = $line['line_id'];
        }
    }
    foreach ($pages['refunds']['refunds'] as $refund) {
        expect($outlets)->toContain($refund['outlet_id'])
            ->and($lines)->toHaveKey($refund['pos_order_id'])
            ->and(array_diff(array_column($refund['lines'], 'line_id'), $lines[$refund['pos_order_id']]))->toBe([])
            ->and(array_sum(array_column($refund['lines'], 'amount')))->toBe($refund['refund_total'])
            ->and(array_sum(array_column($refund['payments'], 'amount')))->toBe($refund['refund_total']);
    }

    expect(array_diff($items, $categories))->toBe([]);
});

test('the terminal document asks for no service token, and for the device token on every route but the time and pairing', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')), true);
    $signedIn = [];

    foreach ($document['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            if (isset($operation['security'])) {
                expect($operation['security'])->toBe([['deviceToken' => []]])
                    ->and($operation['responses'][401]['description'])->toContain('`invalid_device_token`')
                    ->and($operation['responses'][403]['description'])->toContain('`pos_not_entitled`');
                $signedIn[] = strtoupper($method).' '.$path;
            }
        }
    }

    expect($document)->not->toHaveKey('security')
        ->and($document['components']['securitySchemes']['deviceToken'])->toMatchArray(['type' => 'http', 'scheme' => 'bearer'])
        ->and($signedIn)->toEqualCanonicalizing([
            'DELETE /tables/{table}/lease',
            'GET /business-days/{date}/end-of-day',
            'GET /business-days/{date}/z-reports',
            'GET /catalog',
            'GET /device',
            'GET /loyalty/programme',
            'GET /members/lookup',
            'GET /orders',
            'GET /orders/{order}',
            'GET /reports/summary',
            'GET /staff',
            'GET /sync/changes',
            'GET /tables/leases',
            'POST /broadcasting/auth',
            'POST /business-days/{date}/close',
            'POST /members',
            'POST /sync/commands',
            'PUT /availability/{item}',
            'PUT /floor',
            'PUT /staff/{staff}/pin',
            'PUT /tables/{table}/lease',
        ]);
});

test('the catalogue documents its whole document and its 304', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')), true);
    $responses = $document['paths']['/catalog']['get']['responses'];
    $catalog = $responses[200]['content']['application/json']['schema'];
    $catalog = isset($catalog['$ref']) ? $document['components']['schemas'][basename($catalog['$ref'])] : $catalog;

    expect(array_keys($catalog['properties']))->toBe(['version', 'outlet', 'settings', 'categories', 'items', 'modifier_groups', 'discounts', 'reasons', 'tender_options', 'floor_version', 'areas', 'staff'])
        ->and($responses)->toHaveKey(304)
        ->and($responses[200]['headers'])->toHaveKey('ETag');
});

test('a POST that takes an Idempotency-Key documents it', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/admin/openapi.json')), true);

    foreach ($document['paths'] as $path => $operations) {
        if (isset($operations['post'])) {
            expect(array_column($operations['post']['parameters'], 'name'))->toContain('Idempotency-Key')
                ->and($operations['post']['responses'][409]['description'])->toContain('`idempotency_conflict`');
        }
    }

    $pair = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')), true)['paths']['/devices/pair']['post'];
    expect(array_column($pair['parameters'], 'name'))->toContain('Idempotency-Key')
        ->and($pair['responses'][422]['description'])->toContain('`pairing_code_invalid`');
});

test('each docs page shows its document in Scalar, pinned and without its proxy', function (string $page, string $title) {
    $this->app->detectEnvironment(fn () => 'local');

    $this->get($page)
        ->assertOk()
        ->assertSee($title, false)
        ->assertSee('https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0', false)
        ->assertSee('Scalar.createApiReference', false)
        ->assertSee('"telemetry":false', false)
        ->assertSee('"agent":{"disabled":true}', false)
        ->assertDontSee('proxy.scalar.com', false);
    $this->getJson("{$page}.json")->assertOk()->assertJsonPath('info.title', $title);
})->with([
    'the terminal API' => ['/docs/api', 'POS terminal API'],
    'the admin API' => ['/docs/api/admin', 'POS admin API'],
    'the pipeline API' => ['/docs/api/pipeline', 'POS pipeline API'],
])->note('ADR-026: every Laravel API uses the same Scalar version and settings.');

test('the docs pages are local only', function (string $environment, string $page) {
    $this->app->detectEnvironment(fn () => $environment);

    $this->get($page)->assertForbidden();
})->with(['staging', 'production'])->with(['/docs/api', '/docs/api/admin', '/docs/api/pipeline']);

test('sending commands asks for no Idempotency-Key, as each command_id is its key', function () {
    $document = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')), true);
    $commands = $document['paths']['/sync/commands']['post'];

    expect(array_column($commands['parameters'], 'name'))->not->toContain('Idempotency-Key')
        ->and($commands['responses'])->not->toHaveKey(400)
        ->and(array_column($document['paths']['/devices/pair']['post']['parameters'], 'name'))->toContain('Idempotency-Key');
});

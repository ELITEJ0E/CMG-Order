<?php

use App\Data\Cards\CardId;
use App\Models\Tenant;
use App\Services\AiData\Cards\AiCards;
use App\Services\AiData\Cards\CardShapes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\CompliantValidator;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
});

/*
 * What a card answers is what the OpenAPI document says it answers (ADR-042,
 * plan stage 3): each card's body, and the batch's, validates against its
 * schema in the document the AI Engine reads.
 */

const AI_DOCUMENT_ID = 'https://genie.test/api/ai/v1/openapi.json';

/**
 * The spec's own validator: opis's default one writes each `default` into
 * the body it checks, and takes a required key with a default as present.
 */
function aiDocumentValidator(): Validator
{
    $validator = new CompliantValidator(max_errors: 5);
    $validator->resolver()->registerRaw(
        json_encode(aiDocument(), JSON_THROW_ON_ERROR),
        AI_DOCUMENT_ID,
    );

    return $validator;
}

/** The body's validation errors against a schema of the document, by data path; none when it validates. */
function aiSchemaErrors(Validator $validator, TestResponse $response, string $schema, ?string $pointer = null): array
{
    $result = $validator->validate(
        json_decode($response->getContent(), flags: JSON_THROW_ON_ERROR),
        (object) ['$ref' => AI_DOCUMENT_ID.($pointer ?? '#/components/schemas/'.$schema)],
    );

    return $result->isValid() ? [] : (new ErrorFormatter)->format($result->error());
}

dataset('periods', [
    'May 2026 against April' => [['start_date' => '2026-05-01', 'end_date' => '2026-05-31']],
    'May 2026 against May 2025' => [['start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'compare_start_date' => '2025-05-01', 'compare_end_date' => '2025-05-31']],
    '31 May 2026, by outlet' => [['start_date' => '2026-05-31', 'end_date' => '2026-05-31', 'outlet_tokens' => null]],
]);

test('every card\'s body validates against its schema in the OpenAPI document', function (array $filters) {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);
    $grant = grantFor($tenant);
    $validator = aiDocumentValidator();

    if (array_key_exists('outlet_tokens', $filters)) {
        $map = $this->withToken($grant)->getJson('/api/ai/v1/masking/map')->json('map');
        $filters['outlet_tokens'] = implode(',', array_slice(array_filter(
            array_keys($map),
            fn (string $token) => str_starts_with($token, 'outlet_'),
        ), 0, 2));
    }

    $failures = [];

    foreach (app(CardShapes::class)->cards() as $card) {
        $response = $this->withToken($grant)->getJson("/api/ai/v1/cards/{$card->value}?".http_build_query($filters));

        if ($response->status() !== 200) {
            $failures[$card->value] = "HTTP {$response->status()}: ".mb_substr($response->getContent(), 0, 400);

            continue;
        }

        if ($errors = aiSchemaErrors($validator, $response, "card.{$card->value}")) {
            $failures[$card->value] = $errors;
        }
    }

    expect($failures)->toBe([]);
})->with('periods');

test('a card asked for its series or a few rows validates against its schema', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);
    $grant = grantFor($tenant);
    $validator = aiDocumentValidator();
    $period = 'start_date=2026-05-01&end_date=2026-05-31';

    $kpi = $this->withToken($grant)->getJson("/api/ai/v1/cards/sales.net-sales?{$period}&detail=series");
    $rows = $this->withToken($grant)->getJson("/api/ai/v1/cards/sales.net-sales.breakdown?{$period}&limit=1");

    expect(aiSchemaErrors($validator, $kpi, 'card.sales.net-sales'))->toBe([])
        ->and($kpi->json('data.metric.series'))->toBeArray()
        ->and(aiSchemaErrors($validator, $rows, 'card.sales.net-sales.breakdown'))->toBe([]);
});

test('a card is compared with the dates sent, or with the period just before', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);
    $grant = grantFor($tenant);
    $card = '/api/ai/v1/cards/sales.net-sales?start_date=2026-05-01&end_date=2026-05-31';

    $this->withToken($grant)->getJson("{$card}&compare_start_date=2026-02-01&compare_end_date=2026-02-14")
        ->assertOk()
        ->assertJsonPath('filters.applied.period', ['start' => '2026-05-01', 'end' => '2026-05-31'])
        ->assertJsonPath('filters.applied.compare_period', ['start' => '2026-02-01', 'end' => '2026-02-14']);

    $this->withToken($grant)->getJson($card)
        ->assertOk()
        ->assertJsonPath('filters.applied.compare_period', ['start' => '2026-03-27', 'end' => '2026-04-26']);

    $this->withToken($grant)->postJson('/api/ai/v1/cards/batch', [
        'start_date' => '2026-05-01',
        'end_date' => '2026-05-31',
        'compare_start_date' => '2025-05-01',
        'compare_end_date' => '2025-05-31',
        'cards' => [['card' => 'sales.net-sales']],
    ])
        ->assertOk()
        ->assertJsonPath('cards.0.filters.applied.compare_period', ['start' => '2025-05-01', 'end' => '2025-05-31']);
});

test('half a comparison, one that ends before it starts, or the old compare_period is a 422', function (string $query) {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);

    $this->withToken(grantFor($tenant))
        ->getJson("/api/ai/v1/cards/sales.net-sales?start_date=2026-05-01&end_date=2026-05-31&{$query}")
        ->assertUnprocessable();
})->with([
    'only the start' => 'compare_start_date=2026-04-01',
    'only the end' => 'compare_end_date=2026-04-30',
    'ends before it starts' => 'compare_start_date=2026-04-30&compare_end_date=2026-04-01',
    'not a date' => 'compare_start_date=april&compare_end_date=2026-04-30',
    'compare_period' => 'compare_period=year',
]);

test('the batch\'s body validates against its schema, every card in one call', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);

    $response = $this->withToken(grantFor($tenant))->postJson('/api/ai/v1/cards/batch', [
        'start_date' => '2026-05-01',
        'end_date' => '2026-05-31',
        'cards' => array_map(fn (CardId $card) => ['card' => $card->value], array_slice(
            app(CardShapes::class)->cards(), 0, AiCards::MAX_BATCH,
        )),
    ]);

    $response->assertOk();
    expect($response->json('cards'))->toHaveCount(AiCards::MAX_BATCH)
        ->and(aiSchemaErrors(aiDocumentValidator(), $response, 'BatchResponse', pointer: '#/paths/~1cards~1batch/post/responses/200/content/application~1json/schema'))->toBe([]);
});

test('a grant reads the document, and reads it again only when it changes', function () {
    $tenant = Tenant::factory()->create();
    $grant = grantFor($tenant);

    $served = $this->withToken($grant)->getJson('/api/ai/v1/openapi.json')->assertOk();

    expect(array_keys($served->json('paths')))->toBe(array_keys(aiDocument()['paths']))
        ->and($served->json('components.securitySchemes'))->toHaveKey('dataGrant');

    $this->withToken($grant)->withHeader('If-None-Match', $served->headers->get('ETag'))
        ->getJson('/api/ai/v1/openapi.json')
        ->assertStatus(304);
});

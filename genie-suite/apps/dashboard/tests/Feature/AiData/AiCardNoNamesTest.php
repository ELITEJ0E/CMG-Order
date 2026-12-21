<?php

use App\Data\Cards\CardId;
use App\Models\Tenant;
use App\Services\AiData\Cards\AiCards;
use App\Services\AiData\Cards\CardParams;
use App\Services\AiData\Cards\CardShapes;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
});

/*
 * The AI Engine never reads an outlet's or a product's name or source id
 * (ADR-042): it reads Mask Tokens, which only masking/map turns back into
 * names. Every name and id in the fixture holds AI_CARD_SENTINEL.
 */

/** Every outlet and product token in a body. */
function aiTokensIn(string $body): array
{
    preg_match_all('/\b(?:outlet|product)_[0-9a-f]{12}\b/', $body, $matches);

    return array_values(array_unique($matches[0]));
}

test('no card names an outlet or a product, and each one it masks is in the Tenant\'s map', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);
    $grant = grantFor($tenant);
    $map = $this->withToken($grant)->getJson('/api/ai/v1/masking/map')->json('map');
    $cards = app(AiCards::class);

    $leaks = $unmapped = $tokens = [];

    foreach (app(CardShapes::class)->cards() as $card) {
        // Every row and every series the card can give.
        $definition = $cards->card($card->value, cdp: true);
        $params = http_build_query(array_intersect_key(
            ['detail' => 'series', 'limit' => CardParams::MAX_LIMIT],
            array_flip(CardParams::takenBy($definition->kind, $cards->shape($definition)->hasRows())),
        ));

        foreach (['2026-05-01&end_date=2026-05-31', '2026-05-31&end_date=2026-05-31'] as $period) {
            $body = $this->withToken($grant)
                ->getJson("/api/ai/v1/cards/{$card->value}?start_date={$period}&{$params}")
                ->assertOk()
                ->getContent();

            if (stripos($body, AI_CARD_SENTINEL) !== false) {
                $leaks[] = $card->value;
            }

            foreach (aiTokensIn($body) as $token) {
                $tokens[$token] = true;
                if (! array_key_exists($token, $map)) {
                    $unmapped[] = "{$card->value}: {$token}";
                }
            }
        }
    }

    expect($leaks)->toBe([])
        ->and($unmapped)->toBe([])
        ->and(array_keys($tokens))->toEqualCanonicalizing(array_keys($map));
});

test('no card in a batch names an outlet or a product', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);
    $grant = grantFor($tenant);

    foreach (array_chunk(app(CardShapes::class)->cards(), AiCards::MAX_BATCH) as $cards) {
        $body = $this->withToken($grant)->postJson('/api/ai/v1/cards/batch', [
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
            'cards' => array_map(fn (CardId $card) => ['card' => $card->value, 'params' => []], $cards),
        ])->assertOk()->getContent();

        expect(stripos($body, AI_CARD_SENTINEL))->toBeFalse();
    }
});

test('the OpenAPI document a grant is served names no outlet or product', function () {
    $tenant = Tenant::factory()->create();
    seedAiCardFixture($tenant->id);

    $body = $this->withToken(grantFor($tenant))->getJson('/api/ai/v1/openapi.json')->assertOk()->getContent();

    expect(stripos($body, AI_CARD_SENTINEL))->toBeFalse();
});

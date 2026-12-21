<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    $this->tenant = Tenant::factory()->create();
    seedAiCardFixture($this->tenant->id);
});

/*
 * The AI Engine reads Members and Rewards cards only for a Tenant whose plan
 * has the CDP, as the Dashboard shows those pages only to one (ADR-042
 * decision 7, plan stage 3's CDP gate). The grant carries the plan.
 */

const AI_PERIOD = ['start_date' => '2026-05-01', 'end_date' => '2026-05-31'];

test('without the CDP, a Members or Rewards card is a 403, and every other card answers', function () {
    $grant = grantFor($this->tenant, ['dashboard']);

    foreach (['members.active-members', 'rewards.member-sales-share'] as $card) {
        $this->withToken($grant)->getJson("/api/ai/v1/cards/{$card}?".http_build_query(AI_PERIOD))
            ->assertForbidden()
            ->assertExactJson(['message' => "The card {$card} isn't in the Tenant's plan: it needs the CDP."]);
    }

    $this->withToken($grant)->getJson('/api/ai/v1/cards/sales.net-sales?'.http_build_query(AI_PERIOD))->assertOk();
});

test('with the CDP, Members and Rewards cards answer', function () {
    $grant = grantFor($this->tenant, ['dashboard', 'cdp']);

    foreach (['members.active-members', 'rewards.member-sales-share'] as $card) {
        $this->withToken($grant)->getJson("/api/ai/v1/cards/{$card}?".http_build_query(AI_PERIOD))
            ->assertOk()
            ->assertJsonPath('card', $card);
    }
});

test('without the CDP, a batch that asks for a Members or Rewards card is a 403 as a whole', function () {
    $this->withToken(grantFor($this->tenant, ['dashboard']))
        ->postJson('/api/ai/v1/cards/batch', [...AI_PERIOD, 'cards' => [
            ['card' => 'sales.net-sales'],
            ['card' => 'rewards.member-sales-share'],
        ]])
        ->assertForbidden()
        ->assertExactJson(['message' => "The card rewards.member-sales-share isn't in the Tenant's plan: it needs the CDP."]);
});

/** Every `$ref` in a document, recursively. */
function aiRefsIn(array $node): array
{
    $refs = [];

    array_walk_recursive($node, function ($value, $key) use (&$refs) {
        if ($key === '$ref') {
            $refs[] = $value;
        }
    });

    return array_values(array_unique($refs));
}

test('without the CDP, the document a grant reads leaves Members and Rewards cards out, and its ETag differs', function () {
    $without = $this->withToken(grantFor($this->tenant, ['dashboard']))->getJson('/api/ai/v1/openapi.json')->assertOk();
    $with = $this->withToken(grantFor($this->tenant, ['dashboard', 'cdp']))->getJson('/api/ai/v1/openapi.json')->assertOk();
    $cdpCard = fn (string $id): bool => str_starts_with($id, 'members.') || str_starts_with($id, 'rewards.');
    $cardsIn = fn (array $document): array => array_keys(
        $document['paths']['/cards/batch']['post']['requestBody']['content']['application/json']['schema']['properties']['cards']['items']['discriminator']['mapping'],
    );
    $document = $without->json();

    expect(array_filter($cardsIn($document), $cdpCard))->toBe([])
        ->and(array_filter(array_keys($document['paths']), fn (string $path): bool => $cdpCard(substr($path, strlen('/cards/')))))->toBe([])
        ->and(array_column($document['tags'], 'name'))->not->toContain('members')->not->toContain('rewards')
        ->and($cardsIn($document))->toBe(array_values(array_filter($cardsIn($with->json()), fn (string $id): bool => ! $cdpCard($id))))
        ->and(array_filter($cardsIn($with->json()), $cdpCard))->not->toBe([])
        ->and($without->headers->get('ETag'))->not->toBe($with->headers->get('ETag'));

    // Nothing the document still points at was taken out with the cards.
    foreach (aiRefsIn($document) as $ref) {
        $at = $document;
        foreach (explode('/', substr($ref, 2)) as $segment) {
            $at = $at[str_replace(['~1', '~0'], ['/', '~'], $segment)] ?? null;
        }
        expect($at)->not->toBeNull("{$ref} points at nothing");
    }
});

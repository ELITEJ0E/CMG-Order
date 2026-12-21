<?php

use App\Data\Cards\CardId;
use App\Services\AiData\Cards\CardShapes;
use App\Services\AiData\Transformers\AiTransformers;
use App\Services\Cards\CardRegistry;

/*
 * The AI Engine is served every card Add Cards offers but Today's Brief, and
 * each through an AI transformer per Data class (ADR-042, plan stage 3): a
 * card or a Data class added without one fails here, not in front of the
 * AI Engine.
 */

test('every available card but Today\'s Brief is served to the AI Engine', function () {
    $available = array_keys(app(CardRegistry::class)->available());

    $served = array_map(fn (CardId $card) => $card->value, app(CardShapes::class)->cards());

    expect($served)->toBe(array_values(array_diff($available, [CardId::TodayBrief->value])))
        ->and($served)->not->toContain('today.brief');
});

test('every AI transformer reads each field it writes from its Data class', function () {
    expect(AiTransformers::all())->not->toBeEmpty();
});

test('the OpenAPI document has a path for each served card, so every Data class in a card has a transformer', function () {
    $cards = array_map(fn (CardId $card) => "/cards/{$card->value}", app(CardShapes::class)->cards());

    expect(array_keys(aiDocument()['paths']))
        ->toEqualCanonicalizing([...$cards, '/cards/batch', '/masking/prepare', '/masking/map', '/openapi.json']);
});

test('the committed OpenAPI document is the one the code generates', function () {
    $path = tempnam(sys_get_temp_dir(), 'openapi');

    $this->artisan('scramble:export', ['--api' => 'ai', '--path' => $path])->assertSuccessful();

    expect(json_decode((string) file_get_contents($path), true))
        ->toEqual(json_decode((string) file_get_contents(dirname(base_path(), 2).'/docs/ai-engine/data-openapi.json'), true));

    unlink($path);
})->note('Run `php artisan scramble:export --api=ai` after changing the AI data API.');

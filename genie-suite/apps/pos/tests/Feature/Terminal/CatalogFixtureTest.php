<?php

use App\Catalog\ItemImages;
use App\Catalog\TerminalCatalog;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/*
 * The POS app's tests sell from the real catalogue: this writes Hungry House's catalogue document, as GET /catalog
 * serves it, to apps/pos-terminal/test/fixtures/hungry_house_catalog.json (T5), with the photos pos:demo attaches (T8p:
 * the app's tests read them from database/seeders/catalogs/hungry-house-images). It writes only when asked
 * (POS_WRITE_FIXTURES=1), so the suite never changes a file of the app's.
 */

const CATALOG_FIXTURE = '../pos-terminal/test/fixtures/hungry_house_catalog.json';

test('writes Hungry House\'s catalogue document for the app\'s tests', function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $outlet = outlet();
    importCatalog(hungryHouse());

    $document = CurrentTenant::run(3, function () use ($outlet): array {
        $outcome = app(ItemImages::class)->attachFolder(database_path('seeders/catalogs/hungry-house-images'));
        expect($outcome['attached'])->toHaveCount(58);

        return app(TerminalCatalog::class)->document($outlet);
    });

    $openapi = json_decode((string) file_get_contents(resource_path('contracts/terminal/openapi.json')));
    $validator = new Validator(max_errors: 10, stop_at_first_error: false);
    $validator->resolver()->registerRaw($openapi, 'https://pos.genie.test/terminal/openapi.json');
    $result = $validator->validate(
        json_decode(json_encode($document, JSON_THROW_ON_ERROR)),
        'https://pos.genie.test/terminal/openapi.json#/components/schemas/CatalogResource',
    );
    $errors = $result->isValid() ? [] : (new ErrorFormatter)->format($result->error());
    $withoutPhoto = collect(json_decode(json_encode($document['items']), true))->whereNull('image_url')->pluck('code')->all();

    expect($errors)->toBe([])
        ->and($document['items'])->toHaveCount(65)
        ->and($document['modifier_groups'])->toHaveCount(23)
        ->and($withoutPhoto)->toBe(['DES-003', 'ADD-001', 'ADD-002', 'ADD-003', 'ADD-004', 'ADD-006', 'ADD-007']);

    file_put_contents(
        base_path(CATALOG_FIXTURE),
        json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
    );
})->skip(fn (): bool => env('POS_WRITE_FIXTURES') !== '1', 'Set POS_WRITE_FIXTURES=1 to write the app\'s catalogue fixture.');

<?php

use App\Catalog\CatalogImport;
use App\Domain\Menu\Channel;
use App\Domain\Outlet\CustomerDisplayTheme;
use App\Domain\Payment\Tender;
use App\Domain\Reason\ReasonKind;
use App\Models\Area;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Reason;
use App\Models\Table;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * POST /catalog/import: a whole catalogue document, checked as a whole, upserted by code in one transaction, never
 * deleting.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
});

/** Every section's count of one outcome. */
function outcomes(array $result, string $outcome): array
{
    return array_map(fn (array $section): int => count($section[$outcome]), $result);
}

test('the Hungry House file imports whole, and answers what it created', function () {
    $result = admin('POST', 'catalog/import', hungryHouse())->assertOk()->json();

    expect(outcomes($result, 'created'))->toBe([
        'categories' => 11,
        'modifier_groups' => 23,
        'modifier_options' => 92,
        'items' => 65,
        'discounts' => 5,
        'reasons' => 37,
        'tender_options' => 0,
        'settings' => 1,
        'areas' => 3,
        'tables' => 18,
        'availability' => 2,
    ])
        ->and(outcomes($result, 'updated'))->each->toBe(0)
        ->and(outcomes($result, 'missing'))->each->toBe(0)
        // The outlet brought the Tenant its default tender options, which the file lists as they are.
        ->and($result['tender_options']['unchanged'])->toBe(['visa', 'mastercard', 'mydebit', 'amex', 'tng_ewallet', 'grabpay', 'boost', 'shopeepay', 'maybank_qr'])
        ->and($result['tables']['created'][0])->toBe('MVM/T1')
        ->and($result['modifier_options']['created'][0])->toBe('MOD-001/MOD-001-01')
        ->and($result['reasons']['created'][0])->toBe('void/Wrong item entered');

    CurrentTenant::run(3, function () {
        $discount = Discount::query()->where('code', 'BURGER-TUESDAY-20')->sole();
        $item = Item::query()->where('code', 'COM-005')->with('modifierGroupLinks')->sole();

        expect($discount->only('level', 'percent_bp', 'days'))->toMatchArray(['percent_bp' => 2000, 'days' => [2]])
            ->and($discount->category->code)->toBe('BURGERS')
            ->and(Discount::query()->where('code', 'SERVICE-RECOVERY-5')->sole()->requires_permission->value)->toBe('apply_manager_discount')
            ->and($item->price)->toBe(9710)
            ->and($item->combo_contents)->toBe(['Pepperoni Pizza', 'Classic Beef Burger', 'Large Fries', 'Iced Lemon Tea'])
            ->and($item->modifierGroupLinks->pluck('default_options')->all())->toHaveCount(3)
            ->and(Table::query()->where('name', 'P1')->sole()->only('shape', 'x', 'y'))->toMatchArray(['x' => 96, 'y' => 96])
            ->and(Reason::query()->where('kind', 'refund')->count())->toBe(6);
    });
});

test('the same document again changes nothing, not even the catalogue\'s revision', function () {
    importCatalog(hungryHouse());
    $revision = fn () => CurrentTenant::run(3, fn () => Outlet::query()->sole()->refresh()->catalog_revision);
    $before = $revision();

    $result = admin('POST', 'catalog/import', hungryHouse())->assertOk()->json();

    expect(outcomes($result, 'created'))->each->toBe(0)
        ->and(outcomes($result, 'updated'))->each->toBe(0)
        ->and(outcomes($result, 'missing'))->each->toBe(0)
        ->and(count($result['items']['unchanged']))->toBe(65)
        ->and($revision())->toBe($before);
});

test('a document changing one item updates that item only, and raises the revision once', function () {
    importCatalog(hungryHouse());
    $revision = fn () => CurrentTenant::run(3, fn () => Outlet::query()->sole()->refresh()->catalog_revision);
    $before = $revision();
    $document = hungryHouse();
    $document['items'][0]['price'] = 1990;
    $document['items'][1]['modifier_groups'][0]['defaults'] = [['option' => 'MOD-001-02']];

    $result = importCatalog($document);

    expect($result['items']['updated'])->toBe([$document['items'][0]['code'], $document['items'][1]['code']])
        ->and(count($result['items']['unchanged']))->toBe(63)
        ->and($result['categories']['updated'])->toBe([])
        ->and($revision())->toBe($before + 1);
});

test('records the document leaves out are reported missing, and kept as they are', function () {
    importCatalog(hungryHouse());
    $document = hungryHouse();
    $document['categories'] = array_values(array_filter($document['categories'], fn (array $category) => $category['code'] !== 'MERCH'));
    $document['items'] = array_values(array_filter($document['items'], fn (array $item) => $item['category'] !== 'MERCH'));
    $document['modifier_groups'][0]['options'] = array_slice($document['modifier_groups'][0]['options'], 1);
    $document['reasons'] = ['void' => ['Wrong item entered']];
    $document['outlets'][0]['areas'] = [$document['outlets'][0]['areas'][0]];
    $document['outlets'][0]['availability'] = [];

    $result = importCatalog($document);

    expect($result['categories']['missing'])->toBe(['MERCH'])
        ->and($result['items']['missing'])->toBe(['MER-001', 'MER-002', 'MER-003', 'MER-004'])
        ->and($result['modifier_options']['missing'])->toBe(['MOD-001/MOD-001-01'])
        ->and($result['reasons']['missing'])->toHaveCount(5)
        ->and($result['areas']['missing'])->toBe(['MVM/Outdoor', 'MVM/Private Room'])
        ->and($result['tables']['missing'])->toBe(['MVM/O1', 'MVM/O2', 'MVM/O3', 'MVM/O4', 'MVM/P1', 'MVM/P2'])
        ->and($result['availability']['missing'])->toBe(['MVM/DRK-013', 'MVM/PAS-003']);

    CurrentTenant::run(3, function () {
        expect(Category::query()->where('code', 'MERCH')->sole()->active)->toBeTrue()
            ->and(Item::query()->where('category_id', Category::query()->where('code', 'MERCH')->value('id'))->count())->toBe(4)
            ->and(ModifierOption::query()->where('code', 'MOD-001-01')->sole()->active)->toBeTrue()
            ->and(Area::query()->count())->toBe(3)
            ->and(ItemAvailability::query()->count())->toBe(5);
    });
});

test('a document with any problem is refused whole, each problem at its path', function () {
    $document = hungryHouse();
    $document['items'][2]['category'] = 'SOUPS';
    $document['outlets'][0]['areas'][0]['tables'][0]['x'] = 50;

    assertProblem(admin('POST', 'catalog/import', $document), 422, 'validation_failed')
        ->assertJsonValidationErrors(['items.2.category', 'outlets.0.areas.0.tables.0.x']);

    CurrentTenant::run(3, fn () => expect(Category::query()->count())->toBe(0)
        ->and(ModifierGroup::query()->count())->toBe(0)
        ->and(Table::query()->count())->toBe(0));
});

test('an import is refused for what the server checks beyond the schema', function (Closure $break, string $path) {
    $document = hungryHouse();
    $break($document);

    assertProblem(admin('POST', 'catalog/import', $document), 422, 'validation_failed')
        ->assertJsonValidationErrors([$path]);
})->with([
    'not a section' => [function (array &$document) {
        $document['menus'] = [];
    }, 'menus'],
    'a code twice' => [function (array &$document) {
        $document['items'][1]['code'] = $document['items'][0]['code'];
    }, 'items.1.code'],
    'a lower-case code' => [function (array &$document) {
        $document['categories'][0]['code'] = 'combos';
    }, 'categories.0.code'],
    'an unknown field' => [function (array &$document) {
        $document['items'][0]['colour'] = 'red';
    }, 'items.0'],
    'an option twice in a group' => [function (array &$document) {
        $document['modifier_groups'][0]['options'][1]['code'] = 'MOD-001-01';
    }, 'modifier_groups.0.options.1.code'],
    'max under min' => [function (array &$document) {
        $document['modifier_groups'][2]['max'] = 0;
    }, 'modifier_groups.2.max'],
    'a slot past 4' => [function (array &$document) {
        $document['modifier_groups'][0]['slot'] = 5;
    }, 'modifier_groups.0.slot'],
    'an unknown group' => [function (array &$document) {
        $document['items'][0]['modifier_groups'][0]['group'] = 'MOD-099';
    }, 'items.0.modifier_groups.0.group'],
    'a group twice on an item' => [function (array &$document) {
        $document['items'][0]['modifier_groups'][1]['group'] = $document['items'][0]['modifier_groups'][0]['group'];
    }, 'items.0.modifier_groups.1.group'],
    'a default not in the group' => [function (array &$document) {
        $document['items'][0]['modifier_groups'][0]['defaults'] = [['option' => 'MOD-004-01']];
    }, 'items.0.modifier_groups.0.defaults'],
    'more defaults than the max' => [function (array &$document) {
        $document['items'][0]['modifier_groups'][1]['defaults'] = [['option' => 'MOD-002-01'], ['option' => 'MOD-002-02']];
    }, 'items.0.modifier_groups.1.defaults'],
    'a quantity on an option without one' => [function (array &$document) {
        $document['items'][0]['modifier_groups'][1]['defaults'] = [['option' => 'MOD-002-01', 'quantity' => 2]];
    }, 'items.0.modifier_groups.1.defaults'],
    'a daypart ending as it starts' => [function (array &$document) {
        $document['items'][0]['daypart'] = ['name' => 'Lunch', 'starts' => '12:00', 'ends' => '12:00'];
    }, 'items.0.daypart.ends'],
    'a percentage and an amount' => [function (array &$document) {
        $document['discounts'][0]['amount'] = 500;
    }, 'discounts.0.percent_bp'],
    'a cap on an amount' => [function (array &$document) {
        $document['discounts'][2]['cap'] = 500;
    }, 'discounts.2.cap'],
    'an item discount without a category' => [function (array &$document) {
        unset($document['discounts'][2]['category']);
    }, 'discounts.2.category'],
    'a bill discount with a category' => [function (array &$document) {
        $document['discounts'][0]['category'] = 'BURGERS';
    }, 'discounts.0.category'],
    'an unknown permission' => [function (array &$document) {
        $document['discounts'][4]['requires_permission'] = 'be_nice';
    }, 'discounts.4.requires_permission'],
    'a day twice' => [function (array &$document) {
        $document['discounts'][3]['days'] = [2, 2];
    }, 'discounts.3.days'],
    'an unknown reason kind' => [function (array &$document) {
        $document['reasons']['complaint'] = ['Too cold'];
    }, 'reasons.complaint'],
    'a reason twice' => [function (array &$document) {
        $document['reasons']['void'][1] = 'Wrong item entered';
    }, 'reasons.void.1'],
    'an unknown outlet' => [function (array &$document) {
        $document['outlets'][0]['outlet'] = 'PAV';
    }, 'outlets.0.outlet'],
    'a table name twice in the outlet' => [function (array &$document) {
        $document['outlets'][0]['areas'][1]['tables'][0]['name'] = 'T1';
    }, 'outlets.0.areas.1.tables.0.name'],
    'a table off the board' => [function (array &$document) {
        $document['outlets'][0]['areas'][0]['tables'][0]['x'] = 1584;
    }, 'outlets.0.areas.0.tables.0.x'],
    'a square table turned' => [function (array &$document) {
        $document['outlets'][0]['areas'][0]['tables'][0]['rotation'] = 90;
    }, 'outlets.0.areas.0.tables.0.rotation'],
    'availability of an unknown item' => [function (array &$document) {
        $document['outlets'][0]['availability'][0]['item'] = 'NOPE-1';
    }, 'outlets.0.availability.0.item'],
    'a settings rate past 100 %' => [function (array &$document) {
        $document['outlets'][0]['settings']['tax_bp'] = 10001;
    }, 'outlets.0.settings.tax_bp'],
    'a tender option\'s code twice' => [function (array &$document) {
        $document['tender_options'][1]['code'] = 'visa';
    }, 'tender_options.1.code'],
    'a tender option\'s code in capitals' => [function (array &$document) {
        $document['tender_options'][0]['code'] = 'VISA';
    }, 'tender_options.0.code'],
    'a tender option for DuitNow QR' => [function (array &$document) {
        $document['tender_options'][0]['tender'] = 'duitnow';
    }, 'tender_options.0.tender'],
    'a tender option\'s name past 50 characters' => [function (array &$document) {
        $document['tender_options'][0]['name'] = str_repeat('V', 51);
    }, 'tender_options.0.name'],
    'a tender option\'s tender changed' => [function (array &$document) {
        $document['tender_options'][8]['tender'] = 'card';
    }, 'tender_options.8.tender'],
    'an outlet switching an unknown tender option' => [function (array &$document) {
        $document['outlets'][0]['tender_options'] = [['option' => 'alipay', 'offered' => false]];
    }, 'outlets.0.tender_options.0.option'],
    'an outlet switching a tender option twice' => [function (array &$document) {
        $document['outlets'][0]['tender_options'] = [['option' => 'amex', 'offered' => false], ['option' => 'amex', 'offered' => true]];
    }, 'outlets.0.tender_options.1.option'],
]);

test('a changed tender is refused saying it is fixed', function () {
    $document = hungryHouse();
    $document['tender_options'][8]['tender'] = 'card';

    assertProblem(admin('POST', 'catalog/import', $document), 422, 'validation_failed')
        ->assertJsonPath('errors', ['tender_options.8.tender' => ['maybank_qr is an ewallet option: its tender is fixed.']]);
});

test('tender options are upserted by code in the document\'s order, and those left out are reported and kept', function () {
    $result = importCatalog(['tender_options' => [
        ['code' => 'grabpay', 'tender' => 'ewallet', 'name' => 'GrabPay'],
        ['code' => 'visa', 'tender' => 'card', 'name' => 'VISA', 'active' => false],
        ['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay'],
    ]]);

    expect($result['tender_options'])->toBe([
        'created' => ['unionpay'],
        'updated' => ['grabpay', 'visa'],
        'unchanged' => [],
        'missing' => ['amex', 'boost', 'mastercard', 'maybank_qr', 'mydebit', 'shopeepay', 'tng_ewallet'],
    ]);
    CurrentTenant::run(3, fn () => expect(TenderOption::query()->inTillOrder()->get()->map->only('code', 'name', 'sort', 'active')->all())->toBe([
        // Sort is the place in the document; a tie goes by code.
        ['code' => 'mastercard', 'name' => 'Mastercard', 'sort' => 1, 'active' => true],
        ['code' => 'visa', 'name' => 'VISA', 'sort' => 1, 'active' => false],
        ['code' => 'mydebit', 'name' => 'MyDebit', 'sort' => 2, 'active' => true],
        ['code' => 'unionpay', 'name' => 'UnionPay', 'sort' => 2, 'active' => true],
        ['code' => 'amex', 'name' => 'Amex', 'sort' => 3, 'active' => true],
        ['code' => 'grabpay', 'name' => 'GrabPay', 'sort' => 0, 'active' => true],
        ['code' => 'tng_ewallet', 'name' => "Touch 'n Go eWallet", 'sort' => 4, 'active' => true],
        ['code' => 'boost', 'name' => 'Boost', 'sort' => 6, 'active' => true],
        ['code' => 'shopeepay', 'name' => 'ShopeePay', 'sort' => 7, 'active' => true],
        ['code' => 'maybank_qr', 'name' => 'Maybank QR', 'sort' => 8, 'active' => true],
    ]));
});

test('an outlet\'s tender option switches are set as listed, keyed OUTLET/code, and an option switched off and left out stays off', function () {
    $switches = fn (array $list) => importCatalog(['outlets' => [['outlet' => 'MVM', 'tender_options' => $list]]])['outlet_tender_options'];

    expect($switches([['option' => 'amex', 'offered' => false], ['option' => 'boost', 'offered' => false], ['option' => 'visa', 'offered' => true]]))->toBe([
        'created' => ['MVM/amex', 'MVM/boost'],
        'updated' => [],
        'unchanged' => ['MVM/visa'],
        'missing' => [],
    ])
        ->and($switches([['option' => 'amex', 'offered' => true]]))->toBe([
            'created' => [],
            'updated' => ['MVM/amex'],
            'unchanged' => [],
            'missing' => ['MVM/boost'],
        ])
        ->and(CurrentTenant::run(3, fn () => array_keys(TenderOptionOutlet::offAt($this->outlet->id))))
        ->toBe([CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'boost')->value('id'))]);
});

test('an outlet switches a tender option the same document adds', function () {
    $result = importCatalog([
        'tender_options' => [['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay']],
        'outlets' => [['outlet' => 'MVM', 'tender_options' => [['option' => 'unionpay', 'offered' => false]]]],
    ]);

    expect($result['outlet_tender_options']['created'])->toBe(['MVM/unionpay']);
});

test('references resolve against the Tenant\'s records as well as the document', function () {
    importCatalog(hungryHouse());

    $result = admin('POST', 'catalog/import', ['items' => [
        ['code' => 'BUR-009', 'category' => 'BURGERS', 'name' => 'Rendang Burger', 'price' => 2190, 'modifier_groups' => [
            ['group' => 'MOD-018', 'defaults' => [['option' => 'MOD-018-03']]],
        ]],
    ]])->assertOk()->json();

    expect(array_keys($result))->toBe(['items'])
        ->and($result['items']['created'])->toBe(['BUR-009'])
        ->and($result['items']['missing'])->toHaveCount(65);
});

test('each Tenant imports into its own catalogue, with its own outlets', function () {
    importCatalog(hungryHouse());
    outlet(4, ['code' => 'KL1', 'name' => 'Kopi Lane Bangsar']);
    $document = hungryHouse();

    assertProblem(admin('POST', 'catalog/import', $document, 4), 422, 'validation_failed')
        ->assertJsonValidationErrors(['outlets.0.outlet']);

    unset($document['outlets']);
    $result = admin('POST', 'catalog/import', $document, 4)->assertOk()->json();

    expect(outcomes($result, 'created')['items'])->toBe(65)
        ->and(CurrentTenant::run(3, fn () => Item::query()->count()))->toBe(65)
        ->and(CurrentTenant::run(4, fn () => Item::query()->count()))->toBe(65)
        ->and(Item::query()->withoutGlobalScope('tenant')->count())->toBe(130);
});

test('the import takes an Idempotency-Key, as every admin POST', function () {
    assertProblem(admin('POST', 'catalog/import', hungryHouse(), headers: ['Idempotency-Key' => '']), 400, 'invalid_request');
});

test('the JSON Schema has the import\'s sections, reason kinds, channels and settings', function () {
    $schema = json_decode((string) file_get_contents(resource_path('contracts/catalog-import.schema.json')), true);
    $outlet = $schema['properties']['outlets']['items']['properties'];

    expect(array_keys($schema['properties']))->toBe(['$schema', ...CatalogImport::SECTIONS])
        ->and(array_keys($schema['properties']['reasons']['properties']))->toBe(array_column(ReasonKind::cases(), 'value'))
        ->and($schema['properties']['tender_options']['items']['properties']['tender']['enum'])->toBe(array_column(Tender::withProviders(), 'value'))
        ->and(array_keys($schema['properties']['tender_options']['items']['properties']))->toBe(['code', 'tender', 'name', 'active'])
        ->and(array_keys($outlet['tender_options']['items']['properties']))->toBe(['option', 'offered'])
        ->and(array_keys($outlet['availability']['items']['properties']))->toBe(['item', ...Channel::values()])
        ->and(array_keys($outlet['settings']['properties']))->toBe((new OutletSettings)->getFillable())
        ->and($outlet['settings']['properties']['customer_display_theme']['enum'])->toBe(array_column(CustomerDisplayTheme::cases(), 'value'));
});

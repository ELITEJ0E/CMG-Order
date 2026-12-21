<?php

use App\Domain\Bill\Charges;
use App\Domain\Menu\ModifierGroup;
use App\Domain\Menu\ModifierOption;
use App\Domain\Menu\ModifierSelection;
use App\Domain\Menu\ModifierViolationCode;
use App\Domain\Menu\SelectedOption;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Models\OutletSettings;
use App\Models\TenderOption;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * GET /catalog: the one document a device syncs, for its own outlet, with a version that changes exactly when its
 * content does.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    [, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet, ['code' => 'HH-0142', 'name' => 'Aisyah Rahman', 'short_name' => 'Aisyah R.']);
    importCatalog(hungryHouse());
});

/** The catalogue's item, group or option with the code. */
function byCode(TestResponse $response, string $list, string $code): array
{
    return collect($response->json($list))->firstWhere('code', $code);
}

test('the catalogue holds the outlet\'s whole menu, floor, settings and staff, in order', function () {
    $response = terminal('GET', 'catalog', $this->token)->assertOk();

    expect($response->json('version'))->toMatch('/^[0-9a-f]{64}$/')
        ->and($response->headers->get('ETag'))->toBe('"'.$response->json('version').'"')
        ->and(array_keys($response->json()))->toBe(['version', 'outlet', 'settings', 'categories', 'items', 'modifier_groups', 'discounts', 'reasons', 'tender_options', 'floor_version', 'areas', 'staff'])
        ->and($response->json('outlet'))->toBe(['id' => $this->outlet->id, 'code' => 'MVM', 'name' => 'Mid Valley Megamall', 'timezone' => 'Asia/Kuala_Lumpur'])
        ->and($response->json('categories.*.code'))->toBe(['COMBOS', 'BURGERS', 'PIZZA', 'GRILL', 'BREAKFAST', 'SIDES', 'COFFEE', 'COLD', 'DESSERTS', 'ADDONS', 'MERCH'])
        ->and($response->json('categories.0'))->toMatchArray(['name' => 'Combo Meals', 'group' => 'Core menu'])
        ->and($response->json('items'))->toHaveCount(65)
        ->and($response->json('items.0.code'))->toBe('COM-001')
        ->and($response->json('modifier_groups'))->toHaveCount(23)
        ->and($response->json('discounts.*.code'))->toBe(['SENIOR-10', 'MALL-TENANT-15', 'STUDENT-COMBO-5', 'BURGER-TUESDAY-20', 'SERVICE-RECOVERY-5'])
        ->and($response->json('reasons'))->toHaveCount(37)
        ->and($response->json('tender_options.*.code'))->toBe(['visa', 'mastercard', 'mydebit', 'amex', 'tng_ewallet', 'grabpay', 'boost', 'shopeepay', 'maybank_qr'])
        ->and(array_keys($response->json('tender_options.0')))->toBe(['id', 'code', 'tender', 'name'])
        ->and($response->json('tender_options.4'))->toMatchArray(['code' => 'tng_ewallet', 'tender' => 'ewallet', 'name' => "Touch 'n Go eWallet"])
        ->and($response->json('areas.*.name'))->toBe(['Main Hall', 'Outdoor', 'Private Room'])
        ->and($response->json('floor_version'))->toBe(hash('sha256', json_encode($response->json('areas'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
        ->and($response->json('areas.0.tables.*.name'))->toBe(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T10', 'T11', 'T12'])
        ->and($response->json('staff.*.code'))->toBe(['HH-0142'])
        ->and($response->json('staff.0'))->toBe(terminal('GET', 'staff', $this->token)->json('data.0'));

    expect(byCode($response, 'items', 'BRK-001'))->toMatchArray([
        'name' => 'Big Breakfast Set',
        'daypart' => ['name' => 'Breakfast', 'starts' => '07:00', 'ends' => '11:00'],
        'badge' => null,
        'availability' => ['pos' => true, 'kiosk' => true, 'mini_program' => true, 'mobile_app' => true],
    ])
        ->and(byCode($response, 'items', 'PAS-003')['availability'])->toBe(['pos' => false, 'kiosk' => false, 'mini_program' => false, 'mobile_app' => false])
        ->and(byCode($response, 'items', 'DRK-013'))->toMatchArray(['badge' => 'limited_edition', 'availability' => ['pos' => true, 'kiosk' => false, 'mini_program' => true, 'mobile_app' => true]])
        ->and($response->json('areas.0.tables.9'))->toMatchArray(['name' => 'T10', 'seats' => 6, 'shape' => 'long', 'x' => 840, 'y' => 48, 'rotation' => 0])
        ->and($response->json('settings'))->toMatchArray(['service_charge_bp' => 1000, 'tax_bp' => 600, 'cash_rounding' => true, 'customer_display_theme' => 'hungry_house', 'order_number_prefix' => 'T']);
});

test('an item\'s groups say which are required and which options the popup opens with', function () {
    $response = terminal('GET', 'catalog', $this->token)->assertOk();
    $option = fn (string $group, string $name): string => collect(byCode($response, 'modifier_groups', $group)['options'])->firstWhere('name', $name)['id'];
    $group = fn (string $code): string => byCode($response, 'modifier_groups', $code)['id'];

    expect(byCode($response, 'items', 'COM-005')['modifier_groups'])->toBe([
        ['modifier_group_id' => $group('MOD-021'), 'required' => true, 'defaults' => [
            ['option_id' => $option('MOD-021', 'Coca-Cola'), 'quantity' => 2],
            ['option_id' => $option('MOD-021', 'Iced Lemon Tea'), 'quantity' => 2],
        ]],
        ['modifier_group_id' => $group('MOD-008'), 'required' => false, 'defaults' => []],
        ['modifier_group_id' => $group('MOD-015'), 'required' => false, 'defaults' => []],
    ])
        // Its own default where it names one; the group's otherwise.
        ->and(byCode($response, 'items', 'COM-002')['modifier_groups'][1]['defaults'])->toBe([['option_id' => $option('MOD-004', 'Iced Lemon Tea'), 'quantity' => 1]])
        ->and(byCode($response, 'items', 'BUR-001')['modifier_groups'])->each->toMatchArray(['required' => false])
        ->and(byCode($response, 'items', 'COM-004')['modifier_groups'][0])->toBe(['modifier_group_id' => $group('MOD-022'), 'required' => true, 'defaults' => [['option_id' => $option('MOD-022', 'Soup of the Day'), 'quantity' => 1]]])
        ->and(byCode($response, 'modifier_groups', 'MOD-015'))->toMatchArray(['takeaway_only' => true]);
});

test('the catalogue\'s modifier groups are B2\'s, and every item\'s defaults are a valid selection', function () {
    $response = terminal('GET', 'catalog', $this->token)->assertOk();
    $groups = collect($response->json('modifier_groups'))->keyBy('id');

    foreach ($response->json('items') as $item) {
        $domainGroups = array_map(fn (array $link): ModifierGroup => new ModifierGroup(
            $link['modifier_group_id'],
            $groups[$link['modifier_group_id']]['min'],
            $groups[$link['modifier_group_id']]['max'],
            $link['required'],
            array_map(fn (array $option): ModifierOption => new ModifierOption($option['id'], Money::sen($option['price']), $option['takes_quantity']), $groups[$link['modifier_group_id']]['options']),
        ), $item['modifier_groups']);
        $defaults = new ModifierSelection(array_merge(...array_map(
            fn (array $link): array => array_map(fn (array $default): SelectedOption => new SelectedOption($link['modifier_group_id'], $default['option_id'], $default['quantity']), $link['defaults']),
            $item['modifier_groups'] ?: [['modifier_group_id' => '', 'defaults' => []]],
        )));

        expect($defaults->validate($domainGroups))->toBe([], "{$item['code']}'s defaults");
    }

    $feast = byCode($response, 'items', 'COM-005');
    $drinks = $groups[$feast['modifier_groups'][0]['modifier_group_id']];
    $five = new ModifierSelection([new SelectedOption($drinks['id'], $drinks['options'][0]['id'], 5)]);
    $group = new ModifierGroup($drinks['id'], $drinks['min'], $drinks['max'], true, array_map(
        fn (array $option): ModifierOption => new ModifierOption($option['id'], Money::sen($option['price']), $option['takes_quantity']),
        $drinks['options'],
    ));

    expect(array_map(fn ($violation) => $violation->code, $five->validate([$group])))->toBe([ModifierViolationCode::OverMax]);
});

test('the outlet\'s settings are B2\'s Charges: 10 % service charge on dine-in, 6 % SST on all', function () {
    $charges = CurrentTenant::run(3, fn () => OutletSettings::of($this->outlet)->charges());

    expect($charges)->toEqual(new Charges(Rate::basisPoints(1000), false, Rate::basisPoints(600), true));
});

test('a device with its version gets 304, with no body', function () {
    $first = terminal('GET', 'catalog', $this->token)->assertOk();

    terminal('GET', 'catalog', $this->token, headers: ['If-None-Match' => $first->headers->get('ETag')])
        ->assertStatus(304)
        ->assertContent('');
    terminal('GET', 'catalog', $this->token, headers: ['If-None-Match' => '"stale"'])->assertOk();

    expect($first->headers->get('Cache-Control'))->toContain('private')->toContain('no-cache');
});

test('the version changes with every write a device sees, and comes back with the content', function () {
    $version = fn (): string => terminal('GET', 'catalog', $this->token)->json('version');
    $original = $version();
    $item = byCode(terminal('GET', 'catalog', $this->token), 'items', 'BUR-001');

    expect($version())->toBe($original);

    admin('PATCH', "items/{$item['id']}", ['price' => 1800])->assertOk();
    $changed = $version();
    expect($changed)->not->toBe($original);

    admin('PATCH', "items/{$item['id']}", ['price' => $item['price']])->assertOk();
    expect($version())->toBe($original);

    foreach ([
        fn () => admin('PATCH', "outlets/{$this->outlet->id}/settings", ['receipt_footer' => 'Thank you!']),
        fn () => admin('PATCH', "outlets/{$this->outlet->id}/availability/{$item['id']}", ['kiosk' => false]),
        fn () => admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Spilled']),
        fn () => admin('POST', 'tender-options', ['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay']),
        fn () => admin('PATCH', 'tender-options/'.byCode(terminal('GET', 'catalog', $this->token), 'tender_options', 'visa')['id'], ['name' => 'VISA']),
        fn () => admin('PATCH', "outlets/{$this->outlet->id}/tender-options/".byCode(terminal('GET', 'catalog', $this->token), 'tender_options', 'amex')['id'], ['offered' => false]),
        fn () => admin('PUT', "staff/{$this->aisyah->id}/pin", ['pin' => '271828']),
    ] as $write) {
        $before = $version();
        $write()->assertSuccessful();
        expect($version())->not->toBe($before);
    }
});

test('writes the outlet\'s devices do not see leave its version alone', function () {
    $before = terminal('GET', 'catalog', $this->token)->json('version');
    $klcc = outlet(3, ['code' => 'KLCC', 'name' => 'Suria KLCC']);
    $kopiLane = outlet(4);

    admin('PATCH', "outlets/{$klcc->id}/settings", ['service_charge_bp' => 500])->assertOk();
    admin('POST', "outlets/{$klcc->id}/areas", ['name' => 'Terrace'])->assertCreated();
    admin('POST', 'categories', ['code' => 'SOUPS', 'name' => 'Soups'], 4)->assertCreated();
    admin('PATCH', "outlets/{$kopiLane->id}/settings", ['tax_bp' => 800], 4)->assertOk();
    $amex = CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'amex')->value('id'));
    admin('PATCH', "outlets/{$klcc->id}/tender-options/{$amex}", ['offered' => false])->assertOk();
    admin('POST', 'tender-options', ['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay'], 4)->assertCreated();
    terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '000000', 'new_pin' => '271828']);

    expect(terminal('GET', 'catalog', $this->token)->json('version'))->toBe($before);
});

test('the catalogue is built once per change: a write behind the models\' backs shows only with the next revision', function () {
    $before = terminal('GET', 'catalog', $this->token)->assertOk();
    DB::table('items')->where('code', 'BUR-001')->update(['name' => 'Quietly renamed']);

    expect(byCode(terminal('GET', 'catalog', $this->token), 'items', 'BUR-001')['name'])->toBe('Classic Beef Burger');

    DB::table('outlets')->where('id', $this->outlet->id)->increment('catalog_revision');

    expect(byCode(terminal('GET', 'catalog', $this->token), 'items', 'BUR-001')['name'])->toBe('Quietly renamed')
        ->and(terminal('GET', 'catalog', $this->token)->json('version'))->not->toBe($before->json('version'));
});

test('each outlet\'s catalogue has its own floor, settings, availability and staff, and the Tenant\'s menu', function () {
    $klcc = outlet(3, ['code' => 'KLCC', 'name' => 'Suria KLCC']);
    [, $klccToken] = pairedDevice(counter($klcc));
    staffMember($klcc, ['code' => 'HH-0200', 'name' => 'Zul Hakim', 'short_name' => 'Zul H.']);
    admin('POST', "outlets/{$klcc->id}/areas", ['name' => 'Terrace'])->assertCreated();
    admin('PATCH', "outlets/{$klcc->id}/settings", ['service_charge_bp' => 0])->assertOk();

    $mvm = terminal('GET', 'catalog', $this->token)->assertOk();
    $other = terminal('GET', 'catalog', $klccToken)->assertOk();

    expect($other->json('outlet.code'))->toBe('KLCC')
        ->and($other->json('areas.*.name'))->toBe(['Terrace'])
        ->and($other->json('areas.0.tables'))->toBe([])
        ->and($other->json('settings'))->toMatchArray(['service_charge_bp' => 0, 'tax_bp' => 600, 'customer_display_theme' => 'beely'])
        ->and($other->json('staff.*.code'))->toBe(['HH-0200'])
        ->and(byCode($other, 'items', 'PAS-003')['availability']['pos'])->toBeTrue()
        ->and($other->json('items'))->toBe(collect($mvm->json('items'))->map(fn (array $item) => [...$item, 'availability' => ['pos' => true, 'kiosk' => true, 'mini_program' => true, 'mobile_app' => true]])->all())
        ->and($mvm->json('areas.*.name'))->toBe(['Main Hall', 'Outdoor', 'Private Room']);
});

test('tender options are the Tenant\'s, less those deactivated and those the outlet switched off', function () {
    $klcc = outlet(3, ['code' => 'KLCC', 'name' => 'Suria KLCC']);
    [, $klccToken] = pairedDevice(counter($klcc));
    $ids = CurrentTenant::run(3, fn () => TenderOption::query()->pluck('id', 'code'));
    $mvmVersion = terminal('GET', 'catalog', $this->token)->json('version');
    $klccVersion = terminal('GET', 'catalog', $klccToken)->json('version');

    admin('PATCH', "outlets/{$this->outlet->id}/tender-options/{$ids['boost']}", ['offered' => false])->assertOk();

    expect(terminal('GET', 'catalog', $this->token)->json('tender_options.*.code'))->toBe(['visa', 'mastercard', 'mydebit', 'amex', 'tng_ewallet', 'grabpay', 'shopeepay', 'maybank_qr'])
        ->and(terminal('GET', 'catalog', $klccToken)->json('version'))->toBe($klccVersion);

    admin('DELETE', "tender-options/{$ids['amex']}")->assertOk();

    expect(terminal('GET', 'catalog', $this->token)->json('tender_options.*.code'))->toBe(['visa', 'mastercard', 'mydebit', 'tng_ewallet', 'grabpay', 'shopeepay', 'maybank_qr'])
        ->and(terminal('GET', 'catalog', $klccToken)->json('tender_options.*.code'))->toBe(['visa', 'mastercard', 'mydebit', 'tng_ewallet', 'grabpay', 'boost', 'shopeepay', 'maybank_qr'])
        ->and(terminal('GET', 'catalog', $klccToken)->json('version'))->not->toBe($klccVersion);

    admin('PATCH', "outlets/{$this->outlet->id}/tender-options/{$ids['boost']}", ['offered' => true])->assertOk();
    admin('PATCH', "tender-options/{$ids['amex']}", ['active' => true])->assertOk();

    expect(terminal('GET', 'catalog', $this->token)->json('version'))->toBe($mvmVersion);
});

test('deactivated records are left out, with what they hide', function () {
    $catalog = terminal('GET', 'catalog', $this->token);
    $burgers = collect($catalog->json('categories'))->firstWhere('code', 'BURGERS')['id'];
    $sauces = byCode($catalog, 'modifier_groups', 'MOD-008');
    $sides = byCode($catalog, 'modifier_groups', 'MOD-003');
    $regularFries = collect($sides['options'])->firstWhere('name', 'Regular Fries')['id'];
    $mainHall = $catalog->json('areas.0.id');
    $t1 = $catalog->json('areas.1.tables.0.id');
    $reason = $catalog->json('reasons.0.id');

    admin('DELETE', "categories/{$burgers}")->assertOk();
    admin('DELETE', "modifier-groups/{$sauces['id']}")->assertOk();
    admin('DELETE', "modifier-groups/{$sides['id']}/options/{$regularFries}")->assertOk();
    admin('DELETE', "outlets/{$this->outlet->id}/areas/{$mainHall}")->assertOk();
    admin('DELETE', "outlets/{$this->outlet->id}/tables/{$t1}")->assertOk();
    admin('DELETE', "reasons/{$reason}")->assertOk();
    admin('DELETE', "staff/{$this->aisyah->id}")->assertOk();

    $after = terminal('GET', 'catalog', $this->token)->assertOk();
    $com001 = byCode($after, 'items', 'COM-001');

    expect($after->json('categories.*.code'))->not->toContain('BURGERS')
        ->and($after->json('items'))->toHaveCount(60)
        ->and($after->json('items.*.code'))->not->toContain('BUR-001')
        ->and($after->json('discounts.*.code'))->not->toContain('BURGER-TUESDAY-20')
        ->and($after->json('modifier_groups.*.code'))->not->toContain('MOD-008')
        ->and(collect($com001['modifier_groups'])->pluck('modifier_group_id'))->not->toContain($sauces['id'])
        ->and(collect(byCode($after, 'modifier_groups', 'MOD-003')['options'])->pluck('id'))->not->toContain($regularFries)
        // Its own default is gone, so the popup opens with nothing chosen there.
        ->and($com001['modifier_groups'][0]['defaults'])->toBe([])
        ->and($after->json('areas.*.name'))->toBe(['Outdoor', 'Private Room'])
        ->and($after->json('areas.0.tables.*.name'))->toBe(['O2', 'O3', 'O4'])
        ->and($after->json('reasons.*.id'))->not->toContain($reason)
        ->and($after->json('staff'))->toBe([]);
});

test('the catalogue needs a device token', function () {
    assertProblem(terminal('GET', 'catalog', null), 401, 'invalid_device_token');
});

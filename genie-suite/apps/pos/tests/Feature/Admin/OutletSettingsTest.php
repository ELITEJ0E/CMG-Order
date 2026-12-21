<?php

use App\Domain\Bill\Charges;
use App\Domain\Money\Rate;
use App\Models\OutletSettings;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's per-outlet records: its settings (B2's Charges among them), and which items it sells now on each
 * channel.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
});

test('an outlet has the prototype\'s settings until the Back Office changes them', function () {
    admin('GET', "outlets/{$this->outlet->id}/settings")->assertOk()->assertExactJson([
        'outlet_id' => $this->outlet->id,
        'service_charge_bp' => 1000,
        'service_charge_on_takeaway' => false,
        'tax_bp' => 600,
        'tax_on_takeaway' => true,
        'cash_rounding' => true,
        'company_name' => null,
        'sst_registration_no' => null,
        'receipt_header' => null,
        'receipt_footer' => null,
        'customer_display_theme' => 'beely',
        'order_number_prefix' => 'T',
        'updated_at' => null,
    ]);

    admin('PATCH', "outlets/{$this->outlet->id}/settings", ['service_charge_bp' => 0, 'tax_on_takeaway' => false, 'company_name' => 'Hungry House Sdn Bhd', 'customer_display_theme' => 'hungry_house'])
        ->assertOk()
        ->assertJson(['service_charge_bp' => 0, 'tax_bp' => 600, 'tax_on_takeaway' => false, 'company_name' => 'Hungry House Sdn Bhd', 'customer_display_theme' => 'hungry_house']);
    admin('PATCH', "outlets/{$this->outlet->id}/settings", ['tax_bp' => 800])->assertOk()->assertJson(['service_charge_bp' => 0, 'tax_bp' => 800]);

    expect(CurrentTenant::run(3, fn () => OutletSettings::of($this->outlet)->charges()))
        ->toEqual(new Charges(Rate::basisPoints(0), false, Rate::basisPoints(800), false));
});

test('settings are refused out of range', function (array $body, string $field) {
    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/settings", $body), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'over 100 %' => [['service_charge_bp' => 10001], 'service_charge_bp'],
    'a percentage' => [['tax_bp' => 6.5], 'tax_bp'],
    'an unknown theme' => [['customer_display_theme' => 'dark'], 'customer_display_theme'],
    'a lower-case prefix' => [['order_number_prefix' => 't'], 'order_number_prefix'],
    'a long prefix' => [['order_number_prefix' => 'TAKEA'], 'order_number_prefix'],
]);

test('the Back Office switches an item off and on at an outlet, channel by channel', function () {
    $category = admin('POST', 'categories', ['code' => 'PIZZA', 'name' => 'Pizza'])->json('id');
    $item = admin('POST', 'items', ['code' => 'PAS-003', 'category_id' => $category, 'name' => 'Aglio Olio', 'price' => 2290])->json('id');
    $other = admin('POST', 'items', ['code' => 'PAS-004', 'category_id' => $category, 'name' => 'Carbonara', 'price' => 2490])->json('id');
    $klcc = outlet(3, ['code' => 'KLCC']);
    $everywhere = ['pos' => true, 'kiosk' => true, 'mini_program' => true, 'mobile_app' => true];

    admin('PATCH', "outlets/{$this->outlet->id}/availability/{$item}", ['kiosk' => false, 'mobile_app' => false])
        ->assertOk()
        ->assertExactJson(['item_id' => $item, ...$everywhere, 'kiosk' => false, 'mobile_app' => false]);
    admin('PATCH', "outlets/{$this->outlet->id}/availability/{$item}", ['kiosk' => true])->assertOk()->assertJson(['kiosk' => true, 'mobile_app' => false]);

    admin('GET', "outlets/{$this->outlet->id}/availability")->assertOk()->assertExactJson(['data' => [
        ['item_id' => $item, ...$everywhere, 'mobile_app' => false],
        ['item_id' => $other, ...$everywhere],
    ]]);
    admin('GET', "outlets/{$klcc->id}/availability")->assertOk()->assertJsonPath('data.0', ['item_id' => $item, ...$everywhere]);
    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/availability/{$item}", ['pos' => 'maybe']), 422, 'validation_failed')->assertJsonValidationErrors('pos');
});

test('a Tenant never sees or changes another Tenant\'s settings or availability', function () {
    $theirs = outlet(4);
    $category = admin('POST', 'categories', ['code' => 'PIZZA', 'name' => 'Pizza'], 4)->json('id');
    $theirItem = admin('POST', 'items', ['code' => 'PAS-003', 'category_id' => $category, 'name' => 'Aglio Olio', 'price' => 2290], 4)->json('id');

    assertProblem(admin('GET', "outlets/{$theirs->id}/settings"), 404, 'not_found');
    assertProblem(admin('PATCH', "outlets/{$theirs->id}/settings", ['tax_bp' => 0]), 404, 'not_found');
    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/availability/{$theirItem}", ['pos' => false]), 404, 'not_found');
});

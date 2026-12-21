<?php

use App\Models\Supplier;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;

/*
 * The admin API's suppliers (B14a): the legal entities a Tenant's outlets sell as, a Tenant's own, never another's.
 * The MyInvois client secret is written, never answered.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

/** @return array<string, mixed> */
function supplierBody(array $overrides = []): array
{
    return [
        'name' => 'Hungry House Sdn. Bhd.',
        'tin' => 'C21638015020',
        'id_type' => 'BRN',
        'id_value' => '201901234567',
        'sst_no' => 'W10-1808-32000123',
        'msic_code' => '56101',
        'business_activity' => 'Restaurants',
        'address' => ['line1' => 'Lot F-123', 'line2' => null, 'line3' => null, 'postcode' => '59200', 'city' => 'Kuala Lumpur', 'state_code' => '14', 'country_code' => 'MYS'],
        'phone' => '+60322823456',
        'email' => 'accounts@hungryhouse.test',
        ...$overrides,
    ];
}

test('the Back Office creates, lists, shows and changes its suppliers', function () {
    $response = admin('POST', 'suppliers', supplierBody(['client_id' => 'hh-own', 'client_secret' => 's3cret']))
        ->assertCreated()
        ->assertJson(['name' => 'Hungry House Sdn. Bhd.', 'tin' => 'C21638015020', 'einvoicing' => false, 'client_id' => 'hh-own', 'has_client_secret' => true, 'outlet_ids' => []])
        ->assertJsonMissingPath('client_secret');
    $id = $response->json('id');

    expect(DB::table('suppliers')->value('client_secret'))->not->toContain('s3cret')
        ->and(CurrentTenant::run(3, fn () => Supplier::query()->sole()->client_secret))->toBe('s3cret');

    admin('GET', 'suppliers')->assertOk()->assertJsonPath('data.*.id', [$id])->assertJsonMissingPath('data.0.client_secret');
    admin('PATCH', "suppliers/{$id}", ['einvoicing' => true, 'client_secret' => null])->assertOk()
        ->assertJson(['einvoicing' => true, 'has_client_secret' => false]);
    admin('GET', "suppliers/{$id}")->assertOk()->assertJsonPath('einvoicing', true);
});

test('e-invoicing starts on the day it is turned on, unless the Back Office gives the date (B14c)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 23:30:00', 'Asia/Kuala_Lumpur'));
    $off = admin('POST', 'suppliers', supplierBody())->assertCreated()->assertJsonPath('einvoicing_from', null)->json('id');
    // Turned on at 23:30 in Malaysia: that day, not UTC's.
    admin('PATCH', "suppliers/{$off}", ['einvoicing' => true])->assertOk()->assertJsonPath('einvoicing_from', '2026-12-10');

    admin('POST', 'suppliers', supplierBody(['tin' => 'C21638015021', 'einvoicing' => true, 'einvoicing_from' => '2026-11-01']))->assertCreated()
        ->assertJsonPath('einvoicing_from', '2026-11-01');
    assertProblem(admin('PATCH', "suppliers/{$off}", ['einvoicing_from' => '01/11/2026']), 422, 'validation_failed')->assertJsonValidationErrors('einvoicing_from');
});

test('a supplier is refused with a TIN, MSIC code, phone or address LHDN would not take, or a TIN used', function (array $body, string $field) {
    admin('POST', 'suppliers', supplierBody(['tin' => 'C10000000010']))->assertCreated();

    assertProblem(admin('POST', 'suppliers', supplierBody($body)), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'a TIN in lower case' => [['tin' => 'c21638015020'], 'tin'],
    'a TIN used' => [['tin' => 'C10000000010'], 'tin'],
    'an MSIC code of four digits' => [['msic_code' => '5610'], 'msic_code'],
    'a phone not E.164' => [['phone' => '03-2282 3456'], 'phone'],
    'a state code of letters' => [['address' => ['line1' => 'Lot F-123', 'line2' => null, 'line3' => null, 'postcode' => '59200', 'city' => 'KL', 'state_code' => 'KL', 'country_code' => 'MYS']], 'address.state_code'],
    'an unknown id type' => [['id_type' => 'SSM'], 'id_type'],
]);

test('another Tenant\'s supplier is not found, and it may use the same TIN', function () {
    $other = supplier([], ['tenant_id' => 4]);
    expect(CurrentTenant::run(4, fn () => Supplier::query()->count()))->toBe(1);

    assertProblem(admin('GET', "suppliers/{$other->id}"), 404, 'not_found');
    admin('POST', 'suppliers', supplierBody())->assertCreated();
});

test('a supplier in use is not deleted; one unused is', function () {
    $outlet = outlet();
    $used = supplier($outlet);
    assertProblem(admin('DELETE', "suppliers/{$used->id}"), 409, 'supplier_in_use');

    CurrentTenant::run(3, fn () => $outlet->forceFill(['supplier_id' => null])->save());
    admin('DELETE', "suppliers/{$used->id}")->assertNoContent();
    expect(DB::table('suppliers')->count())->toBe(0);
});

test('an outlet is pointed at a supplier, and away from it', function () {
    $outlet = outlet();
    $supplier = supplier([]);

    admin('PATCH', "outlets/{$outlet->id}", ['supplier_id' => $supplier->id])->assertOk()->assertJsonPath('supplier_id', $supplier->id);
    admin('GET', "suppliers/{$supplier->id}")->assertJsonPath('outlet_ids', [$outlet->id]);
    admin('PATCH', "outlets/{$outlet->id}", ['supplier_id' => null])->assertOk()->assertJsonPath('supplier_id', null);

    $theirs = supplier([], ['tenant_id' => 4, 'tin' => 'C10000000010']);
    assertProblem(admin('PATCH', "outlets/{$outlet->id}", ['supplier_id' => $theirs->id]), 422, 'validation_failed')->assertJsonValidationErrors('supplier_id');
});

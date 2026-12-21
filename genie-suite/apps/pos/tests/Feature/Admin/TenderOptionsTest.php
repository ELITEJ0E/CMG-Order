<?php

use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's tender options (B4b): the card types and e-wallet providers a till offers, one list per Tenant, each
 * switched off or on per outlet. A Tenant's first outlet brings it the defaults.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

const DEFAULT_TENDER_OPTIONS = ['visa', 'mastercard', 'mydebit', 'amex', 'tng_ewallet', 'grabpay', 'boost', 'shopeepay', 'maybank_qr'];

test('the Back Office adds options at the end of their tender, and lists them cards first, by tender', function () {
    admin('POST', 'tender-options', ['code' => 'visa', 'tender' => 'card', 'name' => 'Visa'])->assertCreated()
        ->assertJson(['code' => 'visa', 'tender' => 'card', 'name' => 'Visa', 'sort' => 0, 'active' => true]);
    admin('POST', 'tender-options', ['code' => 'grabpay', 'tender' => 'ewallet', 'name' => 'GrabPay', 'sort' => 5])->assertCreated()->assertJsonPath('sort', 5);
    admin('POST', 'tender-options', ['code' => 'mastercard', 'tender' => 'card', 'name' => 'Mastercard'])->assertCreated()->assertJsonPath('sort', 1);
    admin('POST', 'tender-options', ['code' => 'tng_ewallet', 'tender' => 'ewallet', 'name' => "Touch 'n Go eWallet", 'sort' => 0])->assertCreated();
    admin('POST', 'tender-options', ['code' => 'boost', 'tender' => 'ewallet', 'name' => 'Boost'])->assertCreated()->assertJsonPath('sort', 6);
    assertProblem(admin('POST', 'tender-options', ['code' => 'shopeepay', 'tender' => 'ewallet', 'name' => 'ShopeePay', 'sort' => -1]), 422, 'validation_failed')->assertJsonValidationErrors('sort');

    admin('GET', 'tender-options')->assertOk()->assertJsonPath('data.*.code', ['visa', 'mastercard', 'tng_ewallet', 'grabpay', 'boost']);
    admin('GET', 'tender-options?tender=ewallet')->assertOk()->assertJsonPath('data.*.code', ['tng_ewallet', 'grabpay', 'boost']);
    assertProblem(admin('GET', 'tender-options?tender=cash'), 422, 'validation_failed')->assertJsonValidationErrors('tender');
});

test('a code is used once in the Tenant, across both tenders, and may be used again by another Tenant', function () {
    admin('POST', 'tender-options', ['code' => 'boost', 'tender' => 'ewallet', 'name' => 'Boost'])->assertCreated();

    assertProblem(admin('POST', 'tender-options', ['code' => 'boost', 'tender' => 'card', 'name' => 'Boost card']), 422, 'validation_failed')
        ->assertJsonValidationErrors('code');
    admin('POST', 'tender-options', ['code' => 'boost', 'tender' => 'ewallet', 'name' => 'Boost'], 4)->assertCreated();
});

test('an option is refused with a bad code, a tender without providers or a long name', function (array $body, string $field) {
    assertProblem(admin('POST', 'tender-options', [...['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay'], ...$body]), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'a code in capitals' => [['code' => 'UnionPay'], 'code'],
    'a code with a hyphen' => [['code' => 'union-pay'], 'code'],
    'a code starting with an underscore' => [['code' => '_unionpay'], 'code'],
    'a code past 30 characters' => [['code' => str_repeat('u', 31)], 'code'],
    'no code' => [['code' => null], 'code'],
    'cash' => [['tender' => 'cash'], 'tender'],
    'DuitNow QR' => [['tender' => 'duitnow'], 'tender'],
    'no name' => [['name' => null], 'name'],
    'a name past 50 characters' => [['name' => str_repeat('U', 51)], 'name'],
]);

test('an option\'s code and tender are fixed once created; its name, place and state change', function (array $body) {
    $option = admin('POST', 'tender-options', ['code' => 'visa', 'tender' => 'card', 'name' => 'Visa'])->json();

    assertProblem(admin('PATCH', "tender-options/{$option['id']}", $body), 422, 'validation_failed')
        ->assertJsonValidationErrors(array_keys($body)[0]);
    admin('PATCH', "tender-options/{$option['id']}", ['name' => 'VISA', 'sort' => 4])->assertOk()->assertJson(['code' => 'visa', 'name' => 'VISA', 'sort' => 4]);
})->with([
    'the code' => [['code' => 'visa_debit']],
    'the tender' => [['tender' => 'ewallet']],
    'the code, unchanged' => [['code' => 'visa']],
]);

test('DELETE deactivates an option, and PATCH brings it back', function () {
    $option = admin('POST', 'tender-options', ['code' => 'amex', 'tender' => 'card', 'name' => 'Amex'])->json();

    admin('DELETE', "tender-options/{$option['id']}")->assertOk()->assertJsonPath('active', false);
    admin('GET', 'tender-options')->assertOk()->assertJsonPath('data.0.active', false);
    admin('PATCH', "tender-options/{$option['id']}", ['active' => true])->assertOk()->assertJsonPath('active', true);
});

test('a retried POST creates the option once', function () {
    $headers = ['Idempotency-Key' => 'tender-option-unionpay'];
    $first = admin('POST', 'tender-options', ['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay'], headers: $headers)->assertCreated();

    admin('POST', 'tender-options', ['code' => 'unionpay', 'tender' => 'card', 'name' => 'UnionPay'], headers: $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertExactJson($first->json());
    expect(CurrentTenant::run(3, fn () => TenderOption::query()->count()))->toBe(1);
});

test('a Tenant\'s first outlet brings it the defaults; another outlet adds none, and leaves the Tenant\'s changes', function () {
    outlet();

    admin('GET', 'tender-options')->assertOk()->assertJsonPath('data.*.code', DEFAULT_TENDER_OPTIONS)->assertJsonPath('data.4.name', "Touch 'n Go eWallet");
    $amex = CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'amex')->value('id'));
    admin('DELETE', "tender-options/{$amex}")->assertOk();
    admin('POST', 'outlets', ['code' => 'KLCC', 'name' => 'Suria KLCC'])->assertCreated();

    expect(CurrentTenant::run(3, fn () => TenderOption::query()->count()))->toBe(9)
        ->and(CurrentTenant::run(3, fn () => TenderOption::query()->findOrFail($amex)->active))->toBeFalse()
        ->and(CurrentTenant::run(4, fn () => TenderOption::query()->count()))->toBe(0);

    outlet(4);
    expect(CurrentTenant::run(4, fn () => TenderOption::query()->count()))->toBe(9);
});

test('an outlet lists the Tenant\'s active options, each offered unless switched off there', function () {
    $mvm = outlet();
    $klcc = outlet(3, ['code' => 'KLCC', 'name' => 'Suria KLCC']);
    $ids = CurrentTenant::run(3, fn () => TenderOption::query()->pluck('id', 'code'));
    admin('DELETE', "tender-options/{$ids['mydebit']}")->assertOk();

    admin('PATCH', "outlets/{$mvm->id}/tender-options/{$ids['boost']}", ['offered' => false])->assertOk()
        ->assertExactJson(['option' => ['id' => $ids['boost'], 'code' => 'boost', 'tender' => 'ewallet', 'name' => 'Boost'], 'offered' => false]);

    $list = admin('GET', "outlets/{$mvm->id}/tender-options")->assertOk();
    expect($list->json('data.*.option.code'))->toBe(array_values(array_diff(DEFAULT_TENDER_OPTIONS, ['mydebit'])))
        ->and(collect($list->json('data'))->filter(fn (array $row) => ! $row['offered'])->pluck('option.code')->all())->toBe(['boost'])
        ->and(collect(admin('GET', "outlets/{$klcc->id}/tender-options")->json('data'))->every(fn (array $row) => $row['offered']))->toBeTrue();

    admin('PATCH', "outlets/{$mvm->id}/tender-options/{$ids['boost']}", ['offered' => true])->assertOk()->assertJsonPath('offered', true);
    expect(CurrentTenant::run(3, fn () => TenderOptionOutlet::offAt($mvm->id)))->toBe([]);
});

test('switching an option on that was never switched off writes nothing', function () {
    $mvm = outlet();
    $visa = CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'visa')->value('id'));

    admin('PATCH', "outlets/{$mvm->id}/tender-options/{$visa}", ['offered' => true])->assertOk()->assertJsonPath('offered', true);

    expect(CurrentTenant::run(3, fn () => TenderOptionOutlet::query()->count()))->toBe(0);
});

test('a switch needs offered, true or false', function (array $body) {
    $mvm = outlet();
    $visa = CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'visa')->value('id'));

    assertProblem(admin('PATCH', "outlets/{$mvm->id}/tender-options/{$visa}", $body), 422, 'validation_failed')->assertJsonValidationErrors('offered');
})->with(['none' => [[]], 'a string' => [['offered' => 'no']]]);

test('a Tenant never sees or changes another Tenant\'s options or outlets', function () {
    $mvm = outlet();
    $theirOutlet = outlet(4);
    $theirs = CurrentTenant::run(4, fn () => TenderOption::query()->where('code', 'visa')->value('id'));
    $mine = CurrentTenant::run(3, fn () => TenderOption::query()->where('code', 'visa')->value('id'));

    expect(admin('GET', 'tender-options')->json('data.*.id'))->not->toContain($theirs);
    assertProblem(admin('PATCH', "tender-options/{$theirs}", ['name' => 'Mine']), 404, 'not_found');
    assertProblem(admin('DELETE', "tender-options/{$theirs}"), 404, 'not_found');
    assertProblem(admin('GET', "outlets/{$theirOutlet->id}/tender-options"), 404, 'not_found');
    assertProblem(admin('PATCH', "outlets/{$theirOutlet->id}/tender-options/{$mine}", ['offered' => false]), 404, 'not_found');
    assertProblem(admin('PATCH', "outlets/{$mvm->id}/tender-options/{$theirs}", ['offered' => false]), 404, 'not_found');
});

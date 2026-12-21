<?php

use App\Domain\Staff\PinHash;
use App\Models\Staff;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's POS staff: who works where, in which role, and their PIN, which it sets but never shows.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
});

/**
 * @return array<string, mixed>
 */
function newStaff(array $overrides = []): array
{
    return [
        'code' => 'HH-0142',
        'name' => 'Aisyah Rahman',
        'short_name' => 'Aisyah R.',
        'role' => 'cashier',
        'outlet_ids' => [test()->outlet->id],
        'pin' => '482915',
        ...$overrides,
    ];
}

test('the Back Office creates a staff member with their outlets and first PIN, and never sees the PIN back', function () {
    $this->freezeSecond();

    $response = admin('POST', 'staff', newStaff())
        ->assertCreated()
        ->assertJson([
            'code' => 'HH-0142',
            'name' => 'Aisyah Rahman',
            'short_name' => 'Aisyah R.',
            'role' => 'cashier',
            'outlet_ids' => [$this->outlet->id],
            'active' => true,
            'pin_changed_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'pin_locked_until' => null,
        ])
        ->assertJsonMissingPath('pin')
        ->assertJsonMissingPath('pin_hash');

    $staff = CurrentTenant::run(3, fn () => Staff::query()->findOrFail($response->json('id')));

    expect($staff->pin_hash)->toStartWith('$2b$10$')
        ->and(PinHash::check('482915', $staff->pin_hash))->toBeTrue()
        ->and(json_encode($response->json()))->not->toContain('482915');
});

test('a weak PIN is refused with the rule\'s own code', function (string $pin, string $code) {
    assertProblem(admin('POST', 'staff', newStaff(['pin' => $pin])), 422, $code)
        ->assertJsonValidationErrors('pin');

    expect(CurrentTenant::run(3, fn () => Staff::query()->count()))->toBe(0);
})->with([
    'five digits' => ['48291', 'pin_not_six_digits'],
    'letters' => ['abcdef', 'pin_not_six_digits'],
    'all zeros' => ['000000', 'pin_all_same_digit'],
    'a run up' => ['123456', 'pin_sequential'],
    'a run down' => ['654321', 'pin_sequential'],
]);

test('a staff member is refused without what they need, or with outlets not the Tenant\'s', function (Closure $overrides, string $field) {
    assertProblem(admin('POST', 'staff', newStaff($overrides())), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'no code' => [fn () => ['code' => null], 'code'],
    'a code in lower case' => [fn () => ['code' => 'hh-0142'], 'code'],
    'no short name' => [fn () => ['short_name' => null], 'short_name'],
    'an unknown role' => [fn () => ['role' => 'owner'], 'role'],
    'no outlets' => [fn () => ['outlet_ids' => []], 'outlet_ids'],
    'an outlet ID that is not a UUID' => [fn () => ['outlet_ids' => ['MVM']], 'outlet_ids.0'],
    'an unknown outlet' => [fn () => ['outlet_ids' => ['0193b1f2-4c1e-7d2a-9f00-5b6c7d8e9f01']], 'outlet_ids.0'],
    'another Tenant\'s outlet' => [fn () => ['outlet_ids' => [outlet(4)->id]], 'outlet_ids.0'],
    'an outlet twice' => [fn () => ['outlet_ids' => [test()->outlet->id, test()->outlet->id]], 'outlet_ids.0'],
    'no PIN' => [fn () => ['pin' => null], 'pin'],
]);

test('a staff code is used once in a Tenant, and may be used again in another', function () {
    staffMember($this->outlet);

    assertProblem(admin('POST', 'staff', newStaff()), 422, 'validation_failed')->assertJsonValidationErrors('code');

    staffMember(outlet(4), ['code' => 'HH-0155']);
    admin('POST', 'staff', newStaff(['code' => 'HH-0155']))->assertCreated();
});

test('the Back Office lists, shows and changes its staff', function () {
    $klcc = outlet(3, ['code' => 'KLCC']);
    $aisyah = staffMember($this->outlet);
    staffMember([$this->outlet, $klcc], ['code' => 'HH-0098', 'name' => 'Faizal Rahman', 'role' => 'outlet_manager']);

    admin('GET', 'staff')->assertOk()
        ->assertJsonPath('data.*.code', ['HH-0098', 'HH-0142'])
        ->assertJsonPath('data.0.outlet_ids', collect([$this->outlet->id, $klcc->id])->sort()->values()->all())
        ->assertJsonMissingPath('data.0.pin_hash');
    admin('GET', "staff/{$aisyah->id}")->assertOk()->assertJsonPath('role', 'cashier');

    admin('PATCH', "staff/{$aisyah->id}", ['role' => 'assistant_manager', 'short_name' => 'Aisyah', 'outlet_ids' => [$klcc->id]])
        ->assertOk()
        ->assertJson(['role' => 'assistant_manager', 'short_name' => 'Aisyah', 'name' => 'Aisyah Rahman', 'outlet_ids' => [$klcc->id]]);
});

test('a deactivated staff member stays on record, and can be brought back', function () {
    $aisyah = staffMember($this->outlet);

    admin('DELETE', "staff/{$aisyah->id}")->assertOk()->assertJsonPath('active', false);
    admin('GET', 'staff')->assertJsonPath('data.0.active', false);
    admin('PATCH', "staff/{$aisyah->id}", ['active' => true])->assertOk()->assertJsonPath('active', true);
});

test('setting a PIN needs no current one, and ends a lock on changing it', function () {
    $aisyah = staffMember($this->outlet);
    CurrentTenant::run(3, fn () => $aisyah->forceFill(['pin_failures' => 3, 'pin_locked_until' => now()->addMinutes(4)])->save());
    expect(admin('GET', "staff/{$aisyah->id}")->json('pin_locked_until'))->not->toBeNull();

    admin('PUT', "staff/{$aisyah->id}/pin", ['pin' => '271828'])
        ->assertOk()
        ->assertJsonPath('pin_locked_until', null)
        ->assertJsonMissingPath('pin_hash');

    $aisyah = CurrentTenant::run(3, fn () => $aisyah->refresh());
    expect(PinHash::check('271828', $aisyah->pin_hash))->toBeTrue()
        ->and($aisyah->pin_failures)->toBe(0);

    assertProblem(admin('PUT', "staff/{$aisyah->id}/pin", ['pin' => '111111']), 422, 'pin_all_same_digit');
    assertProblem(admin('PUT', "staff/{$aisyah->id}/pin", []), 422, 'validation_failed');
});

test('a Tenant never sees or changes another Tenant\'s staff', function () {
    $theirs = staffMember(outlet(4));

    admin('GET', 'staff')->assertOk()->assertExactJson(['data' => []]);

    foreach ([['GET', ''], ['PATCH', ''], ['DELETE', ''], ['PUT', '/pin']] as [$method, $path]) {
        assertProblem(admin($method, "staff/{$theirs->id}{$path}", ['name' => 'Mine', 'pin' => '271828']), 404, 'not_found');
    }

    $theirs = CurrentTenant::run(4, fn () => $theirs->refresh());
    expect($theirs->name)->toBe('Aisyah Rahman')
        ->and(PinHash::check('482915', $theirs->pin_hash))->toBeTrue();
});

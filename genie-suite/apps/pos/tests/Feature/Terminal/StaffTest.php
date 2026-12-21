<?php

use App\Domain\Staff\PinHash;
use App\Models\Staff;
use App\Staff\PinChange;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The staff a device keeps to sign people in offline, and a staff member changing their own PIN (g05).
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    [$this->device, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
});

test('a device gets its outlet\'s active staff, by name, with what each may do and their PIN\'s hash', function () {
    $faizal = staffMember($this->outlet, ['code' => 'HH-0098', 'name' => 'Faizal Rahman', 'short_name' => 'Faizal R.', 'role' => 'outlet_manager'], '098098');
    staffMember($this->outlet, ['code' => 'HH-0120', 'name' => 'Hafiz Abdullah', 'active' => false]);
    staffMember(outlet(3, ['code' => 'KLCC']), ['code' => 'HH-0161', 'name' => 'Priya Selvam']);
    staffMember(outlet(4), ['code' => 'KL-0001', 'name' => 'Another Tenant\'s']);

    $response = terminal('GET', 'staff', $this->token)->assertOk();

    expect($response->json('data.*.code'))->toBe(['HH-0142', 'HH-0098'])
        ->and($response->json('data.0'))->toBe([
            'id' => $this->aisyah->id,
            'code' => 'HH-0142',
            'name' => 'Aisyah Rahman',
            'short_name' => 'Aisyah R.',
            'role' => 'cashier',
            'permissions' => [],
            'pin_hash' => $this->aisyah->pin_hash,
            'pin_changed_at' => $this->aisyah->pin_changed_at->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ])
        ->and($response->json('data.1.role'))->toBe('outlet_manager')
        ->and($response->json('data.1.permissions'))->toContain('void_sent_line', 'refund', 'open_drawer', 'close_business_day')
        ->toHaveCount(16)
        ->and(PinHash::check('098098', $response->json('data.1.pin_hash')))->toBeTrue()
        ->and(PinHash::check('482915', $response->json('data.1.pin_hash')))->toBeFalse();
});

test('the list carries an ETag: the same one answers 304 until the list changes', function () {
    $first = terminal('GET', 'staff', $this->token)->assertOk()->assertHeader('ETag');
    $etag = $first->headers->get('ETag');
    expect($first->headers->get('Cache-Control'))->toContain('private')->toContain('no-cache');

    $notModified = terminal('GET', 'staff', $this->token, headers: ['If-None-Match' => $etag])->assertStatus(304);
    expect($notModified->getContent())->toBe('');
    terminal('GET', 'staff', $this->token, headers: ['If-None-Match' => '"something-else"'])->assertOk();

    CurrentTenant::run(3, fn () => $this->aisyah->forceFill(['short_name' => 'Aisyah'])->save());

    $changed = terminal('GET', 'staff', $this->token, headers: ['If-None-Match' => $etag])->assertOk();
    expect($changed->headers->get('ETag'))->not->toBe($etag);
});

test('a staff member changes their PIN with their current one, and the device gets the new hash', function () {
    $etag = terminal('GET', 'staff', $this->token)->headers->get('ETag');
    $this->travel(1)->minutes();
    $this->freezeSecond();

    $response = terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '482915', 'new_pin' => '271828'])
        ->assertOk()
        ->assertJsonPath('id', $this->aisyah->id);

    expect(PinHash::check('271828', $response->json('pin_hash')))->toBeTrue()
        ->and($response->json('pin_changed_at'))->toBe(now()->utc()->format('Y-m-d\TH:i:s.v\Z'));
    terminal('GET', 'staff', $this->token, headers: ['If-None-Match' => $etag])->assertOk();
});

test('a wrong current PIN is pin_incorrect, with the tries left, and changes nothing', function () {
    assertProblem(terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '000000', 'new_pin' => '271828']), 422, 'pin_incorrect')
        ->assertJsonPath('tries_left', 4)
        ->assertJsonValidationErrors('current_pin');

    expect(PinHash::check('482915', CurrentTenant::run(3, fn () => $this->aisyah->refresh()->pin_hash)))->toBeTrue();
});

test('the fifth wrong current PIN locks changing it for 5 minutes, across devices; a right one starts the count again', function () {
    $wrong = fn (?string $token = null) => terminal('PUT', "staff/{$this->aisyah->id}/pin", $token ?? $this->token, ['current_pin' => '111222', 'new_pin' => '271828']);
    [, $otherDevice] = pairedDevice(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]));

    $wrong()->assertJsonPath('tries_left', 4);
    terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '482915', 'new_pin' => '482915'])->assertOk();

    foreach ([4, 3, 2, 1] as $left) {
        $wrong($left % 2 ? $otherDevice : null)->assertJsonPath('tries_left', $left);
    }
    assertProblem($wrong(), 429, 'pin_change_locked')->assertHeader('Retry-After', '300');

    $this->travel(4)->minutes();
    assertProblem(terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '482915', 'new_pin' => '271828']), 429, 'pin_change_locked')
        ->assertHeader('Retry-After', '60');

    $this->travel(61)->seconds();
    terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '482915', 'new_pin' => '271828'])->assertOk();
});

test('the lock ends when the Back Office sets the PIN', function () {
    CurrentTenant::run(3, fn () => $this->aisyah->forceFill(['pin_locked_until' => now()->addMinutes(PinChange::LOCK_MINUTES)])->save());
    admin('PUT', "staff/{$this->aisyah->id}/pin", ['pin' => '314159'])->assertOk();

    terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '314159', 'new_pin' => '271828'])->assertOk();
});

test('a weak new PIN is refused with the rule\'s code, without counting a try', function (string $pin, string $code) {
    assertProblem(terminal('PUT', "staff/{$this->aisyah->id}/pin", $this->token, ['current_pin' => '000000', 'new_pin' => $pin]), 422, $code)
        ->assertJsonValidationErrors('new_pin');

    expect(CurrentTenant::run(3, fn () => $this->aisyah->refresh()->pin_failures))->toBe(0);
})->with([
    ['12345', 'pin_not_six_digits'],
    ['999999', 'pin_all_same_digit'],
    ['345678', 'pin_sequential'],
]);

test('only an active staff member of the device\'s outlet changes their PIN there', function (Closure $staff) {
    $staff = $staff();

    assertProblem(terminal('PUT', "staff/{$staff->id}/pin", $this->token, ['current_pin' => '482915', 'new_pin' => '271828']), 404, 'not_found');
    expect(PinHash::check('482915', CurrentTenant::run($staff->tenant_id, fn () => $staff->refresh()->pin_hash)))->toBeTrue();
})->with([
    'of another outlet' => [fn () => staffMember(outlet(3, ['code' => 'KLCC']), ['code' => 'HH-0161'])],
    'deactivated' => [fn () => staffMember(test()->outlet, ['code' => 'HH-0120', 'active' => false])],
    'of another Tenant' => [fn () => staffMember(outlet(4), ['code' => 'KL-0001'])],
]);

test('a device of another Tenant sees none of this Tenant\'s staff', function () {
    [, $theirToken] = pairedDevice(counter(outlet(4)));

    terminal('GET', 'staff', $theirToken)->assertOk()->assertJsonPath('data', []);
    assertProblem(terminal('PUT', "staff/{$this->aisyah->id}/pin", $theirToken, ['current_pin' => '482915', 'new_pin' => '271828']), 404, 'not_found');
});

test('the staff routes need a device', function () {
    assertProblem(terminal('GET', 'staff', null), 401, 'invalid_device_token');
    assertProblem(terminal('PUT', "staff/{$this->aisyah->id}/pin", null, ['current_pin' => '482915', 'new_pin' => '271828']), 401, 'invalid_device_token');

    expect(Staff::query()->withoutGlobalScope('tenant')->sole()->pin_failures)->toBe(0);
});

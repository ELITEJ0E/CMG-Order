<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/*
| A name for points (CDP hi-fi `loyalty-settings.html` Points Name and Expiry, HITL 36): what the Tenant's Members call
| one point and many, "point" and "points" until staff name them. A programme setting like any other, so it waits for
| its start day and is in the Change Log; the till, the app and the mini program read it beside every number of points.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 26 Nov 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789']);
});

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function namedForm(array $changes = []): array
{
    return [...ProgrammeVersion::DEFAULTS, 'enabled' => true, ...$changes];
}

test('a programme is "point" and "points" until staff name them', function () {
    expect(ProgrammeVersion::defaults()->only(['points_name_one', 'points_name_many']))->toBe(['points_name_one' => 'point', 'points_name_many' => 'points']);

    enableLoyalty();

    posGet('loyalty/programme')->assertOk()->assertJsonPath('points_name', ['one' => 'point', 'many' => 'points']);
});

test('staff name points; the name is trimmed, kept on the version and in the Change Log', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', namedForm(['points_name_one' => '  bean ', 'points_name_many' => 'beans', 'starts_on' => '2026-11-26']))
        ->assertRedirect('/loyalty')->assertSessionHasNoErrors();

    $version = CurrentTenant::run(3, fn (): ProgrammeVersion => ProgrammeVersion::current());
    $logged = CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->latest('id')->firstOrFail()->details);

    expect($version->only(['points_name_one', 'points_name_many']))->toBe(['points_name_one' => 'bean', 'points_name_many' => 'beans'])
        ->and($logged)->toEqual([
            ['field' => 'points_name_one', 'before' => 'point', 'after' => 'bean'],
            ['field' => 'points_name_many', 'before' => 'points', 'after' => 'beans'],
        ]);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.points_name_one', 'bean')
        ->where('programme.points_name_many', 'beans'));
});

test('a name is required, at most 20 characters, and plain words', function (array $names, string $field) {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', namedForm([...$names, 'starts_on' => '2026-11-26']))->assertSessionHasErrors($field);
})->with([
    'no name for one' => [['points_name_one' => '   '], 'points_name_one'],
    'no name for many' => [['points_name_many' => ''], 'points_name_many'],
    'too long' => [['points_name_many' => str_repeat('b', 21)], 'points_name_many'],
    'markup' => [['points_name_one' => '<b>bean</b>'], 'points_name_one'],
    'a placeholder' => [['points_name_many' => '{brand} beans'], 'points_name_many'],
]);

test('a new name waits for its start day, for the till and for Members', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    signInToTenant($this->tenant, ['admin']);
    $this->put('/loyalty', namedForm(['points_name_one' => 'star', 'points_name_many' => 'stars', 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();

    posGet('loyalty/programme')->assertJsonPath('points_name', ['one' => 'point', 'many' => 'points']);
    appGet("members/{$this->member->id}")->assertOk()->assertJsonPath('standing.points_name', ['one' => 'point', 'many' => 'points']);

    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00', 'Asia/Kuala_Lumpur'));
    $this->keycloak->discovery()->jwks();

    posGet('loyalty/programme')->assertJsonPath('points_name', ['one' => 'star', 'many' => 'stars']);
    appGet("members/{$this->member->id}")->assertJsonPath('standing.points_name', ['one' => 'star', 'many' => 'stars']);
});

test('the till, the app and the mini program read the name beside the Member\'s points, with loyalty on or off', function () {
    enableLoyalty(['points_name_one' => 'bean', 'points_name_many' => 'beans']);

    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertOk()->assertJsonPath('points_name', ['one' => 'bean', 'many' => 'beans']);
    appGet("members/{$this->member->id}")->assertJsonPath('standing.points_name', ['one' => 'bean', 'many' => 'beans']);

    enableLoyalty(['enabled' => false, 'points_name_one' => 'bean', 'points_name_many' => 'beans'], since: '2026-11-26T03:00:00Z');

    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertJsonPath('points_name', ['one' => 'bean', 'many' => 'beans'])->assertJsonPath('points_balance', 0);
});

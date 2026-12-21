<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\ProgrammeCancellation;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/*
| When Changes Start (CDP hi-fi `loyalty-settings.html` When Changes Start, HITL 39): staff save the programme to
| start now or at 00:00 of a later day in Malaysia. Until then the rules stay as they are, for Members, the till and
| the tier review; points already earned keep the rules they were earned under. One change waits at a time: a later
| save takes its place, and staff can cancel it.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 26 Nov 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function startingForm(array $changes = []): array
{
    return [...ProgrammeVersion::DEFAULTS, 'enabled' => true, ...$changes];
}

function inForce(string $at): ProgrammeVersion
{
    return CurrentTenant::run(3, fn (): ProgrammeVersion => ProgrammeVersion::inForceAt(CarbonImmutable::parse($at)));
}

/**
 * Days on: the till's keys are fetched again by then.
 */
function travelToMalaysia(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse($localTime, 'Asia/Kuala_Lumpur'));
    test()->keycloak->discovery()->jwks();
}

test('a change saved for a later day starts at 00:00 that day in Malaysia, and the rules stay as they are until then', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', startingForm(['points_per_ringgit' => '2', 'starts_on' => '2026-12-01']))
        ->assertRedirect('/loyalty')->assertSessionHas('status', 'Loyalty settings saved. They start on 1 Dec 2026.');

    expect(inForce('2026-11-30T15:59:59Z')->points_per_ringgit)->toBe('1.00')
        ->and(inForce('2026-11-30T16:00:00Z')->points_per_ringgit)->toBe('2.00')
        ->and(CurrentTenant::run(3, fn () => ProgrammeVersion::current()->version))->toBe(1);

    // An order on the last day before it earns under the rules then, one on the day under the new rules.
    travelToMalaysia('2026-11-30 23:00');
    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-1', 'business_date' => '2026-11-30', 'completed_at' => now()->toIso8601String()]));
    travelToMalaysia('2026-12-01 00:30');
    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-12-01', 'completed_at' => now()->toIso8601String()]));

    expect(CurrentTenant::run(3, fn () => PointEntry::query()->where('kind', PointKind::Earn)->orderBy('id')->pluck('points')->all()))->toBe([100, 200]);
});

test('the Loyalty Rules page shows the rules in force, the change waiting with what it changes, and the history', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    $user = signInToTenant($this->tenant, ['marketer']);
    $this->put('/loyalty', startingForm(['expiry_months' => 24, 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.expiry_months', 12)
        ->where('waiting', [
            'version' => 2,
            'startsOn' => '2026-12-01',
            'programme' => [...ProgrammeVersion::DEFAULTS, 'enabled' => true, 'expiry_months' => 24],
            'changed' => ['expiry_months'],
            'by' => $user->name,
            'at' => '2026-11-26T04:00:00+00:00',
        ])
        ->where('history.0.status', 'waiting')
        ->where('history.0.startsOn', '2026-12-01')
        ->where('history.1.status', 'started'));

    travelToMalaysia('2026-12-01 00:00');
    signInToTenant($this->tenant, ['marketer']);
    $this->get('/loyalty')->assertInertia(fn ($page) => $page->where('programme.expiry_months', 24)->where('waiting', null)->where('history.0.status', 'started'));
});

test('a later save takes the waiting change\'s place; saving the rules in force cancels it', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    $user = signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', startingForm(['points_per_ringgit' => '2', 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();
    $this->put('/loyalty', startingForm(['points_per_ringgit' => '3', 'starts_on' => '2027-01-01']))->assertSessionHasNoErrors();

    expect(inForce('2026-12-15T00:00:00Z')->points_per_ringgit)->toBe('1.00')
        ->and(inForce('2026-12-31T16:00:00Z')->points_per_ringgit)->toBe('3.00')
        ->and(CurrentTenant::run(3, fn () => ProgrammeCancellation::query()->get(['version', 'replaced_by', 'user_id'])->toArray()))
        ->toBe([['version' => 2, 'replaced_by' => 3, 'user_id' => $user->id]]);

    // The same, again, changes nothing.
    $this->put('/loyalty', startingForm(['points_per_ringgit' => '3', 'starts_on' => '2027-01-01']))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => ProgrammeVersion::query()->max('version')))->toBe(3);

    // The rules in force, saved: nothing to start, so nothing waits.
    $this->put('/loyalty', startingForm(['starts_on' => '2027-01-01']))->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => [ProgrammeVersion::query()->max('version'), ProgrammeVersion::waiting()]))->toBe([3, null])
        ->and(inForce('2027-06-01T00:00:00Z')->points_per_ringgit)->toBe('1.00');
});

test('a change saved for today starts at once', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', startingForm(['expiry_months' => 6, 'starts_on' => '2026-11-26']))->assertSessionHas('status', 'Loyalty settings saved.');

    expect(CurrentTenant::run(3, fn () => ProgrammeVersion::current()->expiry_months))->toBe(6);
});

test('staff cancel the change waiting to start, and it is logged', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    $user = signInToTenant($this->tenant, ['marketer']);
    $this->put('/loyalty', startingForm(['expiry_months' => 24, 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();

    $this->delete('/loyalty/waiting')->assertRedirect('/loyalty')->assertSessionHas('status', 'The change waiting to start is cancelled. The rules stay as they are.');

    expect(inForce('2027-01-01T00:00:00Z')->expiry_months)->toBe(12);
    $this->get('/loyalty')->assertInertia(fn ($page) => $page->where('waiting', null)->where('history.0.status', 'cancelled'));

    $log = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->orderBy('id')->get());
    expect($log->map(fn (ChangeLogEntry $entry) => [$entry->action, $entry->subject_id, $entry->applies_from?->toDateString(), $entry->user_id])->all())
        ->toBe([['loyalty.save', '2', '2026-12-01', $user->id], ['loyalty.cancel', '2', null, $user->id]])
        ->and($log[1]->details)->toEqual([['field' => 'starts_on', 'before' => '2026-12-01', 'after' => null]]);

    // Nothing left to cancel.
    $this->delete('/loyalty/waiting')->assertSessionHasErrors('waiting');

    // A cancellation is for good: the database refuses to change or delete it, so the change never starts after all.
    // Each in a transaction of its own (a savepoint), so the refusal leaves the test's transaction usable.
    $cancellations = fn () => CustomerDatabase::connection()->table('loyalty_programme_cancellations');
    expect(fn () => CustomerDatabase::transaction(fn () => $cancellations()->update(['replaced_by' => 1])))->toThrow(QueryException::class, 'never updated or deleted')
        ->and(fn () => CustomerDatabase::transaction(fn () => $cancellations()->delete()))->toThrow(QueryException::class, 'never updated or deleted')
        ->and($cancellations()->count())->toBe(1);
});

test('a change starts today at the earliest and within a year', function (string $day, bool $ok) {
    signInToTenant($this->tenant, ['admin']);

    $response = $this->put('/loyalty', startingForm(['starts_on' => $day]));

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('starts_on');
})->with([
    'yesterday' => ['2026-11-25', false],
    'today' => ['2026-11-26', true],
    'a year on' => ['2027-11-27', true],
    'too far' => ['2027-11-28', false],
    'not a day' => ['1 December', false],
]);

test('the form starts from the change waiting, or the rules in force, on the first of next month; today while loyalty is off', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->get('/loyalty/edit/points')->assertInertia(fn ($page) => $page->where('startsOn', '2026-11-26')->where('today', '2026-11-26')->where('lastDay', '2027-11-27')->where('waitingOn', null));

    enableLoyalty(since: '2026-11-01T02:00:00Z');
    $this->get('/loyalty/edit/tiers')->assertInertia(fn ($page) => $page->where('startsOn', '2026-12-01')->where('programme.expiry_months', 12));

    $this->put('/loyalty', startingForm(['expiry_months' => 24, 'starts_on' => '2027-02-01']))->assertSessionHasNoErrors();
    $this->get('/loyalty/edit/points')->assertInertia(fn ($page) => $page->where('startsOn', '2027-02-01')->where('waitingOn', '2027-02-01')->where('programme.expiry_months', 24));
});

test('the till sees a waiting change only once it starts, with a new ETag', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    signInToTenant($this->tenant, ['admin']);
    $this->put('/loyalty', startingForm(['expiry_months' => null, 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();

    $before = posGet('loyalty/programme')->assertOk()->assertJsonPath('version', 1)->assertJsonPath('expiry', ['months' => 12]);

    travelToMalaysia('2026-12-01 00:00');
    $this->getJson('/api/v1/loyalty/programme', posHeaders(headers: ['If-None-Match' => $before->headers->get('ETag')]))
        ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('expiry', null);
});

test('a waiting change that removes a tier moves its Members on its first day\'s review', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    deliver(paid($this->member, 160000, ['pos_order_id' => 'ORD-GOLD']));
    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    signInToTenant($this->tenant, ['admin']);
    $this->put('/loyalty', startingForm(['tiers' => [$tiers[0], $tiers[1], $tiers[3]], 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();
    $tier = fn (): ?string => CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $this->member->id)->value('tier'));

    travelToMalaysia('2026-11-30 00:20');
    $this->artisan('loyalty:review-tiers')->assertSuccessful();
    expect($tier())->toBe('GOLD');

    travelToMalaysia('2026-12-01 00:20');
    $this->artisan('loyalty:review-tiers')->assertSuccessful();
    expect($tier())->toBe('SILVER');
});

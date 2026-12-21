<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Referrals\Referrals;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Referral Rules (CDP prototype v1.1 `referral-rules.html`, D5): staff with the Mobile App read the rules; those who
| configure loyalty turn the programme on and off with its switch, and save Who Qualifies, Rewards and Limits each from
| its own dialog, with a toast whose Undo puts it back. Off keeps what was saved. Each save is in the Change Log, and a
| new rule applies to friends who join after it.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-11-26T04:00:00Z');
    enableLoyalty();
    $this->voucher = makeVoucher(['name' => 'Free drink']);
});

/**
 * The rules saved section by section, as staff would: on, then each dialog.
 */
function saveReferralRulesInSections(): void
{
    test()->put('/referrals/rules/programme', ['enabled' => true])->assertSessionHasNoErrors();
    test()->put('/referrals/rules/who', ['min_tier' => null, 'min_order' => 2000, 'within_days' => 30])->assertSessionHasNoErrors();
    test()->put('/referrals/rules/rewards', [
        'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500],
        'member_reward' => ['kind' => 'voucher', 'voucher_id' => test()->voucher->id, 'points' => null],
    ])->assertSessionHasNoErrors();
    test()->put('/referrals/rules/limits', ['yearly_cap' => 10, 'checks' => ['device', 'phone']])->assertSessionHasNoErrors();
}

function savedReferralRules(): array
{
    return CurrentTenant::run(3, fn (): array => app(Referrals::class)->terms()->toArray());
}

test('before any are saved, the rules read as off with the prototype\'s limits', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/referrals/rules')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Referrals/Rules')
        ->where('rules', ['enabled' => false, 'min_tier' => null, 'min_order' => 2000, 'within_days' => 30, 'referrer_reward' => null, 'member_reward' => null, 'yearly_cap' => 10, 'checks' => ['phone', 'device']])
        ->where('saved', false)
        ->where('canEdit', true)
        ->where('vouchers', [['id' => $this->voucher->id, 'name' => 'Free drink', 'problem' => null]])
        ->where('limits', ['minOrder' => 100_000_00, 'withinDays' => 365, 'points' => 100_000, 'yearlyCap' => 1000])
        ->where('tiers.0', ['code' => 'BRONZE', 'name' => 'Bronze'])
        ->where('pointsName', ['one' => 'point', 'many' => 'points'])
        ->where('nav.referrals', true));
});

test('the switch turns the programme on at once, with no reward needed, and off keeps the rules (S4)', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->from('/referrals/rules')->put('/referrals/rules/programme', ['enabled' => true])
        ->assertRedirect('/referrals/rules')->assertSessionMissing('toast');
    expect(savedReferralRules())->toMatchArray(['enabled' => true, 'referrer_reward' => null, 'member_reward' => null]);

    $this->put('/referrals/rules/rewards', ['referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500], 'member_reward' => null])->assertSessionHasNoErrors();
    $this->put('/referrals/rules/programme', ['enabled' => false])->assertSessionHasNoErrors();

    expect(savedReferralRules())->toMatchArray(['enabled' => false, 'min_order' => 2000, 'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500]]);
    $this->get('/referrals/rules')->assertInertia(fn ($page) => $page->where('saved', true)->where('rules.enabled', false));

    $this->put('/referrals/rules/programme', ['enabled' => 'maybe'])->assertSessionHasErrors('enabled');
});

test('a first save, with no rules saved before it, offers no Undo: there is nothing to go back to', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->put('/referrals/rules/limits', ['yearly_cap' => 5, 'checks' => ['phone']])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['undo'] === null);
});

test('each dialog saves its own section, keeping the rest, with a toast and Undo; the Change Log keeps each save', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    saveReferralRulesInSections();

    expect(savedReferralRules())->toBe([
        'enabled' => true,
        'min_tier' => null,
        'min_order' => 2000,
        'within_days' => 30,
        'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500],
        'member_reward' => ['kind' => 'voucher', 'voucher_id' => $this->voucher->id, 'points' => null],
        'yearly_cap' => 10,
        // In the checks' own order.
        'checks' => ['phone', 'device'],
    ]);

    $response = $this->from('/referrals/rules')->put('/referrals/rules/who', ['min_tier' => 'GOLD', 'min_order' => 0, 'within_days' => null]);
    $entry = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first());
    $response->assertRedirect('/referrals/rules')->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Referral rules saved; they apply to friends who join from now'
        && $toast['undo'] === "/referrals/rules/undo/{$entry->id}");

    expect(savedReferralRules())->toMatchArray(['min_tier' => 'GOLD', 'min_order' => 0, 'within_days' => null, 'yearly_cap' => 10, 'referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 500]])
        ->and([$entry->area->value, $entry->action, $entry->subject_type, $entry->user_id])->toBe(['referrals', 'referrals.update', 'referral_rules', $user->id])
        ->and(collect($entry->details)->pluck('field')->all())->toBe(['min_tier', 'min_order', 'within_days']);

    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.0.href', '/referrals/rules'));

    // Saving the same section again logs nothing, and has nothing to undo.
    $count = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->count());
    $this->put('/referrals/rules/who', ['min_tier' => 'GOLD', 'min_order' => 0, 'within_days' => null])->assertSessionHas('toast', fn (array $toast): bool => $toast['undo'] === null);
    expect(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->count()))->toBe($count);

    // Undo puts the section back as it was, and is in the Change Log too.
    $this->from('/referrals/rules')->post("/referrals/rules/undo/{$entry->id}")->assertRedirect('/referrals/rules')->assertSessionMissing('error');
    expect(savedReferralRules())->toMatchArray(['min_tier' => null, 'min_order' => 2000, 'within_days' => 30])
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->count()))->toBe($count + 1);

    // Done once, it can't be done again.
    $this->post("/referrals/rules/undo/{$entry->id}")->assertSessionHas('error');
});

test('an Undo after the rules changed again, or of someone else\'s save, changes nothing', function () {
    signInToTenant($this->tenant, ['admin']);
    saveReferralRulesInSections();
    $this->put('/referrals/rules/limits', ['yearly_cap' => 5, 'checks' => ['phone']])->assertSessionHasNoErrors();
    $entry = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first());

    $this->put('/referrals/rules/limits', ['yearly_cap' => 7, 'checks' => ['phone']])->assertSessionHasNoErrors();
    $this->post("/referrals/rules/undo/{$entry->id}")->assertSessionHas('error');
    expect(savedReferralRules())->toMatchArray(['yearly_cap' => 7]);

    $latest = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first());
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/referrals/rules/undo/{$latest->id}")->assertSessionHas('error');
    $this->post('/referrals/rules/undo/999999')->assertSessionHas('error');
    expect(savedReferralRules())->toMatchArray(['yearly_cap' => 7]);
});

test('the old form\'s link lands on the rules', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/referrals/rules/edit')->assertRedirect('/referrals/rules');
});

test('a section that breaks its dialog is refused with the prototype\'s words', function (string $section, array $body, string $field, ?string $message) {
    signInToTenant($this->tenant, ['admin']);
    saveReferralRulesInSections();
    $before = savedReferralRules();

    $response = $this->put("/referrals/rules/{$section}", $body)->assertSessionHasErrors($field);
    if ($message !== null) {
        $response->assertSessionHasErrors([$field => $message]);
    }

    expect(savedReferralRules())->toBe($before);
})->with([
    'a tier the programme lacks' => ['who', ['min_tier' => 'DIAMOND', 'min_order' => 0, 'within_days' => 30], 'min_tier', null],
    'a negative minimum' => ['who', ['min_tier' => null, 'min_order' => -1, 'within_days' => 30], 'min_order', 'Enter RM 1 or more, or choose No minimum.'],
    'a minimum under RM 1' => ['who', ['min_tier' => null, 'min_order' => 50, 'within_days' => 30], 'min_order', 'Enter RM 1 or more, or choose No minimum.'],
    'no days' => ['who', ['min_tier' => null, 'min_order' => 0, 'within_days' => 0], 'within_days', 'Enter 1 or more days, or choose Unlimited.'],
    'no points' => ['rewards', ['referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 0], 'member_reward' => null], 'referrer_reward.points', 'Enter 1 or more points.'],
    'no Voucher' => ['rewards', ['referrer_reward' => null, 'member_reward' => ['kind' => 'voucher', 'voucher_id' => null, 'points' => null]], 'member_reward.voucher_id', 'Choose a voucher for this reward.'],
    'rewards left out' => ['rewards', [], 'referrer_reward', null],
    'no cap' => ['limits', ['yearly_cap' => 0, 'checks' => ['phone']], 'yearly_cap', 'Enter a yearly cap of 1 or more referrals.'],
    'no checks' => ['limits', ['yearly_cap' => 10, 'checks' => []], 'checks', 'Choose at least one check against self referrals.'],
    'an unknown check' => ['limits', ['yearly_cap' => 10, 'checks' => ['card']], 'checks.0', null],
]);

test('No Reward for both sides is allowed, as v1.1', function () {
    signInToTenant($this->tenant, ['admin']);
    saveReferralRulesInSections();

    $this->put('/referrals/rules/rewards', ['referrer_reward' => null, 'member_reward' => null])->assertSessionHasNoErrors();
    expect(savedReferralRules())->toMatchArray(['enabled' => true, 'referrer_reward' => null, 'member_reward' => null]);
});

test('an unknown section is not found', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->put('/referrals/rules/everything', ['enabled' => true])->assertNotFound();
});

test('a Voucher that can\'t be given now can\'t be newly chosen, but one chosen already may stay', function () {
    signInToTenant($this->tenant, ['admin']);
    saveReferralRulesInSections();
    $paused = makeVoucher(['name' => 'Paused deal', 'status' => 'paused']);
    $member = ['kind' => 'voucher', 'voucher_id' => $this->voucher->id, 'points' => null];

    $this->put('/referrals/rules/rewards', ['referrer_reward' => ['kind' => 'voucher', 'voucher_id' => $paused->id, 'points' => null], 'member_reward' => $member])
        ->assertSessionHasErrors('referrer_reward.voucher_id');

    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => 'paused'])->save());
    $this->put('/referrals/rules/rewards', ['referrer_reward' => ['kind' => 'points', 'voucher_id' => null, 'points' => 300], 'member_reward' => $member])->assertSessionHasNoErrors();

    $this->get('/referrals/rules')->assertInertia(fn ($page) => $page
        ->where('vouchers', fn ($vouchers) => collect($vouchers)->firstWhere('id', $this->voucher->id)['problem'] !== null));
});

test('staff read the rules with the Mobile App; only those who configure loyalty change them', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->get('/referrals/rules')->assertOk()->assertInertia(fn ($page) => $page->where('canEdit', false)->where('vouchers', []));
    $this->put('/referrals/rules/programme', ['enabled' => true])->assertForbidden();
    $this->put('/referrals/rules/limits', ['yearly_cap' => 5, 'checks' => ['phone']])->assertForbidden();
    $this->post('/referrals/rules/undo/1')->assertForbidden();

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/referrals/rules')->assertForbidden();
    $this->get('/')->assertInertia(fn ($page) => $page->where('nav.referrals', false));
});

test('while loyalty is off the rules say a points reward waits, and for how long', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->get('/referrals/rules')->assertInertia(fn ($page) => $page->where('loyaltyOn', true));

    enableLoyalty(['enabled' => false], '2026-11-26T03:00:00Z');

    $this->get('/referrals/rules')->assertInertia(fn ($page) => $page->where('loyaltyOn', false)->where('pointsWaitDays', 7));
});

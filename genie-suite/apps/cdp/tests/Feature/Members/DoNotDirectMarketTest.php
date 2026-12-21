<?php

use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| Do Not Direct Market (HITL 10a): at the Member's request, staff withdraw their consent on every channel, recorded
| with the staff user and how the request came in. The Member can opt in again themselves, or ask staff to Allow
| Marketing Again (prototype v1.1 `member.html`), which gives back the channels it withdrew.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->travelTo('2026-11-23T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->member = Member::factory()->for($this->tenant)->withConsent(['sms' => true, 'email' => false, 'whatsapp' => true])
        ->create(['phone' => '60123456789', 'created_at' => now()->subMonth()]);
});

/**
 * The Member's consent rows in order: channel, granted, source, staff user and how the request came in.
 *
 * @return list<array{string, bool, string, int|null, string|null}>
 */
function staffConsentRows(Member $member): array
{
    return CurrentTenant::run($member->tenant_id, fn () => MemberConsent::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (MemberConsent $row): array => [$row->channel->value, $row->granted, $row->source->value, $row->user_id, $row->request_via?->value])->all());
}

/**
 * The profile's Do Not Direct Market prop, and whether the More menu may offer it.
 *
 * @return array{0: mixed, 1: bool}
 */
function doNotMarketOnProfile(Member $member): array
{
    $props = [];
    test()->get("/members/{$member->id}")->assertOk()->assertInertia(function ($page) use (&$props) {
        $props = $page->component('Members/Show')->toArray()['props'];

        return $page;
    });

    return [$props['doNotMarket'], $props['can']['edit']];
}

test('support staff mark a Member Do Not Direct Market: every channel given is withdrawn, with who and how, and the profile says so', function () {
    $user = signInToTenant($this->tenant, ['support']);
    $before = staffConsentRows($this->member);

    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'outlet_call'])
        ->assertRedirect("/members/{$this->member->id}")
        ->assertSessionHas('status', 'Marked Do Not Direct Market. No Campaign reaches them now.');

    expect(staffConsentRows($this->member))->toBe([
        ...$before,
        ['sms', false, 'staff_request', $user->id, 'outlet_call'],
        ['whatsapp', false, 'staff_request', $user->id, 'outlet_call'],
    ])
        ->and(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toBeNull()
        ->and(doNotMarketOnProfile($this->member))->toBe([['via' => 'outlet_call', 'by' => $user->name, 'at' => '2026-11-23T04:00:00+00:00'], true]);

    // Again: nothing left to withdraw.
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'hq_crm'])
        ->assertSessionHas('status', 'They had no consent to withdraw, so nothing changed.');
    expect(staffConsentRows($this->member))->toHaveCount(count($before) + 2);
});

test('the opt-out page cannot undo it; the Member opting in again in the app ends it', function () {
    signInToTenant($this->tenant, ['support']);
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'hq_crm']);
    $code = $this->member->opt_out_code;

    $this->post("/o/{$code}/opt-in")->assertOk()->assertSee('There was nothing to turn back on');
    expect(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toBeNull();

    $this->travel(1)->minutes();
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $this->member->id, 'channel' => Channel::Sms, 'granted' => true, 'source' => 'app', 'recorded_at' => now()]));

    expect(doNotMarketOnProfile($this->member)[0])->toBeNull();
});

test('only staff who edit Members can, with a Source from the list', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'outlet_call'])->assertForbidden();

    signInToTenant($this->tenant, ['support']);
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'carrier_pigeon'])->assertSessionHasErrors('via');

    expect(staffConsentRows($this->member))->each->not->toContain('staff_request');
});

test('Allow Marketing Again gives back the channels Do Not Direct Market withdrew, recorded with the staff user', function () {
    $user = signInToTenant($this->tenant, ['support']);
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'outlet_call']);
    $before = staffConsentRows($this->member);
    $this->travel(1)->minutes();

    $this->post("/members/{$this->member->id}/allow-marketing")
        ->assertRedirect("/members/{$this->member->id}")
        ->assertSessionHas('status', 'Marketing allowed again for this member');

    expect(staffConsentRows($this->member))->toBe([
        ...$before,
        ['sms', true, 'staff_request', $user->id, null],
        ['whatsapp', true, 'staff_request', $user->id, null],
    ])
        ->and(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toBe([Channel::Sms, Channel::Whatsapp])
        ->and(doNotMarketOnProfile($this->member)[0])->toBeNull();

    // Again: it no longer stands.
    $this->post("/members/{$this->member->id}/allow-marketing")
        ->assertSessionHas('status', 'They are not marked Do Not Direct Market, so nothing changed.');
    expect(staffConsentRows($this->member))->toHaveCount(count($before) + 2);
});

test('Allow Marketing Again changes nothing once the Member opted in again themselves, and only for staff who edit Members', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->post("/members/{$this->member->id}/allow-marketing")->assertForbidden();

    signInToTenant($this->tenant, ['support']);
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'hq_crm']);
    $this->travel(1)->minutes();
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $this->member->id, 'channel' => Channel::Sms, 'granted' => true, 'source' => 'app', 'recorded_at' => now()]));
    $before = staffConsentRows($this->member);

    $this->post("/members/{$this->member->id}/allow-marketing")->assertSessionHas('status', 'They are not marked Do Not Direct Market, so nothing changed.');

    expect(staffConsentRows($this->member))->toBe($before);
});

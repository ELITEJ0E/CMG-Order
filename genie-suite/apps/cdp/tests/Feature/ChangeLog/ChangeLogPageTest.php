<?php

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Changes\ChangeLogQuery;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/*
| The Change Log page (CDP hi-fi v1.0 `changelog.html`, HITL 64): who changed what, latest first, a page at a time, for
| Admins and Marketers. The areas are its tabs; a search finds a record's name or ID or a person; Who and When filter.
| Each row carries its fields before and after as the log keeps them, and its record's page for staff who may open it.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->aina = User::factory()->for($this->tenant)->create(['name' => 'Aina Rahman']);
    $this->daniel = User::factory()->for($this->tenant)->create(['name' => 'Daniel Tan']);
});

function logChange(User $by, string $at, ChangeArea $area, string $action, ?array $subject, array $changes = [], ?string $appliesFrom = null): int
{
    test()->travelTo($at);

    return CurrentTenant::run(3, fn () => app(ChangeLog::class)->record($by->id, $area, $action, $subject, $changes, $appliesFrom === null ? null : CarbonImmutable::parse($appliesFrom)))->id;
}

test('Admins and Marketers see who changed what, latest first, with each field before and after', function () {
    $older = logChange($this->daniel, '2026-10-25T02:00:00Z', ChangeArea::Loyalty, 'loyalty.save', ['loyalty_programme', 4, null], ['expiry_months' => [18, 12]], '2026-11-12');
    $newer = logChange($this->aina, '2026-10-31T03:22:00Z', ChangeArea::Messaging, 'messaging.update', ['messaging', 3, null], ['weekly_limit' => [4, 3]]);
    $this->travelTo('2026-11-26T04:00:00Z');
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/change-log')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Changes/Index')
        ->where('tabs', [['key' => 'all', 'count' => 2], ['key' => 'messaging', 'count' => 1], ['key' => 'loyalty', 'count' => 1]])
        ->where('list.page', ['page' => 1, 'lastPage' => 1, 'from' => 1, 'to' => 2, 'total' => 2])
        ->where('list.rows.0.id', $newer)
        ->where('list.rows.0.area', 'messaging')
        ->where('list.rows.0.by', 'Aina Rahman')
        ->where('list.rows.0.details', [['field' => 'weekly_limit', 'before' => 4, 'after' => 3]])
        // A change applies the business day it was made, unless it waits for a later one.
        ->where('list.rows.0.appliesFrom', '2026-10-31')
        ->where('list.rows.1.id', $older)
        ->where('list.rows.1.subject', ['type' => 'loyalty_programme', 'id' => '4', 'name' => null])
        ->where('list.rows.1.appliesFrom', '2026-11-12')
        ->where('list.rows.1.href', '/loyalty')
        ->where('staff', [['value' => (string) $this->aina->id, 'label' => 'Aina Rahman'], ['value' => (string) $this->daniel->id, 'label' => 'Daniel Tan']])
        ->where('nav.changeLog', true));
});

test('the area tabs, a search, Who and When find changes; the tabs count within the rest', function () {
    $points = logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Points, 'points.adjust', ['member', '9b1f0a4e-0000-4000-8000-000000000001', 'HH-000123'], ['points' => [null, 200], 'reason' => [null, 'Goodwill']]);
    $voucher = logChange($this->daniel, '2026-11-02T02:00:00Z', ChangeArea::Vouchers, 'voucher.pause', ['voucher', 7, 'Tea-Time 50% Off'], ['status' => ['active', 'paused']]);
    // 00:30 on 3 Nov in Kuala Lumpur is still 2 Nov in UTC.
    $late = logChange($this->daniel, '2026-11-02T16:30:00Z', ChangeArea::Vouchers, 'voucher.resume', ['voucher', 7, 'Tea-Time 50% Off'], ['status' => ['paused', 'active']]);
    signInToTenant($this->tenant, ['admin']);

    $ids = fn (string $url): array => array_column($this->get($url)->viewData('page')['props']['list']['rows'], 'id');

    expect($ids('/change-log?area=vouchers'))->toBe([$late, $voucher])
        ->and($ids('/change-log?q=tea-time'))->toBe([$late, $voucher])
        ->and($ids('/change-log?q=HH-000123'))->toBe([$points])
        ->and($ids('/change-log?q=7'))->toBe([$late, $voucher])
        ->and($ids('/change-log?q=aina'))->toBe([$points])
        ->and($ids("/change-log?who={$this->aina->id}"))->toBe([$points])
        ->and($ids('/change-log?from=2026-11-03'))->toBe([$late])
        ->and($ids('/change-log?to=2026-11-02'))->toBe([$voucher, $points])
        ->and($ids('/change-log?sort=when'))->toBe([$points, $voucher, $late]);

    $this->get('/change-log?q=tea-time')->assertInertia(fn ($page) => $page
        ->where('tabs', [['key' => 'all', 'count' => 2], ['key' => 'vouchers', 'count' => 2], ['key' => 'points', 'count' => 0]])
        ->where('query.q', 'tea-time'));
});

test('the log is read a page at a time; a page past the last shows the last', function () {
    foreach (range(1, ChangeLogQuery::PER_PAGE + 2) as $minute) {
        logChange($this->aina, sprintf('2026-11-01T02:%02d:00Z', $minute), ChangeArea::Messaging, 'messaging.update', ['messaging', 3, null], ['weekly_limit' => [$minute, $minute + 1]]);
    }
    signInToTenant($this->tenant, ['admin']);

    $this->get('/change-log?page=9')->assertInertia(fn ($page) => $page
        ->where('list.page', ['page' => 2, 'lastPage' => 2, 'from' => 26, 'to' => 27, 'total' => 27])
        ->has('list.rows', 2)
        ->where('query.page', 2));
});

test('Open the record goes to its page only for staff who may open it', function () {
    logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Points, 'points.adjust', ['member', '9b1f0a4e-0000-4000-8000-000000000001', 'HH-000123'], ['points' => [null, 200], 'reason' => [null, 'Goodwill']]);
    logChange($this->aina, '2026-11-02T02:00:00Z', ChangeArea::Vouchers, 'voucher.pause', ['voucher', 7, 'Tea-Time 50% Off'], ['status' => ['active', 'paused']]);

    // A Marketer sees no personal data, so no Member's profile.
    signInToTenant($this->tenant, ['marketer']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.0.href', '/vouchers/7')->where('list.rows.1.href', null));

    signInToTenant($this->tenant, ['admin']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.1.href', '/members/9b1f0a4e-0000-4000-8000-000000000001'));

    // Vouchers are the Mobile App's: without it, their changes are not listed at all.
    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->has('list.rows', 1)->where('list.rows.0.subject.type', 'member'));
});

test('another Tenant\'s changes stay theirs', function () {
    Tenant::factory()->create(['id' => 4]);
    $theirs = User::factory()->create(['tenant_id' => 4]);
    test()->travelTo('2026-11-01T02:00:00Z');
    CurrentTenant::run(4, fn () => app(ChangeLog::class)->record($theirs->id, ChangeArea::Messaging, 'messaging.update', ['messaging', 1, null], ['weekly_limit' => [4, 3]]));
    signInToTenant($this->tenant, ['admin']);

    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('tabs', [['key' => 'all', 'count' => 0]])->has('list.rows', 0)->where('staff', []));
});

test('only staff who configure loyalty read the Change Log', function (string $role) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/change-log')->assertForbidden();
    $this->get('/')->assertInertia(fn ($page) => $page->where('nav.changeLog', false));
})->with(['support', 'analyst']);

test('a change that names a record by its ID comes with the record\'s name now, and the tiers\' names', function () {
    enableLoyalty();
    $voucher = makeVoucher(['name' => 'Tea-Time 50% Off']);
    logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Campaigns, 'campaign.update', ['campaign', 5, 'Win Back'], ['voucher_id' => [null, $voucher->id]]);
    logChange($this->aina, '2026-11-01T03:00:00Z', ChangeArea::Rewards, 'reward.update', ['reward', 2, 'RM5 for 500'], ['tiers' => [null, ['GOLD']]]);
    signInToTenant($this->tenant, ['admin']);

    $this->get('/change-log')->assertInertia(fn ($page) => $page
        ->where('names.vouchers', [(string) $voucher->id => 'Tea-Time 50% Off'])
        ->where('names.segments', [])
        ->where('names.tiers.GOLD', 'Gold'));
});

test('Change Tier\'s rows from before the Tiers area was dropped stay in the table but are read no more (HITL 64)', function () {
    $points = logChange($this->aina, '2026-11-02T02:00:00Z', ChangeArea::Points, 'points.adjust', ['member', '9b1f0a4e-0000-4000-8000-000000000001', 'HH-000123'], ['points' => [null, 200], 'reason' => [null, 'Goodwill']]);
    CurrentTenant::run(3, fn () => ChangeLogEntry::query()->insert([
        'tenant_id' => 3, 'user_id' => $this->aina->id, 'area' => 'tiers', 'action' => 'tier.change', 'subject_type' => 'member',
        'subject_id' => '9b1f0a4e-0000-4000-8000-000000000001', 'subject_name' => 'HH-000123', 'details' => '[]', 'recorded_at' => '2026-11-01T02:00:00Z',
    ]));
    signInToTenant($this->tenant, ['admin']);

    $this->get('/change-log')->assertOk()->assertInertia(fn ($page) => $page
        ->where('tabs', [['key' => 'all', 'count' => 1], ['key' => 'points', 'count' => 1]])
        ->where('list.rows.0.id', $points)
        ->has('list.rows', 1));
});

test('Messaging\'s rules open its Messaging Rules tab, and test members its Test Phones tab', function () {
    logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Messaging, 'messaging_settings.update', ['messaging_settings'], ['weekly_limit' => [4, 3]]);
    logChange($this->aina, '2026-11-02T02:00:00Z', ChangeArea::Messaging, 'test_account.add', ['member', '9b1f0a4e-0000-4000-8000-000000000001', 'HH-000123'], ['test_account' => [false, true]]);

    signInToTenant($this->tenant, ['marketer']);
    // A test member was added or removed on Messaging's page, so it opens there, not the Member's profile.
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.0.href', '/messaging/test-phones')->where('list.rows.1.href', '/messaging/rules'));
});

test('a points adjustment\'s reason is free text that may name the Member: only staff who see personal data read it', function () {
    logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Points, 'points.adjust', ['member', '9b1f0a4e-0000-4000-8000-000000000001', 'HH-000123'], ['points' => [null, 200], 'reason' => [null, 'Mei Ling called from 0123456789'], 'balance' => [100, 300]]);

    signInToTenant($this->tenant, ['marketer']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.0.details', [
        ['field' => 'points', 'before' => null, 'after' => 200],
        ['field' => 'balance', 'before' => 100, 'after' => 300],
    ]));

    signInToTenant($this->tenant, ['admin']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('list.rows.0.details.1', ['field' => 'reason', 'before' => null, 'after' => 'Mei Ling called from 0123456789']));
});

test('without the Mobile App, its changes are not listed: Vouchers, Rewards, Referrals and banners', function () {
    $voucher = logChange($this->aina, '2026-11-01T02:00:00Z', ChangeArea::Vouchers, 'voucher.pause', ['voucher', 7, 'Tea-Time 50% Off'], ['status' => ['active', 'paused']]);
    $reward = logChange($this->aina, '2026-11-01T03:00:00Z', ChangeArea::Rewards, 'reward.update', ['reward', 2, 'RM5 for 500'], ['points' => [500, 400]]);
    $referrals = logChange($this->aina, '2026-11-01T04:00:00Z', ChangeArea::Referrals, 'referrals.update', ['referral_rules'], ['yearly_cap' => [10, 5]]);
    $banner = logChange($this->aina, '2026-11-01T05:00:00Z', ChangeArea::Content, 'banner.create', ['banner', 4, 'Raya treats'], ['shown' => [null, true]]);
    $popup = logChange($this->aina, '2026-11-01T06:00:00Z', ChangeArea::Content, 'popup.create', ['popup', 5, 'Hello'], ['shown' => [null, true]]);
    $loyalty = logChange($this->aina, '2026-11-01T07:00:00Z', ChangeArea::Loyalty, 'loyalty.save', ['loyalty_programme', 4, null], ['expiry_months' => [18, 12]]);

    $ids = fn (string $url): array => array_column($this->get($url)->viewData('page')['props']['list']['rows'], 'id');

    signInToTenant($this->tenant, ['admin']);
    expect($ids('/change-log'))->toBe([$loyalty, $popup, $banner, $referrals, $reward, $voucher]);

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    expect($ids('/change-log'))->toBe([$loyalty, $popup])
        ->and($ids('/change-log?area=vouchers'))->toBe([])
        ->and($ids('/change-log?q=Tea-Time'))->toBe([]);
    $this->get('/change-log')->assertInertia(fn ($page) => $page
        ->where('tabs', [['key' => 'all', 'count' => 2], ['key' => 'loyalty', 'count' => 1], ['key' => 'content', 'count' => 1]])
        ->where('list.page.total', 2));
});

test('without the Mobile App, Who lists only the staff who made a change it lists', function () {
    logChange($this->daniel, '2026-11-01T02:00:00Z', ChangeArea::Vouchers, 'voucher.pause', ['voucher', 7, 'Tea-Time 50% Off'], ['status' => ['active', 'paused']]);
    logChange($this->aina, '2026-11-01T03:00:00Z', ChangeArea::Loyalty, 'loyalty.save', ['loyalty_programme', 4, null], ['expiry_months' => [18, 12]]);

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/change-log')->assertInertia(fn ($page) => $page->where('staff', [['value' => (string) $this->aina->id, 'label' => 'Aina Rahman']]));
});

<?php

use App\Customer\Members\Member;
use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| Who a Campaign can reach (CDP v1.1 gaps W6): All Members' Reachable drawer (MB-2), today's live counts, and the
| Reachable Members page (MB-25), from the warehouse's daily replay of the consent history. Broadcast channels are SMS,
| WhatsApp, and push with the Mobile App, by consent, as the Campaign builder's Reach counts them; email is not one.
| Totals only, for everyone with `cdp.view`.
|
| Hungry House's Members today: Aishah and Ahmad on SMS, Farah on SMS and push, Hafiz on push only, Wei on WhatsApp only,
| Mei on SMS and WhatsApp, Ravi on all three, Nora on WhatsApp and push, Lina on email only, Siti with no consent, Jun
| Hao marked Do Not Direct Market by staff, and an anonymised Member, left out. Kopi Corner's Member is never counted.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

function reachScene(Tenant $tenant): void
{
    $member = fn (array $consent = []) => Member::factory()->for($tenant)->withConsent($consent)->create(['created_at' => now()->subMonth()]);
    $member(['sms' => true]);
    $member(['sms' => true]);
    $member(['sms' => true, 'push' => true]);
    $member(['push' => true, 'sms' => false]);
    $member(['whatsapp' => true, 'sms' => false]);
    $member(['sms' => true, 'whatsapp' => true]);
    $member(['sms' => true, 'whatsapp' => true, 'push' => true]);
    $member(['whatsapp' => true, 'push' => true, 'sms' => false]);
    $member(['email' => true, 'sms' => false]);
    $member();
    $dnd = $member(['sms' => true, 'whatsapp' => true]);
    anonymise($member(['sms' => true]));
    Member::factory()->for(Tenant::factory()->create(['id' => 4]))->withConsent(['sms' => true])->create();

    signInToTenant($tenant, ['support']);
    test()->post("/members/{$dnd->id}/do-not-market", ['via' => 'outlet_call'])->assertSessionHasNoErrors();
}

test('the drawer counts each live Member once by the broadcast channels they can get, and why the others cannot be reached', function () {
    reachScene($this->tenant);
    signInToTenant($this->tenant, ['analyst']);

    $drawer = $this->getJson('/members/reachable/channels')->assertOk();

    expect($drawer->json())->toMatchArray([
        'today' => '2026-10-29',
        'push' => true,
        'channels' => ['sms', 'whatsapp', 'push'],
        'members' => 11,
        'reachable' => 8,
        'noConsent' => 1,
        'doNotMarket' => 1,
        'otherChannels' => 1,
    ])->and($drawer->json('combinations'))->toBe([
        ['channels' => ['sms', 'whatsapp', 'push'], 'members' => 1],
        ['channels' => ['sms', 'whatsapp'], 'members' => 1],
        ['channels' => ['sms', 'push'], 'members' => 1],
        ['channels' => ['sms'], 'members' => 2],
        ['channels' => ['whatsapp', 'push'], 'members' => 1],
        ['channels' => ['whatsapp'], 'members' => 1],
        ['channels' => ['push'], 'members' => 1],
    ]);

    // Before the first build the Campaign figures are not known: each channel with its reach only, the channels
    // overlapping.
    expect($drawer->json('performance'))->toMatchArray(['unavailable' => false, 'period' => null])
        ->and($drawer->json('performance.channels'))->toBe([
            ['channel' => 'sms', 'reachable' => 5],
            ['channel' => 'whatsapp', 'reachable' => 4],
            ['channel' => 'push', 'reachable' => 4],
        ]);

    // The Reachable tab, and Marketing's filter on the broadcast channels, count the same Members.
    signInToTenant($this->tenant, ['support']);
    $this->get('/members')->assertInertia(fn ($page) => $page->where('tabs.reachable', 8)->where('reachable', ['sms', 'whatsapp', 'push']));
    $this->get('/members?filter[consent]=sms,whatsapp,push')->assertInertia(fn ($page) => $page->where('list.total', 8));
    $this->get('/members?filter[consent]=whatsapp')->assertInertia(fn ($page) => $page->where('list.total', 4));
});

test('without the Mobile App push is no broadcast channel: SMS with push is SMS, push alone reaches no one', function () {
    reachScene($this->tenant);
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $drawer = $this->getJson('/members/reachable/channels')->assertOk();

    expect($drawer->json())->toMatchArray(['push' => false, 'channels' => ['sms', 'whatsapp'], 'reachable' => 7, 'otherChannels' => 2, 'noConsent' => 1, 'doNotMarket' => 1])
        ->and($drawer->json('combinations'))->toBe([
            ['channels' => ['sms', 'whatsapp'], 'members' => 2],
            ['channels' => ['sms'], 'members' => 3],
            ['channels' => ['whatsapp'], 'members' => 2],
        ])
        ->and($drawer->json('performance.channels'))->toBe([['channel' => 'sms', 'reachable' => 5], ['channel' => 'whatsapp', 'reachable' => 4]]);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('tabs.reachable', 7));
});

test('Marketing\'s No consent leaves out Do Not Direct Market, which has its own filter and chip', function () {
    reachScene($this->tenant);

    $this->get('/members?filter[consent]=none')->assertInertia(fn ($page) => $page->where('list.total', 1)->where('list.rows.0.dnd', false));
    $this->get('/members?filter[consent]=dnd')->assertInertia(fn ($page) => $page->where('list.total', 1)->where('list.rows.0.dnd', true));
    $this->get('/members?filter[consent]=sms,dnd')->assertInertia(fn ($page) => $page->where('list.total', 6));
});

/**
 * 28 days to 28 Oct, from 1 Oct; the day before it 30 Sep; the period before 3 to 30 Sep.
 */
function reachHistoryScene(): void
{
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::reachableDaily(3, [
        '2026-09-02' => ['sms' => 5],
        '2026-09-30' => ['sms' => 8, 'push' => 1, 'sms+push' => 1, 'whatsapp' => 2, 'sms+whatsapp' => 3],
        '2026-10-28' => ['sms' => 10, 'push' => 2, 'sms+push' => 3, 'whatsapp' => 1, 'sms+whatsapp+push' => 4, 'whatsapp+push' => 2],
    ]);
    WarehouseMarts::reachableDaily(4, ['2026-10-28' => ['sms' => 999]]);
    WarehouseMarts::lifecycleDaily(3, ['2026-10-28' => ['active' => 20, 'dormant' => 5], '2026-09-30' => ['active' => 18]]);
}

test('the Reachable Members page reads the period\'s last day against the day before it, beside Total Members, and by broadcast channel', function () {
    reachHistoryScene();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/members/reachable?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Members/Reachable')
        ->where('unavailable', false)
        ->where('push', true)
        ->where('reading.now', 22)
        ->where('reading.before', 15)
        ->where('reading.series.reachable', fn ($values) => count($values) === 28 && $values[27] === 22 && $values[0] === 0)
        ->where('reading.series.total', fn ($values) => $values[27] === 25)
        ->where('reading.previous', fn ($values) => count($values) === 28 && $values[27] === 15)
        // A Member on several is on each, so the channels add up to more than the reachable.
        ->where('reading.breakdown.channel', [
            ['key' => 'sms', 'now' => 17, 'before' => 12],
            ['key' => 'whatsapp', 'now' => 7, 'before' => 5],
            ['key' => 'push', 'now' => 11, 'before' => 2],
        ]));
});

test('without the Mobile App the page counts SMS and WhatsApp, and push alone reaches no one', function () {
    reachHistoryScene();
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->get('/members/reachable?period=28')->assertInertia(fn ($page) => $page
        ->where('push', false)
        ->where('reading.now', 20)
        ->where('reading.before', 14)
        ->where('reading.breakdown.channel', [['key' => 'sms', 'now' => 17, 'before' => 12], ['key' => 'whatsapp', 'now' => 7, 'before' => 5]]));
});

test('before the first build the page says so and still opens', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/members/reachable')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Members/Reachable')
        ->where('asOf', null)
        ->where('period', null)
        ->missing('reading'));
});

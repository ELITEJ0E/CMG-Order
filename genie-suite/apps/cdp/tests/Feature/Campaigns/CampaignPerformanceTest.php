<?php

use App\Campaigns\Campaign;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Campaign Performance and its five figure pages (CDP prototype v1.1 `campaign-performance.html`, the figure pages'
| `campaign-trends.js`; K9): what the Campaigns and Automations that sent in the chosen dates did, by their send day,
| against the period before; Overall ROI as HITL 93 has it. Analytics, read-only for everyone with `cdp.view`.
|
| The figures below, as of 28 Oct 2026, over the last 28 days (1 to 28 Oct; before, 3 to 30 Sep):
| - Win Back (a Campaign, SMS and WhatsApp), sent 20 Oct: RM 60 in sales, RM 5 Voucher discount and RM 1 paid by a
|   cash voucher, RM 0.16 messaging, 200 points at 1 sen each (the default programme): cost 600 + 16 + 200 = 816 sen.
|   It messaged three Members: m-1 by SMS, who ordered; m-2 by WhatsApp; m-3 by SMS, who opted out.
| - Tea Time (an Announcement), sent 21 Oct: no sales, RM 0.08 messaging. It messaged m-4 by SMS, who ordered; an
|   Announcement asks for no order, so m-4 is not in the Response Rate.
| - Welcome (an Automation): a run on 10 Oct, RM 30 in sales, RM 0.24 messaging; m-5 messaged, who ordered. A run on
|   20 Sep, in the period before: RM 10 in sales, RM 0.08 messaging; m-6 messaged, who did not order.
| - Another Tenant's rows, never shown.
|
| Now: sales 6000 + 3000 = 9000; cost 816 + 8 + 24 = 848; ROI (9000 − 848) / 848. Members Messaged 5; Response Rate
| of the four asked (m-1, m-2, m-3, m-5), two ordered: 0.5. Before: sales 1000, cost 8, ROI 992 / 8 = 124; rate 0 / 1.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    $this->travelTo('2026-10-29T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

/**
 * Win Back, Tea Time and Welcome, and their rows in the marts, as the header has them.
 *
 * @return array{winBack: Campaign, teaTime: Campaign, welcome: int, segment: int}
 */
function performanceScene(): array
{
    lapsingMember(test()->tenant);
    test()->post('/campaigns/launch', winBackPlan(['name' => 'Win Back']))->assertSessionHasNoErrors();
    $winBack = lastBuilt();
    test()->post('/campaigns/launch', winBackPlan(['name' => 'Tea Time', 'leave_out_recent' => false]))->assertSessionHasNoErrors();
    $teaTime = lastBuilt();
    CurrentTenant::run(3, fn () => $teaTime->update(['goal' => 'announcement']));
    $welcome = automation('welcome', ['name' => 'Welcome', 'first_fired_at' => '2026-09-20T02:00:00Z'])->id;
    [$a, $b] = [$winBack->broadcasts()->value('id'), $teaTime->broadcasts()->value('id')];

    WarehouseMarts::campaignResult(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'sent_on' => '2026-10-20', 'orders' => 3, 'sales' => 6000, 'voucher_discount' => 500, 'cash_voucher_paid' => 100, 'messaging_cost' => 16, 'points_given' => 200]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'campaign_id' => $teaTime->id, 'broadcast_id' => $b, 'sent_on' => '2026-10-21', 'messaging_cost' => 8]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $welcome, 'automation_run_id' => 1, 'sent_on' => '2026-10-10', 'orders' => 1, 'sales' => 3000, 'messaging_cost' => 24]);
    WarehouseMarts::campaignResult(['tenant_id' => 3, 'automation_id' => $welcome, 'automation_run_id' => 2, 'sent_on' => '2026-09-20', 'orders' => 1, 'sales' => 1000, 'messaging_cost' => 8]);
    WarehouseMarts::campaignResult(['tenant_id' => 9, 'campaign_id' => $winBack->id, 'broadcast_id' => 999, 'sent_on' => '2026-10-20', 'sales' => 99999, 'messaging_cost' => 999]);

    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'member_id' => 'm-1', 'broadcast_id' => $a, 'first_ordered_on' => '2026-10-21']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'member_id' => 'm-2', 'broadcast_id' => $a, 'channel' => 'whatsapp']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'member_id' => 'm-3', 'broadcast_id' => $a, 'opted_out' => true]);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => $teaTime->id, 'member_id' => 'm-4', 'broadcast_id' => $b, 'messaged_on' => '2026-10-21', 'first_ordered_on' => '2026-10-22']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $welcome, 'member_id' => 'm-5', 'broadcast_id' => 70, 'messaged_on' => '2026-10-10', 'first_ordered_on' => '2026-10-11']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => $welcome, 'member_id' => 'm-6', 'broadcast_id' => 69, 'messaged_on' => '2026-09-20']);
    WarehouseMarts::campaignMember(['tenant_id' => 9, 'campaign_id' => $winBack->id, 'member_id' => 'm-9', 'broadcast_id' => 999]);

    // Win Back's orders by the channel that brought them: RM 30 by SMS, RM 20 by WhatsApp, RM 10 by its Voucher alone.
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'pos_order_id' => 'o-1', 'channel' => 'sms', 'gross' => 3000, 'sales' => 3000, 'voucher_discount' => 300, 'cash_voucher_paid' => 100]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'pos_order_id' => 'o-2', 'channel' => 'whatsapp', 'gross' => 2000, 'sales' => 2000, 'voucher_discount' => 200]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'pos_order_id' => 'o-3', 'channel' => null, 'credited_by' => 'voucher', 'gross' => 1000, 'sales' => 1000]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'status' => 'sent', 'deliveries' => 2, 'cost' => 16]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $winBack->id, 'broadcast_id' => $a, 'channel' => 'whatsapp', 'status' => 'delivered', 'deliveries' => 1]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $teaTime->id, 'broadcast_id' => $b, 'status' => 'sent', 'deliveries' => 1, 'cost' => 8, 'day' => '2026-10-21']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => $teaTime->id, 'broadcast_id' => $b, 'status' => 'failed', 'reason' => 'invalid', 'deliveries' => 1, 'day' => '2026-10-21']);

    return ['winBack' => $winBack, 'teaTime' => $teaTime, 'welcome' => $welcome, 'segment' => lapsingSegment()->id];
}

/**
 * A breakdown's rows by key.
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, array<string, mixed>>
 */
function rowsByKey(array $rows): array
{
    return array_column($rows, null, 'key');
}

test('the page has the four figures against the period before, from the sends in the dates, the Tenant\'s own', function () {
    performanceScene();

    $props = $this->get('/campaigns/performance?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Campaigns/Performance')
        ->where('unavailable', false)
        ->where('asOf', '2026-10-28')
        ->where('period.start', '2026-10-01')
        ->where('hasCampaigns', true)
        ->where('mobileApp', true)
        ->where('canManage', true))->viewData('page')['props'];
    $now = $props['performance']['now'];
    $before = $props['performance']['before'];

    expect($now)->toMatchArray([
        'sends' => 3, 'messaged' => 5, 'asked' => 4, 'ordered' => 2, 'optOuts' => 1, 'rate' => 0.5,
        // 9000 in sales; 600 in Voucher discount, cash vouchers' included; 16 + 8 + 24 messaging; 200 points at 1 sen.
        'sales' => 9000, 'discount' => 600, 'messaging' => 48, 'points' => 200, 'cost' => 848,
    ])
        ->and($now['roi'])->toEqualWithDelta((9000 - 848) / 848, 1e-9)
        // (9000 − 48) / 48, and (9000 − 600) / 600.
        ->and($now['messagingRoi'])->toEqualWithDelta(8952 / 48, 1e-9)
        ->and($now['voucherRoi'])->toEqualWithDelta(8400 / 600, 1e-9)
        ->and($before)->toMatchArray(['messaged' => 1, 'asked' => 1, 'ordered' => 0, 'rate' => 0, 'sales' => 1000, 'cost' => 8, 'roi' => 124])
        ->and($props['performance']['spark']['sales'][8])->toBeNull()
        // A running total: Welcome's RM 30 from 10 Oct, Win Back's RM 60 added on 20 Oct.
        ->and($props['performance']['spark']['sales'][9])->toBe(3000)
        ->and($props['performance']['spark']['sales'][19])->toBe(9000)
        ->and($props['performance']['spark']['sales'][27])->toBe(9000);
});

test('Cost and Sales and Top 5 Performers have each Campaign and Automation with sales or cost, with its ROI', function () {
    ['winBack' => $winBack, 'teaTime' => $teaTime, 'welcome' => $welcome] = performanceScene();

    $outreach = rowsByKey($this->get('/campaigns/performance?period=28')->viewData('page')['props']['performance']['outreach']);

    expect(array_keys($outreach))->toEqualCanonicalizing(["c{$winBack->id}", "c{$teaTime->id}", "a{$welcome}"])
        ->and($outreach["c{$winBack->id}"])->toMatchArray(['name' => 'Win Back', 'automation' => false, 'href' => "/campaigns/{$winBack->id}", 'sales' => 6000, 'cost' => 816])
        ->and($outreach["c{$winBack->id}"]['roi'])->toEqualWithDelta((6000 - 816) / 816, 1e-9)
        // No sales for its cost: all of it lost (HITL 93).
        ->and($outreach["c{$teaTime->id}"])->toMatchArray(['sales' => 0, 'cost' => 8, 'roi' => -1])
        // (3000 − 24) / 24.
        ->and($outreach["a{$welcome}"])->toMatchArray(['name' => 'Welcome', 'automation' => true, 'href' => "/automations/{$welcome}", 'sales' => 3000, 'cost' => 24, 'roi' => 124]);
});

test('Cost Breakdown splits messaging by Campaign channel with the Automations as one, and Messaging Channels has the Campaign sends by channel', function () {
    performanceScene();

    $performance = $this->get('/campaigns/performance?period=28')->viewData('page')['props']['performance'];
    $channels = rowsByKey(array_map(fn (array $row): array => ['key' => $row['channel'], ...$row], $performance['channels']));

    expect($performance['messaging'])->toBe(['whatsapp' => 0, 'sms' => 24, 'push' => 0, 'automations' => 24])
        // Win Back's m-1 and m-3 and Tea Time's m-4 by SMS: three messages went out, RM 0.16 + RM 0.08; of the two
        // asked, m-1 ordered; m-3 opted out.
        ->and($channels['sms'])->toMatchArray(['messaged' => 3, 'sent' => 3, 'asked' => 2, 'ordered' => 1, 'rate' => 0.5, 'messaging' => 24, 'optOuts' => 1])
        ->and($channels['whatsapp'])->toMatchArray(['messaged' => 1, 'sent' => 1, 'asked' => 1, 'ordered' => 0, 'rate' => 0, 'messaging' => 0])
        ->and($channels['push'])->toMatchArray(['messaged' => 0, 'sent' => 0, 'rate' => null]);
});

test('All Members\' Reachable drawer has the same Campaign sends by broadcast channel, SMS, WhatsApp and push, over the default period', function () {
    performanceScene();

    $drawer = $this->getJson('/members/reachable/channels')->assertOk()->json('performance');

    expect($drawer['unavailable'])->toBeFalse()
        ->and($drawer['period']['days'])->toBe(28)
        ->and(array_column($drawer['channels'], 'channel'))->toBe(['sms', 'whatsapp', 'push'])
        ->and($drawer['channels'][0])->toMatchArray(['messaged' => 3, 'sent' => 3, 'asked' => 2, 'ordered' => 1, 'rate' => 0.5, 'messaging' => 24, 'optOuts' => 1])
        ->and($drawer['channels'][1])->toMatchArray(['messaged' => 1, 'sent' => 1, 'asked' => 1, 'ordered' => 0, 'rate' => 0, 'messaging' => 0])
        ->and($drawer['channels'][2])->toMatchArray(['messaged' => 0, 'sent' => 0, 'rate' => null]);
});

test('with nothing sent before the period there is no comparison, and the previous period counts only when it sent', function () {
    performanceScene();

    WarehouseMarts::refresh('2026-11-27');
    $props = $this->get('/campaigns/performance?period=28')->viewData('page')['props'];

    // 31 Oct to 27 Nov sent nothing; 3 to 30 Oct did: the figures are zero, the period before has them.
    expect($props['performance']['now'])->toMatchArray(['sends' => 0, 'messaged' => 0, 'sales' => 0, 'roi' => null, 'rate' => null])
        ->and($props['performance']['before']['sales'])->toBe(9000)
        ->and($props['performance']['outreach'])->toBe([]);

    WarehouseMarts::refresh('2026-10-12');
    // 15 Sep to 12 Oct: Welcome's two runs; before, 18 Aug to 14 Sep, nothing went out, so no comparison.
    expect($this->get('/campaigns/performance?period=28')->viewData('page')['props']['performance']['before'])->toBeNull();
});

test('Overall ROI\'s page has every figure point by point, in the period before, and its breakdown by Campaign, type, goal and channel', function () {
    ['winBack' => $winBack, 'teaTime' => $teaTime, 'welcome' => $welcome] = performanceScene();

    $props = $this->get('/campaigns/performance/overall-roi?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Campaigns/Measure')
        ->where('measure', 'overall-roi')
        ->where('parts', ['outreach', 'type', 'goal', 'channel'])
        ->where('reading.average', null))->viewData('page')['props'];
    $reading = $props['reading'];
    $outreach = rowsByKey($reading['breakdown']['outreach']);
    $types = rowsByKey($reading['breakdown']['type']);
    $goals = rowsByKey($reading['breakdown']['goal']);
    $channels = rowsByKey($reading['breakdown']['channel']);

    expect($reading['series']['sales'][9])->toBe(3000)
        ->and($reading['series']['sales'][19])->toBe(6000)
        ->and($reading['series']['sales'][20])->toBe(0)
        // 20 Oct: (6000 − 816) / 816; 21 Oct, Tea Time alone: −1; a day with nothing sent has none.
        ->and($reading['series']['roi'][19])->toEqualWithDelta(5184 / 816, 1e-9)
        ->and($reading['series']['roi'][20])->toBe(-1.0)
        ->and($reading['series']['roi'][0])->toBeNull()
        // 20 Sep is the 18th day of 3 to 30 Sep.
        ->and($reading['previous']['sales'][17])->toBe(1000)
        ->and($outreach["c{$winBack->id}"])->toMatchArray(['name' => 'Win Back', 'href' => "/campaigns/{$winBack->id}"])
        ->and($outreach["c{$winBack->id}"]['now']['roi'])->toEqualWithDelta(5184 / 816, 1e-9)
        ->and($outreach["c{$winBack->id}"]['before'])->toMatchArray(['sales' => 0, 'roi' => null])
        ->and($outreach["a{$welcome}"]['before']['roi'])->toBe(124.0)
        ->and(array_keys($types))->toBe(['once', 'automation'])
        // Win Back and Tea Time: (6000 − 824) / 824.
        ->and($types['once']['now']['roi'])->toEqualWithDelta(5176 / 824, 1e-9)
        ->and($goals)->toHaveKeys(['win_back', 'announcement', 'other_automations'])
        ->and($goals['announcement']['now']['messaged'])->toBe(1)
        // The rows add up: SMS RM 30, WhatsApp RM 20, the Voucher alone RM 10 with Win Back's points, the Automations.
        ->and(array_map(fn (array $row): int => $row['now']['sales'], $channels))->toBe(['sms' => 3000, 'whatsapp' => 2000, 'offer' => 1000, 'automations' => 3000])
        ->and($channels['offer']['now'])->toMatchArray(['discount' => 0, 'messaging' => 0, 'points' => 200, 'cost' => 200])
        ->and($channels['sms']['now'])->toMatchArray(['discount' => 400, 'messaging' => 24, 'cost' => 424]);
});

test('Members Messaged breaks down by Segment, an Automation\'s Members by its trigger', function () {
    ['segment' => $segment] = performanceScene();

    $segments = rowsByKey($this->get('/campaigns/performance/members-messaged?period=28')->viewData('page')['props']['reading']['breakdown']['segment']);

    expect(array_map(fn (array $row): int => $row['now']['messaged'], $segments))->toEqualCanonicalizing(["s{$segment}" => 4, 't:welcome' => 1])
        ->and($segments["s{$segment}"]['name'])->toBe('Lapsing')
        ->and($segments['t:welcome']['before']['messaged'])->toBe(1);
});

test('Response Rate has its Average of All, the last 364 days\' rate', function () {
    performanceScene();

    // m-1, m-2, m-3, m-5 and m-6 were asked for an order; m-1 and m-5 ordered.
    $this->get('/campaigns/performance/response-rate?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.average', 0.4)
        ->where('reading.now.rate', 0.5));
});

test('Total Cost breaks down by its kinds; without the Mobile App there is no Voucher discount row', function () {
    performanceScene();

    $costs = fn (): array => array_map(fn (array $row): int => $row['now']['cost'], rowsByKey($this->get('/campaigns/performance/total-cost?period=28')->viewData('page')['props']['reading']['breakdown']['cost']));

    expect($costs())->toBe(['messaging' => 48, 'discount' => 600, 'points' => 200]);

    signInToTenant($this->tenant, ['marketer'], ['cdp']);

    expect($costs())->toBe(['messaging' => 48, 'points' => 200]);
    $this->get('/campaigns/performance/total-cost?period=28')->assertInertia(fn ($page) => $page->where('mobileApp', false));
});

test('Compare campaigns offers the Campaigns that have sent and the Automations that have run, and draws up to four of the Tenant\'s', function () {
    ['winBack' => $winBack, 'teaTime' => $teaTime, 'welcome' => $welcome] = performanceScene();
    $this->post('/campaigns/drafts', winBackPlan(['name' => 'Not Sent', 'when' => null, 'step' => 3]));

    $props = $this->get("/campaigns/performance/attributable-sales?period=28&with=c{$winBack->id},a{$welcome},c99999,x1,c{$winBack->id}")->viewData('page')['props'];

    expect(array_column($props['compareWith'], 'key'))->toBe(["c{$teaTime->id}", "c{$winBack->id}", "a{$welcome}"])
        ->and($props['compareWith'][1])->toMatchArray(['name' => 'Win Back', 'automation' => false, 'from' => '2026-10-29'])
        ->and(array_column($props['compared'], 'key'))->toBe(["c{$winBack->id}", "a{$welcome}"])
        ->and($props['compared'][0]['series']['sales'][19])->toBe(6000)
        ->and($props['compared'][1]['series']['sales'][19])->toBe(0)
        ->and($props['compared'][1]['series']['sales'][9])->toBe(3000)
        // A rate where it asked nobody is a gap.
        ->and($props['compared'][1]['series']['rate'][19])->toBeNull();

    // The period's Previous Year beside a pick: both hold.
    $both = $this->get("/campaigns/performance/attributable-sales?compare=year&with=c{$winBack->id}")->viewData('page')['props'];
    expect($both['period']['compare']['mode'])->toBe('year')
        ->and(array_column($both['compared'], 'key'))->toBe(["c{$winBack->id}"]);

    // An older link, with the picks in `compare`, still opens them, compared with the period before.
    $old = $this->get("/campaigns/performance/attributable-sales?compare=c{$winBack->id},a{$welcome}")->viewData('page')['props'];
    expect($old['period']['compare']['mode'])->toBe('previous')
        ->and(array_column($old['compared'], 'key'))->toBe(["c{$winBack->id}", "a{$welcome}"]);
});

test('everyone with cdp.view sees it, read-only; an unknown figure is not found', function () {
    performanceScene();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/campaigns/performance')->assertOk()->assertInertia(fn ($page) => $page->where('canManage', false));
    $this->get('/campaigns/performance/overall-roi')->assertOk();
    $this->get('/campaigns/performance/gross-profit')->assertNotFound();
});

test('with no Campaign yet the page says so, and when the warehouse cannot be read it still opens', function () {
    $this->get('/campaigns/performance')->assertOk()->assertInertia(fn ($page) => $page->where('hasCampaigns', false)->where('performance.now.sends', 0));

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get('/campaigns/performance')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->missing('performance'));
    $this->get('/campaigns/performance/overall-roi')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->missing('reading'));
});

<?php

use App\Models\Tenant;
use App\Warehouse\LifecycleHistory;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Member Trends' figure pages (CDP hi-fi v1.0 `members-total.html` … `went-quiet.html`; HITL 3 group A, A2): each
| figure day by day in the period and the one before, the lines beside it, and its breakdown, counted as the cards are.
| The period is the 28 days to 28 Oct, from 1 Oct; the day before it 30 Sep; the period before 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
});

/**
 * A Member's profile and their stage periods, each `[stage, started_on, ended_on|null]`.
 *
 * @param  array<string, mixed>  $facts
 * @param  list<array{0: string, 1: string, 2: string|null}>  $periods
 */
function memberWithStages(array $facts, array $periods): string
{
    $member = WarehouseMarts::profile(['tenant_id' => 3, ...$facts])['member_id'];

    foreach ($periods as [$stage, $from, $to]) {
        WarehouseMarts::stagePeriod(['tenant_id' => 3, 'member_id' => $member, 'stage' => $stage, 'started_on' => $from, 'ended_on' => $to]);
    }

    return $member;
}

/**
 * Five Members, one for each way the base moves:
 * - A went quiet in the dates: Active on 30 Sep, Lapsing on 28 Oct;
 * - B came back: went quiet in the period before (10 Sep), back on 10 Oct;
 * - C joined on 5 Oct and ordered on 12 Oct;
 * - D joined in March and placed a first order on 20 Oct;
 * - E joined on 10 Sep and never visited.
 */
function fiveMembers(): void
{
    memberWithStages(['tier' => null, 'main_channel' => 'pos', 'usual_gap_days' => 6.4, 'join_source' => 'pos', 'joined_outlet_id' => 'OUT-1', 'joined_on' => '2026-01-05'],
        [['active', '2026-01-05', '2026-10-15'], ['lapsing', '2026-10-16', null]]);
    memberWithStages(['tier' => 'GOLD', 'main_channel' => 'app', 'usual_gap_days' => 20, 'join_source' => 'app', 'joined_outlet_id' => 'OUT-2', 'joined_on' => '2026-02-01'],
        [['active', '2026-02-01', '2026-09-09'], ['lapsing', '2026-09-10', '2026-10-09'], ['active', '2026-10-10', null]]);
    memberWithStages(['tier' => null, 'main_channel' => 'mini_program', 'join_source' => 'mini_program', 'joined_outlet_id' => 'OUT-1', 'first_channel' => 'mini_program', 'joined_on' => '2026-10-05'],
        [['never_visited', '2026-10-05', '2026-10-11'], ['active', '2026-10-12', null]]);
    memberWithStages(['tier' => 'SILVER', 'main_channel' => 'app', 'usual_gap_days' => 40, 'join_source' => 'app', 'joined_outlet_id' => 'OUT-2', 'joined_on' => '2026-03-01'],
        [['never_visited', '2026-03-01', '2026-10-19'], ['active', '2026-10-20', null]]);
    memberWithStages(['tier' => null, 'join_source' => 'pos', 'joined_outlet_id' => 'OUT-2', 'joined_on' => '2026-09-10'],
        [['never_visited', '2026-09-10', null]]);

    // The same Members as the stage history counts them a day at a time.
    WarehouseMarts::lifecycleDaily(3, [
        '2026-09-30' => ['active' => 1, 'lapsing' => 1, 'never_visited' => 2],
        '2026-10-28' => ['active' => 3, 'lapsing' => 1, 'never_visited' => 1],
    ]);
    foreach ([
        ['2026-09-10', null, 'never_visited'], ['2026-09-10', 'active', 'lapsing'], ['2026-10-05', null, 'never_visited'],
        ['2026-10-10', 'lapsing', 'active'], ['2026-10-12', 'never_visited', 'active'], ['2026-10-16', 'active', 'lapsing'],
        ['2026-10-20', 'never_visited', 'active'],
    ] as [$date, $from, $to]) {
        WarehouseMarts::stageMove(['tenant_id' => 3, 'business_date' => $date, 'from_stage' => $from, 'to_stage' => $to, 'members' => 1]);
    }
}

test('a stock reads its last day against the day before the period, and splits by tier in the programme\'s order, no tier at the lowest', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/members-total?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Measure')
        ->where('measure', 'members-total')
        ->where('parts', ['tier', 'stage', 'joinSource'])
        ->where('reading.now', 5)
        ->where('reading.before', 4)
        ->where('period.points', fn ($points) => count($points) === 28 && $points[0]['start'] === '2026-10-01' && $points[27]['end'] === '2026-10-28')
        ->where('reading.series.total', fn ($total) => count($total) === 28 && $total[27] === 5)
        // New Members beside it: C joined on 5 Oct, the period's fifth day.
        ->where('reading.series.new.4', 1)
        ->where('reading.previous', fn ($total) => count($total) === 28 && $total[27] === 4)
        ->where('reading.breakdown.tier', [
            ['key' => 'BRONZE', 'now' => 3, 'before' => 2],
            ['key' => 'SILVER', 'now' => 1, 'before' => 1],
            ['key' => 'GOLD', 'now' => 1, 'before' => 1],
            ['key' => 'PLATINUM', 'now' => 0, 'before' => 0],
        ])
        ->where('reading.breakdown.stage', [
            ['key' => 'active', 'now' => 3, 'before' => 1],
            ['key' => 'lapsing', 'now' => 1, 'before' => 1],
            ['key' => 'at_risk', 'now' => 0, 'before' => 0],
            ['key' => 'dormant', 'now' => 0, 'before' => 0],
            ['key' => 'never_visited', 'now' => 1, 'before' => 2],
        ])
        ->where('reading.breakdown.joinSource', [
            ['key' => 'app', 'now' => 2, 'before' => 2],
            ['key' => 'mini_program', 'now' => 1, 'before' => 0],
            ['key' => 'pos', 'now' => 2, 'before' => 2],
        ])
        ->where('tierNames.BRONZE', 'Bronze'));
});

test('over 91 days a line draws 13 weeks counted back from the last day: a headcount on each week\'s last day, a flow its days added up (HITL 54)', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);

    // From 30 Jul: week 8 ends on 30 Sep, week 12 on 28 Oct; the joins on 10 Sep and 5 Oct are in weeks 6 and 9.
    $this->get('/lifecycle/members-total?period=91')->assertOk()->assertInertia(fn ($page) => $page
        ->where('period.interval', 'week')
        ->where('period.points.0', ['start' => '2026-07-30', 'end' => '2026-08-05'])
        ->where('period.points.12', ['start' => '2026-10-22', 'end' => '2026-10-28'])
        ->where('reading.series.total', fn ($total) => count($total) === 13 && $total[8] === 4 && $total[12] === 5)
        ->where('reading.series.new', fn ($new) => $new[6] === 1 && $new[9] === 1 && $new->sum() === 2)
        ->where('reading.previous', fn ($total) => count($total) === 13));
});

test('Active Members weighs each part by its Members, and its Movement adds up: start, new, first order and came back, less went quiet', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/active-members?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 3)
        ->where('reading.before', 1)
        ->where('reading.breakdown.tier.0', ['key' => 'BRONZE', 'now' => 1, 'before' => 1, 'weight' => 3])
        // Rhythms by the rules' whole days: 6.4 days is Weekly, 20 Monthly, 40 Occasional, none Not known yet.
        ->where('reading.breakdown.rhythm', [
            ['key' => 'weekly', 'now' => 0, 'before' => 1, 'weight' => 1],
            ['key' => 'fortnightly', 'now' => 0, 'before' => 0, 'weight' => 0],
            ['key' => 'monthly', 'now' => 1, 'before' => 0, 'weight' => 1],
            ['key' => 'occasional', 'now' => 1, 'before' => 0, 'weight' => 1],
            ['key' => 'not_known_yet', 'now' => 1, 'before' => 0, 'weight' => 2],
        ])
        ->where('reading.breakdown.movement', [
            ['key' => 'start', 'now' => 1, 'before' => 2],
            ['key' => 'new', 'now' => 1, 'before' => 0],
            ['key' => 'first', 'now' => 1, 'before' => 0],
            ['key' => 'back', 'now' => 1, 'before' => 0, 'base' => 1],
            ['key' => 'quiet', 'now' => 1, 'before' => 1, 'base' => 1],
            ['key' => 'end', 'now' => 3, 'before' => 1],
        ]));

    $this->get('/lifecycle/active-rate?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 0.6)
        ->where('reading.before', 0.25)
        ->where('reading.series.activeRate.27', 0.6)
        // A tier with nobody on it has no rate.
        ->where('reading.breakdown.tier.3', ['key' => 'PLATINUM', 'now' => null, 'before' => null, 'weight' => 0]));
});

test('Came Back and Went Quiet count the moves in the dates, as their line does', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/came-back?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 1)
        ->where('reading.before', 0)
        ->where('reading.series.cameBack.9', 1)
        ->where('reading.breakdown.from.0', ['key' => 'lapsing', 'now' => 1, 'before' => 0])
        ->where('reading.breakdown.tier.2', ['key' => 'GOLD', 'now' => 1, 'before' => 0]));

    $this->get('/lifecycle/went-quiet?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 1)
        ->where('reading.before', 1)
        ->where('reading.series.wentQuiet.15', 1)
        // B went quiet on 10 Sep, the period before's eighth day.
        ->where('reading.previous.7', 1)
        ->where('reading.breakdown.to.0', ['key' => 'lapsing', 'now' => 1, 'before' => 1])
        ->where('reading.breakdown.channel', [
            ['key' => 'app', 'now' => 0, 'before' => 1],
            ['key' => 'pos', 'now' => 1, 'before' => 0],
        ]));

    $this->get('/lifecycle/new-members?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 1)
        ->where('reading.before', 1)
        ->where('reading.breakdown.outlet', [['key' => 'OUT-1', 'now' => 1, 'before' => 0], ['key' => 'OUT-2', 'now' => 0, 'before' => 1]])
        // E never ordered: no first order's channel.
        ->where('reading.breakdown.firstChannel', [['key' => '', 'now' => 0, 'before' => 1], ['key' => 'mini_program', 'now' => 1, 'before' => 0]]));
});

test('a Member who went quiet and came back inside the dates counts in both, their line\'s sum, and Movement still adds up', function () {
    fiveMembers();
    // F: Active from June, quiet on 5 Oct, back on 20 Oct: Active at both ends.
    memberWithStages(['tier' => 'GOLD', 'main_channel' => 'pos', 'join_source' => 'pos', 'joined_on' => '2026-06-01'],
        [['active', '2026-06-01', '2026-10-04'], ['lapsing', '2026-10-05', '2026-10-19'], ['active', '2026-10-20', null]]);
    WarehouseMarts::stageMove(['tenant_id' => 3, 'business_date' => '2026-10-05', 'from_stage' => 'active', 'to_stage' => 'lapsing', 'members' => 1]);
    WarehouseMarts::stageMove(['tenant_id' => 3, 'business_date' => '2026-10-20', 'from_stage' => 'lapsing', 'to_stage' => 'active', 'members' => 1]);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/came-back?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 2)
        // The line adds up to the figure.
        ->where('reading.series.cameBack', fn ($series) => array_sum($series->all()) === 2)
        ->where('reading.breakdown.tier.2', ['key' => 'GOLD', 'now' => 2, 'before' => 0]));
    $this->get('/lifecycle/went-quiet?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 2)
        ->where('reading.series.wentQuiet', fn ($series) => array_sum($series->all()) === 2));

    // Active on 30 Sep: A and F; on 28 Oct: B, C, D and F. In: C new, D first, B and F back; out: A and F quiet.
    $this->get('/lifecycle/active-members?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.breakdown.movement', fn ($rows) => collect($rows)->pluck('now', 'key')->all() === [
            'start' => 2, 'new' => 1, 'first' => 1, 'back' => 2, 'quiet' => 2, 'end' => 4,
        ]));
});

test('Lapsing reads its last day against the day before the dates, by tier and preferred order channel', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);

    // A lapsed on 16 Oct; on 30 Sep only B was Lapsing.
    $this->get('/lifecycle/lapsing?period=28')->assertInertia(fn ($page) => $page
        ->where('parts', ['tier', 'channel'])
        ->where('reading.now', 1)
        ->where('reading.before', 1)
        ->where('reading.series.lapsing.27', 1)
        ->where('reading.series.wentQuiet.15', 1)
        ->where('reading.series.cameBack.9', 1)
        ->where('reading.previous.27', 1)
        ->where('reading.breakdown.tier', [
            ['key' => 'BRONZE', 'now' => 1, 'before' => 0],
            ['key' => 'SILVER', 'now' => 0, 'before' => 0],
            ['key' => 'GOLD', 'now' => 0, 'before' => 1],
            ['key' => 'PLATINUM', 'now' => 0, 'before' => 0],
        ])
        ->where('reading.breakdown.channel', fn ($rows) => collect($rows)->firstWhere('key', 'pos') === ['key' => 'pos', 'now' => 1, 'before' => 0]
            && collect($rows)->firstWhere('key', 'app') === ['key' => 'app', 'now' => 0, 'before' => 1]));
});

test('the lines Compare with sets beside each figure, the rates over the pool of the day before', function () {
    fiveMembers();
    // The pools the daily rates divide by: on 9 Oct B was Lapsing; on 15 Oct A, B and C were Active.
    WarehouseMarts::lifecycleDaily(3, [
        '2026-10-09' => ['active' => 1, 'lapsing' => 1, 'never_visited' => 3],
        '2026-10-15' => ['active' => 3, 'never_visited' => 2],
    ]);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/active-members?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.series.activeRate.27', 0.6)
        ->where('reading.series.new.4', 1)
        ->where('reading.series.cameBack.9', 1)
        ->where('reading.series.wentQuiet.15', 1)
        ->where('reading.breakdown.channel', fn ($rows) => collect($rows)->firstWhere('key', 'app') === ['key' => 'app', 'now' => 2, 'before' => 0, 'weight' => 2]));

    $this->get('/lifecycle/active-rate?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.series.active.27', 3)
        ->where('reading.series.total.27', 5)
        // No tier is the lowest: C of A, C and E now; A of A and E on 30 Sep (C had not joined).
        ->where('reading.breakdown.tier.0', ['key' => 'BRONZE', 'now' => 1 / 3, 'before' => 0.5, 'weight' => 3]));

    $this->get('/lifecycle/came-back?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.series.cameBackRate.9', 1)
        ->where('reading.series.wentQuiet.15', 1)
        ->where('reading.series.new.4', 1)
        // B's usual gap of 20 days is Monthly.
        ->where('reading.breakdown.rhythm.2', ['key' => 'monthly', 'now' => 1, 'before' => 0]));

    $this->get('/lifecycle/went-quiet?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.series.wentQuietRate.15', 1 / 3)
        ->where('reading.series.cameBack.9', 1)
        ->where('reading.breakdown.tier.0', ['key' => 'BRONZE', 'now' => 1, 'before' => 0])
        ->where('reading.breakdown.tier.2', ['key' => 'GOLD', 'now' => 0, 'before' => 1])
        ->where('reading.breakdown.rhythm.0', ['key' => 'weekly', 'now' => 1, 'before' => 0])
        ->where('reading.breakdown.rhythm.2', ['key' => 'monthly', 'now' => 0, 'before' => 1]));

    // E joined on 10 Sep and never ordered: judged on 10 Oct, the tenth day.
    $this->get('/lifecycle/new-members?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.series.secondOrderRate.9', 0)
        ->where('reading.series.secondOrderRate.0', null)
        ->where('reading.series.orderedAgain.9', 0)
        ->where('reading.breakdown.joinSource', [['key' => 'mini_program', 'now' => 1, 'before' => 0], ['key' => 'pos', 'now' => 0, 'before' => 1]]));
});

test('the Second-Order Rate judges the Members who joined 30 days before each day, beside the last year\'s joiners', function () {
    // E and F are judged in the dates; G, who joined on 10 Aug, in the period before.
    WarehouseMarts::profile(['tenant_id' => 3, 'join_source' => 'pos', 'joined_outlet_id' => 'OUT-1', 'joined_on' => '2026-09-10']);
    $f = WarehouseMarts::profile(['tenant_id' => 3, 'join_source' => 'app', 'joined_outlet_id' => 'OUT-2', 'first_channel' => 'pos', 'joined_on' => '2026-09-15'])['member_id'];
    $g = WarehouseMarts::profile(['tenant_id' => 3, 'join_source' => 'app', 'joined_outlet_id' => 'OUT-2', 'first_channel' => 'app', 'joined_on' => '2026-08-10'])['member_id'];
    foreach ([[$f, '2026-09-15'], [$f, '2026-09-20'], [$g, '2026-08-10'], [$g, '2026-09-01']] as [$member, $day]) {
        WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $member, 'business_date' => $day]);
    }
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle/second-order-rate?period=28')->assertInertia(fn ($page) => $page
        ->where('reading.now', 0.5)
        ->where('reading.before', 1)
        // F joined on 15 Sep, judged on 15 Oct (day 15); E on 10 Oct (day 10).
        ->where('reading.series.secondOrderRate.14', 1)
        ->where('reading.series.secondOrderRate.9', 0)
        ->where('reading.series.secondOrderRate.0', null)
        ->where('reading.series.cohort.14', 1)
        ->where('reading.series.orderedAgain.14', 1)
        ->where('reading.series.orderedAgain.9', 0)
        // The last year's joiners, E, F and G: two of three ordered again.
        ->where('reading.series.average', fn ($average) => collect($average)->unique()->all() === [2 / 3])
        ->where('reading.breakdown.joinSource', [
            ['key' => 'app', 'now' => 1, 'before' => 1, 'weight' => 1],
            ['key' => 'pos', 'now' => 0, 'before' => null, 'weight' => 1],
        ])
        ->where('reading.breakdown.outlet', [
            ['key' => 'OUT-1', 'now' => 0, 'before' => null, 'weight' => 1],
            ['key' => 'OUT-2', 'now' => 1, 'before' => 1, 'weight' => 1],
        ])
        // E never ordered; G's first order was in the app, in the period before.
        ->where('reading.breakdown.firstChannel', [
            ['key' => '', 'now' => 0, 'before' => null, 'weight' => 1],
            ['key' => 'app', 'now' => null, 'before' => 1, 'weight' => 0],
            ['key' => 'pos', 'now' => 1, 'before' => null, 'weight' => 1],
        ]));
});

test('New Members\' and the Second-Order Rate\'s pages follow the outlets picked, by where each Member joined; the other figures stay the brand\'s', function () {
    fiveMembers();
    WarehouseMarts::ordersDay(3, '2026-10-02', 2, 1);
    WarehouseMarts::ordersDay(3, '2026-10-02', 2, 1, ['outlet_id' => 'OUT-2']);
    signInToTenant($this->tenant, ['analyst']);

    // C joined at OUT-1 on 5 Oct; E at OUT-2 in the period before.
    $this->get('/lifecycle/new-members?period=28&outlets=OUT-1')->assertInertia(fn ($page) => $page
        ->where('followsOutlets', true)
        ->where('outlets.picked', ['OUT-1'])
        ->where('reading.now', 1)
        ->where('reading.before', 0)
        ->where('reading.series.new.4', 1)
        ->where('reading.previous', fn ($previous) => array_sum($previous->all()) === 0)
        ->where('reading.breakdown.outlet', [['key' => 'OUT-1', 'now' => 1, 'before' => 0]]));

    $this->get('/lifecycle/new-members?period=28&outlets=OUT-2')->assertInertia(fn ($page) => $page
        ->where('reading.now', 0)
        ->where('reading.before', 1));

    // E, who joined at OUT-2 on 10 Sep, is judged in the dates; at OUT-1 nobody is.
    $this->get('/lifecycle/second-order-rate?period=28&outlets=OUT-2')->assertInertia(fn ($page) => $page
        ->where('reading.now', 0)
        ->where('reading.series.cohort.9', 1));
    $this->get('/lifecycle/second-order-rate?period=28&outlets=OUT-1')->assertInertia(fn ($page) => $page
        ->where('reading.now', null)
        ->where('reading.series.cohort.9', 0));

    // The other figures are the brand's: the pick is kept only for the way back.
    $this->get('/lifecycle/active-members?period=28&outlets=OUT-1')->assertInertia(fn ($page) => $page
        ->where('followsOutlets', false)
        ->where('outlets.picked', ['OUT-1'])
        ->where('reading.now', 3));
});

test('a period the first order cuts has no day or period before, and one a day short of its length has the day but not the period', function () {
    fiveMembers();
    signInToTenant($this->tenant, ['analyst']);
    $firstOrder = fn (string $day) => DB::connection(WarehouseMarts::FIXTURES)->table(LifecycleHistory::TENANT_HISTORY)->where('tenant_id', 3)->update(['first_order_on' => $day]);

    // From 10 Oct: the dates start there, with nothing before them to compare.
    $firstOrder('2026-10-10');
    $this->get('/lifecycle/members-total?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('period.points', fn ($points) => count($points) === 19 && $points[0]['start'] === '2026-10-10')
        ->where('reading.series.total', fn ($total) => count($total) === 19)
        ->where('reading.now', 5)
        ->where('reading.before', null)
        ->where('reading.previous', null)
        ->where('reading.breakdown.tier.0', ['key' => 'BRONZE', 'now' => 3, 'before' => null]));
    $this->get('/lifecycle/went-quiet?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.before', null)
        ->where('reading.previous', null));

    // From 30 Sep: the day before the dates is there, the period before is not.
    $firstOrder('2026-09-30');
    $this->get('/lifecycle/active-members?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.now', 3)
        ->where('reading.before', 1));
    $this->get('/lifecycle/new-members?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('reading.now', 1)
        ->where('reading.before', null)
        ->where('reading.previous', null));
});

test('a figure\'s page is for everyone with cdp.view, and only Member Trends\' eight figures have one', function () {
    signInToTenant($this->tenant, ['marketer']);

    foreach (['members-total', 'new-members', 'active-members', 'active-rate', 'second-order-rate', 'lapsing', 'came-back', 'went-quiet'] as $measure) {
        $this->get("/lifecycle/{$measure}")->assertOk()->assertInertia(fn ($page) => $page->where('measure', $measure));
    }
    $this->get('/lifecycle/acquisition')->assertNotFound();
});

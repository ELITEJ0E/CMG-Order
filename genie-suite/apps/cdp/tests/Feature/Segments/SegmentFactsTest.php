<?php

use App\Segments\Rules;
use App\Segments\SegmentFacts;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use App\Warehouse\WarehouseDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Tests\Support\WarehouseMarts;

beforeEach(fn () => WarehouseMarts::fresh());

const AS_OF = '2026-10-26';

/**
 * A Member of Hungry House in the profile mart, named for the test.
 *
 * @param  array<string, mixed>  $facts
 */
function member(string $name, array $facts = []): string
{
    return WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => "{$name}-0000", ...$facts])['member_id'];
}

/**
 * @param  array<string, mixed>  $facts
 */
function visited(string $memberId, string $on, array $facts = []): void
{
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $memberId, 'business_date' => $on, ...$facts]);
}

/**
 * The Hungry House Members matching the rules, as of the date, by name.
 *
 * @param  list<array<string, mixed>>  $lines
 * @return list<string>
 */
function matching(array $lines, string $asOf = AS_OF): array
{
    $ids = CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->memberIds(Rules::parse(['all' => $lines]), CarbonImmutable::parse($asOf)));

    return array_map(fn (string $id): string => substr($id, 0, -5), $ids);
}

test('a window counts back from the as-of date: exactly N days, the as-of date included', function () {
    $edge = member('edge');
    visited($edge, '2026-09-29'); // the 28th day back from 2026-10-26
    $outside = member('outside');
    visited($outside, '2026-09-28');
    visited($outside, '2026-10-27'); // after the as-of date: the open day, not yet counted

    expect(matching([['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 28]]))->toBe(['edge'])
        ->and(matching([['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 29]]))->toBe(['edge', 'outside']);
});

test('last and first Visit: in the last N days, not in them, or never', function () {
    member('recent', ['first_visit_on' => '2026-01-10', 'last_visit_on' => '2026-10-20']);
    member('lapsed', ['first_visit_on' => '2026-01-10', 'last_visit_on' => '2026-08-01']);
    member('never');

    expect(matching([['fact' => 'last_visit', 'operator' => 'within', 'days' => 28]]))->toBe(['recent'])
        ->and(matching([['fact' => 'last_visit', 'operator' => 'not_within', 'days' => 28]]))->toBe(['lapsed'])
        ->and(matching([['fact' => 'last_visit', 'operator' => 'never']]))->toBe(['never'])
        ->and(matching([['fact' => 'first_visit', 'operator' => 'within', 'days' => 364]]))->toBe(['lapsed', 'recent']);
});

test('a Member with no Visit has 0 Visits and 0 spend, and no average to compare', function () {
    member('never');
    $regular = member('regular', ['visits_total' => 2, 'collected_total' => 6000]);
    visited($regular, '2026-10-20', ['visits' => 2, 'collected' => 6000]);

    expect(matching([['fact' => 'visits', 'operator' => 'eq', 'value' => 0]]))->toBe(['never'])
        ->and(matching([['fact' => 'visits', 'operator' => 'lte', 'value' => 0, 'days' => 28]]))->toBe(['never'])
        ->and(matching([['fact' => 'spend', 'operator' => 'lte', 'value' => 0, 'days' => 28]]))->toBe(['never'])
        ->and(matching([['fact' => 'spend', 'operator' => 'gte', 'value' => 6000]]))->toBe(['regular'])
        ->and(matching([['fact' => 'average_spend', 'operator' => 'lte', 'value' => 100000, 'days' => 28]]))->toBe(['regular'])
        ->and(matching([['fact' => 'average_spend', 'operator' => 'eq', 'value' => 3000, 'days' => 28]]))->toBe(['regular']);
});

test('visited outlet looks for a Visit at any of the outlets in the window', function () {
    $bangsar = member('bangsar');
    visited($bangsar, '2026-10-01', ['outlet_id' => 'HH-BANGSAR']);
    $old = member('old');
    visited($old, '2026-06-01', ['outlet_id' => 'HH-BANGSAR']);
    visited($old, '2026-10-01', ['outlet_id' => 'HH-SS15']);

    expect(matching([['fact' => 'visited_outlet', 'operator' => 'in', 'value' => ['HH-BANGSAR', 'HH-MIDVALLEY'], 'days' => 91]]))->toBe(['bangsar'])
        ->and(matching([['fact' => 'visited_outlet', 'operator' => 'in', 'value' => ['HH-BANGSAR'], 'days' => 364]]))->toBe(['bangsar', 'old']);
});

test('an anonymised Member matches no rule, though the marts still count their Visits (HITL 10b, ADR-043)', function () {
    visited(member('kept'), '2026-10-20');
    visited(member('anonymised', ['anonymised' => true]), '2026-10-20');

    expect(matching([['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 28]]))->toBe(['kept']);
});

test('each Lifecycle Stage, and every other one (v1.1\'s "is not")', function (string $stage) {
    $stages = ['never_visited', 'active', 'lapsing', 'at_risk', 'dormant'];

    foreach ($stages as $each) {
        member($each, ['lifecycle_stage' => $each]);
    }

    $others = array_values(array_diff($stages, [$stage]));
    sort($others);

    expect(matching([['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => [$stage]]]))->toBe([$stage])
        ->and(matching([['fact' => 'lifecycle_stage', 'operator' => 'not_in', 'value' => [$stage]]]))->toBe($others);
})->with(['never_visited', 'active', 'lapsing', 'at_risk', 'dormant']);

test('the usual gap compares in whole days, so Genie\'s bands leave no gaps, and is not known yet with one day visited', function () {
    member('seven', ['usual_gap_days' => 7.0]);
    member('half', ['usual_gap_days' => 7.5]);
    member('fourteen', ['usual_gap_days' => 14.4]);
    member('new');

    expect(matching([['fact' => 'usual_gap_days', 'operator' => 'lte', 'value' => 7]]))->toBe(['seven'])
        ->and(matching([['fact' => 'usual_gap_days', 'operator' => 'between', 'value' => [8, 14]]]))->toBe(['fourteen', 'half'])
        ->and(matching([['fact' => 'usual_gap_days', 'operator' => 'unknown']]))->toBe(['new']);
});

test('a Visit Cadence is the usual gap\'s band, as Member Trends counts the Members: any of or none of them', function () {
    member('weekly', ['usual_gap_days' => 7.4]);
    member('fortnightly', ['usual_gap_days' => 7.5]);
    member('monthly', ['usual_gap_days' => 30.0]);
    member('occasional', ['usual_gap_days' => 31.0]);
    member('new');

    expect(matching([['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['weekly']]]))->toBe(['weekly'])
        ->and(matching([['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['fortnightly', 'monthly']]]))->toBe(['fortnightly', 'monthly'])
        ->and(matching([['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['not_known_yet']]]))->toBe(['new'])
        ->and(matching([['fact' => 'visit_cadence', 'operator' => 'not_in', 'value' => ['weekly', 'not_known_yet']]]))->toBe(['fortnightly', 'monthly', 'occasional']);
});

test('where and how: favourite outlet, main channel and order type, joined outlet and the top outlet\'s share', function () {
    member('loyal', ['favourite_outlet_id' => 'HH-SS15', 'top_outlet_share' => 0.9, 'main_channel' => 'pos', 'main_order_type' => 'dine_in', 'joined_outlet_id' => 'HH-SS15']);
    member('roamer', ['favourite_outlet_id' => 'HH-BANGSAR', 'top_outlet_share' => 0.4, 'main_channel' => 'mini_program', 'main_order_type' => 'pickup', 'joined_outlet_id' => 'HH-BANGSAR']);
    member('never');

    expect(matching([['fact' => 'favourite_outlet', 'operator' => 'in', 'value' => ['HH-SS15']]]))->toBe(['loyal'])
        ->and(matching([['fact' => 'top_outlet_share', 'operator' => 'gte', 'value' => 90]]))->toBe(['loyal'])
        ->and(matching([['fact' => 'top_outlet_share', 'operator' => 'lte', 'value' => 50]]))->toBe(['roamer'])
        ->and(matching([['fact' => 'main_channel', 'operator' => 'in', 'value' => ['mini_program']]]))->toBe(['roamer'])
        ->and(matching([['fact' => 'main_order_type', 'operator' => 'in', 'value' => ['dine_in', 'pickup']]]))->toBe(['loyal', 'roamer'])
        ->and(matching([['fact' => 'joined_outlet', 'operator' => 'in', 'value' => ['HH-BANGSAR']]]))->toBe(['roamer'])
        // v1.1's "is not": one with no favourite outlet matches neither.
        ->and(matching([['fact' => 'favourite_outlet', 'operator' => 'not_in', 'value' => ['HH-SS15']]]))->toBe(['roamer']);
});

test('the Usual daypart is any of some, or none of them; a Member with none matches neither', function () {
    member('tea', ['main_day_part' => 'tea']);
    member('breakfast', ['main_day_part' => 'breakfast']);
    member('dinner', ['main_day_part' => 'dinner']);
    member('never');

    expect(matching([['fact' => 'main_day_part', 'operator' => 'in', 'value' => ['tea']]]))->toBe(['tea'])
        ->and(matching([['fact' => 'main_day_part', 'operator' => 'in', 'value' => ['breakfast', 'tea']]]))->toBe(['breakfast', 'tea'])
        ->and(matching([['fact' => 'main_day_part', 'operator' => 'not_in', 'value' => ['breakfast']]]))->toBe(['dinner', 'tea'])
        ->and(matching([['fact' => 'main_day_part', 'operator' => 'not_in', 'value' => ['breakfast', 'dinner', 'lunch', 'supper', 'tea']]]))->toBe([])
        ->and(CurrentTenant::run(3, fn (): int => app(SegmentFacts::class)->count(Rules::parse(['all' => [['fact' => 'main_day_part', 'operator' => 'not_in', 'value' => ['tea']]]]), CarbonImmutable::parse(AS_OF))))->toBe(2);
});

test('the birth month, and the current month as the month of the business day after the as-of date', function () {
    member('october', ['birth_month' => 10]);
    member('november', ['birth_month' => 11]);
    member('unknown');

    expect(matching([['fact' => 'birthday_month', 'operator' => 'current_month']], '2026-10-30'))->toBe(['october'])
        ->and(matching([['fact' => 'birthday_month', 'operator' => 'current_month']], '2026-10-31'))->toBe(['november'])
        ->and(matching([['fact' => 'birthday_month', 'operator' => 'in', 'value' => [10, 11]]]))->toBe(['november', 'october']);
});

test('joined in the last N days, or before them', function () {
    member('new', ['joined_on' => '2026-10-01']);
    member('old', ['joined_on' => '2025-01-01']);

    expect(matching([['fact' => 'joined', 'operator' => 'within', 'days' => 90]]))->toBe(['new'])
        ->and(matching([['fact' => 'joined', 'operator' => 'not_within', 'days' => 90]]))->toBe(['old']);
});

test('consent on a channel; no consent recorded is no', function () {
    member('opted_in', ['consent_whatsapp' => true]);
    member('silent');

    expect(matching([['fact' => 'consent', 'operator' => 'granted', 'value' => 'whatsapp']]))->toBe(['opted_in'])
        ->and(matching([['fact' => 'consent', 'operator' => 'not_granted', 'value' => 'whatsapp']]))->toBe(['silent'])
        ->and(matching([['fact' => 'consent', 'operator' => 'not_granted', 'value' => 'sms']]))->toBe(['opted_in', 'silent']);
});

test('a complete profile, or not (slice 13g, D20)', function () {
    member('complete', ['profile_complete' => true]);
    member('incomplete');

    expect(matching([['fact' => 'profile_complete', 'operator' => 'yes']]))->toBe(['complete'])
        ->and(matching([['fact' => 'profile_complete', 'operator' => 'no']]))->toBe(['incomplete']);
});

test('a Member with no tier recorded is at the programme\'s lowest tier, in "any of" it and "none of" the others', function () {
    member('gold', ['tier' => 'GOLD', 'tier_reached_on' => '2026-10-01']);
    member('bronze', ['tier' => 'BRONZE', 'tier_reached_on' => '2026-01-01']);
    member('none');

    expect(matching([['fact' => 'tier', 'operator' => 'in', 'value' => ['BRONZE']]]))->toBe(['bronze', 'none'])
        ->and(matching([['fact' => 'tier', 'operator' => 'in', 'value' => ['GOLD', 'SILVER']]]))->toBe(['gold'])
        ->and(matching([['fact' => 'tier', 'operator' => 'not_in', 'value' => ['GOLD']]]))->toBe(['bronze', 'none'])
        ->and(matching([['fact' => 'tier', 'operator' => 'not_in', 'value' => ['BRONZE']]]))->toBe(['gold'])
        ->and(matching([['fact' => 'tier_reached', 'operator' => 'within', 'days' => 28]]))->toBe(['gold'])
        ->and(matching([['fact' => 'tier_reached', 'operator' => 'not_within', 'days' => 28]]))->toBe(['bronze']);
});

test('the breakdown groups the matching Members by tier, the tier-less on the lowest, or by channel, with their spend over the 91 days', function () {
    $gold = member('gold', ['tier' => 'GOLD', 'main_channel' => 'mini_program']);
    $bronze = member('bronze', ['tier' => 'BRONZE', 'main_channel' => 'pos']);
    $none = member('none', ['main_channel' => 'pos']);
    member('never');
    member('dormant', ['tier' => 'GOLD', 'lifecycle_stage' => 'dormant']);
    visited($gold, '2026-10-20', ['visits' => 2, 'collected' => 6000]);
    visited($bronze, '2026-10-01', ['visits' => 1, 'collected' => 2000]);
    visited($none, '2026-07-27', ['visits' => 1, 'collected' => 3000]); // the 92nd day back: outside the 91
    visited($none, '2026-07-28', ['visits' => 1, 'collected' => 1000]);
    $rules = Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['never_visited']]]]);
    $breakdown = fn (string $by): array => CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->breakdown($rules, CarbonImmutable::parse(AS_OF), $by));

    expect($breakdown('tier'))->toBe([
        ['key' => 'BRONZE', 'members' => 3, 'visits' => 2, 'collected' => 3000],
        ['key' => 'GOLD', 'members' => 1, 'visits' => 2, 'collected' => 6000],
    ])->and($breakdown('main_channel'))->toBe([
        ['key' => 'pos', 'members' => 2, 'visits' => 2, 'collected' => 3000],
        ['key' => 'mini_program', 'members' => 1, 'visits' => 2, 'collected' => 6000],
        ['key' => null, 'members' => 1, 'visits' => 0, 'collected' => 0],
    ]);
});

test('points: the balance, earned and redeemed in a window or ever, and expiring in the next N days', function () {
    $saver = member('saver', ['points_balance' => 500]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $saver, 'business_date' => '2026-10-20', 'points_earned' => 120]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $saver, 'business_date' => '2026-03-01', 'points_earned' => 400, 'points_redeemed' => 100]);
    WarehouseMarts::pointsExpiring(['tenant_id' => 3, 'member_id' => $saver, 'expires_on' => '2026-11-25', 'points' => 80]);
    WarehouseMarts::pointsExpiring(['tenant_id' => 3, 'member_id' => $saver, 'expires_on' => '2026-11-26', 'points' => 300]);
    member('none');

    expect(matching([['fact' => 'points_balance', 'operator' => 'gte', 'value' => 500]]))->toBe(['saver'])
        ->and(matching([['fact' => 'points_earned', 'operator' => 'eq', 'value' => 120, 'days' => 28]]))->toBe(['saver'])
        ->and(matching([['fact' => 'points_earned', 'operator' => 'eq', 'value' => 520]]))->toBe(['saver'])
        ->and(matching([['fact' => 'points_redeemed', 'operator' => 'eq', 'value' => 0, 'days' => 28]]))->toBe(['none', 'saver'])
        ->and(matching([['fact' => 'points_redeemed', 'operator' => 'gte', 'value' => 100]]))->toBe(['saver'])
        // 2026-11-25 is 30 days after the as-of date.
        ->and(matching([['fact' => 'points_expiring', 'operator' => 'eq', 'value' => 80, 'days' => 30]]))->toBe(['saver'])
        ->and(matching([['fact' => 'points_expiring', 'operator' => 'eq', 'value' => 380, 'days' => 31]]))->toBe(['saver']);
});

test('every line must match, and one condition of a group is enough: A AND (B OR C)', function () {
    member('a_and_b', ['lifecycle_stage' => 'lapsing', 'visits_total' => 5]);
    member('a_and_c', ['lifecycle_stage' => 'at_risk', 'collected_total' => 30000]);
    member('a_only', ['lifecycle_stage' => 'lapsing', 'visits_total' => 1, 'collected_total' => 1000]);
    member('b_and_c', ['lifecycle_stage' => 'active', 'visits_total' => 5, 'collected_total' => 30000]);

    expect(matching([
        ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk']],
        ['any' => [
            ['fact' => 'visits', 'operator' => 'gte', 'value' => 3],
            ['fact' => 'spend', 'operator' => 'gte', 'value' => 20000],
        ]],
    ]))->toBe(['a_and_b', 'a_and_c'])
        ->and(matching([]))->toBe(['a_and_b', 'a_and_c', 'a_only', 'b_and_c']);
});

test('conditions on one window share one aggregate, and a window no rule uses is never computed', function () {
    $regular = member('regular');
    visited($regular, '2026-10-20', ['visits' => 3, 'collected' => 9000]);
    visited($regular, '2026-08-01', ['visits' => 1, 'collected' => 3000]);

    $queries = [];
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$queries) {
        // Not the session guard's statements on connecting.
        if ($query->connectionName === WarehouseDatabase::CONNECTION && str_starts_with($query->sql, 'select')) {
            $queries[] = $query->sql;
        }
    });

    expect(matching([
        ['fact' => 'visits', 'operator' => 'gte', 'value' => 3, 'days' => 28],
        ['any' => [['fact' => 'spend', 'operator' => 'gte', 'value' => 9000, 'days' => 28], ['fact' => 'average_spend', 'operator' => 'gte', 'value' => 1, 'days' => 28]]],
        ['fact' => 'visits', 'operator' => 'eq', 'value' => 4, 'days' => 91],
    ]))->toBe(['regular'])
        ->and($queries)->toHaveCount(1)
        ->and(substr_count($queries[0], 'sum(visits)'))->toBe(2)
        ->and(substr_count($queries[0], 'cdp_member_points_daily'))->toBe(0);
});

test('another Tenant\'s Members never match or count', function () {
    member('ours', ['visits_total' => 3, 'consent_sms' => true]);
    $theirs = WarehouseMarts::profile(['tenant_id' => 4, 'member_id' => 'theirs-0000', 'visits_total' => 3, 'consent_sms' => true])['member_id'];
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => $theirs, 'business_date' => '2026-10-20', 'outlet_id' => 'OUT-4']);
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => 'ours-0000', 'business_date' => '2026-10-20', 'outlet_id' => 'OUT-4']);

    $rules = Rules::parse(['all' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 1]]]);

    CurrentTenant::run(3, function () use ($rules) {
        $facts = app(SegmentFacts::class);
        $asOf = CarbonImmutable::parse(AS_OF);

        expect($facts->tally($rules, $asOf))->toBe(['members' => 1, 'reachable' => ['sms' => 1, 'email' => 0, 'whatsapp' => 0, 'push' => 0], 'smsInstead' => 1, 'anyChannel' => 1, 'averageSpend' => 0.0])
            ->and($facts->count(Rules::parse(['all' => [['fact' => 'visited_outlet', 'operator' => 'in', 'value' => ['OUT-4'], 'days' => 28]]]), $asOf))->toBe(0)
            ->and($facts->count(Rules::parse(['all' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 28]]]), $asOf))->toBe(0)
            ->and($facts->choices()['outlets'])->toBe([]);
    });

    expect(fn () => app(SegmentFacts::class)->count($rules, CarbonImmutable::parse(AS_OF)))->toThrow(TenantNotSet::class);
});

test('push reaches Members with push consent and an active phone; with fallback, the rest who consent to SMS get it (slice 9c)', function () {
    member('app', ['consent_push' => true, 'push_device' => true, 'consent_sms' => true]);
    member('no-phone', ['consent_push' => true, 'consent_sms' => true]);
    member('phone-no-consent', ['push_device' => true, 'consent_sms' => true]);
    member('neither', ['push_device' => true]);

    $tally = CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->tally(Rules::parse(['all' => []]), CarbonImmutable::parse(AS_OF)));

    expect([$tally['reachable']['push'], $tally['reachable']['sms'], $tally['smsInstead']])->toBe([1, 3, 2])
        ->and(matching([['fact' => 'consent', 'operator' => 'granted', 'value' => 'push']]))->toBe(['app', 'no-phone']);
});

test('the tally counts reach on each channel and on any, and the average lifetime spend; the sample lists the most recent Visit first, with Visits over all time and over the 90 days to the as-of date', function () {
    member('a', ['last_visit_on' => '2026-10-01', 'consent_sms' => true, 'consent_email' => true, 'lifecycle_stage' => 'lapsing', 'visits_total' => 4, 'collected_total' => 12000]);
    member('b', ['last_visit_on' => '2026-10-20', 'consent_whatsapp' => true, 'lifecycle_stage' => 'active', 'visits_total' => 9, 'collected_total' => 45000]);
    member('c', ['consent_push' => true]);
    visited('b-0000', '2026-10-20', ['visits' => 2]);
    visited('b-0000', '2026-07-29');
    visited('b-0000', '2026-07-28');

    CurrentTenant::run(3, function () {
        $facts = app(SegmentFacts::class);
        $everyone = Rules::parse(['all' => []]);
        $asOf = CarbonImmutable::parse(AS_OF);

        expect($facts->tally($everyone, $asOf))->toBe(['members' => 3, 'reachable' => ['sms' => 1, 'email' => 1, 'whatsapp' => 1, 'push' => 0], 'smsInstead' => 1, 'anyChannel' => 2, 'averageSpend' => 19000.0])
            ->and($facts->sample($everyone, $asOf, 2))->toBe([
                ['memberId' => 'b-0000', 'lastVisitOn' => '2026-10-20', 'stage' => 'active', 'visits' => 9, 'recentVisits' => 3, 'spend' => 45000, 'reachable' => true],
                ['memberId' => 'a-0000', 'lastVisitOn' => '2026-10-01', 'stage' => 'lapsing', 'visits' => 4, 'recentVisits' => 0, 'spend' => 12000, 'reachable' => true],
            ])
            ->and(array_column($facts->sample($everyone, $asOf, 5, ['c-0000', 'a-0000']), 'memberId'))->toBe(['a-0000', 'c-0000'])
            ->and($facts->sample($everyone, $asOf, 5, ['c-0000'])[0]['reachable'])->toBeFalse();
    });
});

test('misses gives the first rule line a Member fails, null for one the facts do not have, and leaves out a match', function () {
    member('lapsing', ['lifecycle_stage' => 'lapsing', 'tier' => 'gold']);
    member('active', ['lifecycle_stage' => 'active', 'tier' => 'gold']);
    member('silver', ['lifecycle_stage' => 'lapsing', 'tier' => 'silver']);
    member('both', ['lifecycle_stage' => 'active', 'tier' => 'silver']);

    $rules = Rules::parse(['all' => [
        ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']],
        ['any' => [['fact' => 'tier', 'operator' => 'in', 'value' => ['gold']], ['fact' => 'tier', 'operator' => 'in', 'value' => ['platinum']]]],
    ]]);

    $misses = CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->misses($rules, CarbonImmutable::parse(AS_OF), ['lapsing-0000', 'active-0000', 'silver-0000', 'both-0000', 'new-0000']));

    expect($misses)->toEqualCanonicalizing(['new-0000' => null, 'active-0000' => 0, 'both-0000' => 0, 'silver-0000' => 1])
        ->and(CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->misses($rules, CarbonImmutable::parse(AS_OF), [])))->toBe([]);
});

test('a Member\'s own value of a condition\'s fact reads as the condition does: in its window, the lowest tier for none, and outlets visited', function () {
    member('regular', ['lifecycle_stage' => 'active', 'usual_gap_days' => 6.6, 'last_visit_on' => '2026-10-20', 'consent_sms' => true, 'top_outlet_share' => 0.75]);
    member('new', ['lifecycle_stage' => 'never_visited', 'tier' => 'gold']);
    visited('regular-0000', '2026-10-20', ['visits' => 2, 'collected' => 5000, 'outlet_id' => 'OUT-2']);
    visited('regular-0000', '2026-09-01', ['visits' => 1, 'collected' => 1000]);
    visited('regular-0000', '2026-06-01', ['visits' => 4, 'collected' => 9000]); // before the 90 days
    $values = fn (array $condition): array => CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->values(
        Rules::parse(['all' => [$condition]])->lines[0], CarbonImmutable::parse(AS_OF), ['regular-0000', 'new-0000', 'unknown-0000'],
    ));

    expect($values(['fact' => 'visits', 'operator' => 'gte', 'value' => 5, 'days' => 90]))->toBe(['regular-0000' => 3, 'new-0000' => 0])
        ->and($values(['fact' => 'average_spend', 'operator' => 'gte', 'value' => 5000, 'days' => 90]))->toBe(['regular-0000' => 2000.0, 'new-0000' => null])
        ->and($values(['fact' => 'last_visit', 'operator' => 'within', 'days' => 3]))->toBe(['regular-0000' => '2026-10-20', 'new-0000' => null])
        ->and($values(['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]))->toBe(['regular-0000' => 'active', 'new-0000' => 'never_visited'])
        ->and($values(['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['monthly']]))->toBe(['regular-0000' => 'weekly', 'new-0000' => 'not_known_yet'])
        ->and($values(['fact' => 'usual_gap_days', 'operator' => 'lte', 'value' => 3]))->toBe(['regular-0000' => 6.6, 'new-0000' => null])
        ->and($values(['fact' => 'top_outlet_share', 'operator' => 'gte', 'value' => 80]))->toBe(['regular-0000' => 75.0, 'new-0000' => null])
        ->and($values(['fact' => 'visited_outlet', 'operator' => 'in', 'value' => ['OUT-9'], 'days' => 90]))->toBe(['regular-0000' => ['OUT-1', 'OUT-2'], 'new-0000' => []])
        ->and($values(['fact' => 'consent', 'operator' => 'granted', 'value' => 'whatsapp']))->toBe(['regular-0000' => false, 'new-0000' => false])
        ->and($values(['fact' => 'consent', 'operator' => 'granted', 'value' => 'sms']))->toBe(['regular-0000' => true, 'new-0000' => false])
        ->and(CurrentTenant::run(3, fn (): array => app(SegmentFacts::class)->anonymised(['regular-0000'])))->toBe([]);
});

test('the builder\'s choices are the outlets, channels and order types in the Tenant\'s facts', function () {
    $member = member('a', ['joined_outlet_id' => 'HH-MIDVALLEY']);
    visited($member, '2026-10-01', ['outlet_id' => 'HH-SS15', 'channel' => 'mini_program', 'order_type' => 'pickup']);
    visited($member, '2026-10-02', ['outlet_id' => 'HH-BANGSAR']);

    expect(CurrentTenant::run(3, fn () => app(SegmentFacts::class)->choices()))->toBe([
        'outlets' => ['HH-BANGSAR', 'HH-MIDVALLEY', 'HH-SS15'],
        'channels' => ['mini_program', 'pos'],
        'orderTypes' => ['dine_in', 'pickup'],
    ]);
});

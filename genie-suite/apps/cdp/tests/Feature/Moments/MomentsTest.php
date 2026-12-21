<?php

use App\Analytics\Stage;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointLot;
use App\Customer\Members\Member;
use App\Customer\Moments\MemberMoment;
use App\Customer\Moments\MemberMoments;
use App\Customer\Moments\MemberRhythm;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\RebuildRhythms;
use App\Customer\Moments\RecordMoments;
use App\Customer\Moments\Rhythm;
use App\Customer\Moments\StageRule;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/*
| Member Moments and rhythms (slice 10, D3, D12, D13).
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
});

/**
 * @return list<string> each of the Tenant's Moments as "kind occurred_on member", oldest first
 */
function moments(int $tenantId = 3): array
{
    return CurrentTenant::run($tenantId, fn (): array => MemberMoment::query()->orderBy('id')->get()
        ->map(fn (MemberMoment $moment): string => "{$moment->kind->value} {$moment->occurred_on->toDateString()} {$moment->member_id}")
        ->all());
}

function rhythmOf(Member $member): ?MemberRhythm
{
    return CurrentTenant::run($member->tenant_id, fn () => MemberRhythm::query()->find($member->id));
}

function visitOn(Member $member, string $posOrderId, string $businessDate, int $version = 1): array
{
    return orderCompleted([
        'pos_order_id' => $posOrderId,
        'order_version' => $version,
        'business_date' => $businessDate,
        'completed_at' => $businessDate.'T04:00:00Z',
        'member' => ['member_id' => $member->id],
    ]);
}

test('the usual gap is the median gap between distinct days visited, from 2 days visited, as dbt has it', function (array $days, ?string $gap, ?string $lapsesOn) {
    $rhythm = Rhythm::of($days);

    expect($rhythm->usualGapDays)->toBe($gap)
        ->and($rhythm->lapsesOn()?->toDateString())->toBe($lapsesOn);
})->with([
    'one day, twice' => [['2026-10-01', '2026-10-01'], null, null],
    'two days: their one gap' => [['2026-10-01', '2026-10-11'], '10.0', '2026-11-01'],
    'three days: the middle gap' => [['2026-10-01', '2026-10-05', '2026-10-05', '2026-10-25'], '12.0', '2026-11-19'],
    'an even count: the mean of the middle two' => [['2026-10-01', '2026-10-08', '2026-10-16'], '7.5', '2026-11-01'],
    'held at 7 days' => [['2026-10-01', '2026-10-04'], '3.0', '2026-10-19'],
    'held at 45 days' => [['2026-01-01', '2026-03-02'], '60.0', '2026-06-01'],
    'in any order' => [['2026-10-25', '2026-10-01', '2026-10-05'], '12.0', '2026-11-19'],
]);

test('each order moves the Member\'s rhythm, and their first day visited is their first visit', function () {
    $member = Member::factory()->for($this->tenant)->create();

    deliver(visitOn($member, 'ORD-1', '2026-10-01'));

    expect(rhythmOf($member)->only(['days_visited', 'usual_gap_days', 'lapses_on']))->toBe(['days_visited' => 1, 'usual_gap_days' => null, 'lapses_on' => null])
        ->and(moments())->toBe(["first_visit 2026-10-01 {$member->id}"]);

    deliver(visitOn($member, 'ORD-2', '2026-10-11'));

    expect(rhythmOf($member))
        ->days_visited->toBe(2)
        ->usual_gap_days->toBe('10.0')
        ->last_visit_on->toDateString()->toBe('2026-10-11')
        ->lapses_on->toDateString()->toBe('2026-11-01');

    // Voiding the second Visit takes the rhythm back; the first visit stays as it was.
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-2', 'order_version' => 2]));

    expect(rhythmOf($member)->only(['days_visited', 'lapses_on']))->toBe(['days_visited' => 1, 'lapses_on' => null])
        ->and(moments())->toHaveCount(1);

    // With every order voided there is no rhythm, and a new first order is not a second first visit.
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(rhythmOf($member))->toBeNull();

    deliver(visitOn($member, 'ORD-3', '2026-10-20'));

    expect(moments())->toBe(["first_visit 2026-10-01 {$member->id}"]);
});

test('Visits, what they spent and the first Visit follow the orders, two on one day counting twice (slice 15, D5)', function () {
    $member = Member::factory()->for($this->tenant)->create();

    deliver(visitOn($member, 'ORD-1', '2026-10-01'), visitOn($member, 'ORD-2', '2026-10-01'), visitOn($member, 'ORD-3', '2026-10-11'));

    expect(rhythmOf($member))
        ->days_visited->toBe(2)
        ->visits->toBe(3)
        ->spent->toBe(3 * 3180)
        ->first_visit_on->toDateString()->toBe('2026-10-01')
        ->last_visit_on->toDateString()->toBe('2026-10-11');

    // A void takes its order out. A refund takes off what it refunded, no more than the order collected, and leaves
    // the Visit, as dbt's collected_total has it (the user, 2026-11-04).
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(rhythmOf($member))->visits->toBe(2)->spent->toBe(2 * 3180);

    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-2', 'order_version' => 2, 'lines' => [], 'refund_total' => 1000]));

    expect(rhythmOf($member))->visits->toBe(2)->spent->toBe(2 * 3180 - 1000);

    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-2', 'order_version' => 2, 'lines' => [], 'refund_total' => 5000]));

    expect(rhythmOf($member))->visits->toBe(2)->spent->toBe(3180);

    CurrentTenant::run(3, fn () => MemberRhythm::query()->delete());
    $this->artisan(RebuildRhythms::class)->assertSuccessful();

    expect(rhythmOf($member))->visits->toBe(2)->spent->toBe(3180)->first_visit_on->toDateString()->toBe('2026-10-01');
});

test('the Lifecycle Stage is dbt\'s cdp_lifecycle_stage, in PHP and in SQL alike (slice 15, D5)', function (?string $lastVisitOn, ?string $gap, string $on, string $stage) {
    $phpStage = StageRule::of($lastVisitOn === null ? null : CarbonImmutable::parse($lastVisitOn), $gap, CarbonImmutable::parse($on));
    $sql = StageRule::sql(CarbonImmutable::parse($on), 'rhythm');
    $sqlStage = CustomerDatabase::connection()->selectOne(
        "select {$sql} as stage from (select ?::date as last_visit_on, ?::numeric as usual_gap_days) as rhythm",
        [$lastVisitOn, $gap],
    )->stage;

    expect($phpStage->value)->toBe($stage)->and($sqlStage)->toBe($stage);
})->with([
    'never visited' => [null, null, '2026-11-04', 'never_visited'],
    'visited today' => ['2026-11-04', '10.0', '2026-11-04', 'active'],
    'one day visited: 14 days stand in, Active to 28 quiet' => ['2026-10-07', null, '2026-11-04', 'active'],
    'one day visited: Lapsing from 29 quiet' => ['2026-10-06', null, '2026-11-04', 'lapsing'],
    'a 10-day gap: Active to 20 quiet' => ['2026-10-15', '10.0', '2026-11-04', 'active'],
    'a 10-day gap: Lapsing from 21' => ['2026-10-14', '10.0', '2026-11-04', 'lapsing'],
    'a 10-day gap: Lapsing to 30' => ['2026-10-05', '10.0', '2026-11-04', 'lapsing'],
    'a 10-day gap: At risk from 31' => ['2026-10-04', '10.0', '2026-11-04', 'at_risk'],
    'a 10-day gap: At risk to 40' => ['2026-09-25', '10.0', '2026-11-04', 'at_risk'],
    'a 10-day gap: Dormant from 41' => ['2026-09-24', '10.0', '2026-11-04', 'dormant'],
    'a 7.5-day gap: Active to floor(15)' => ['2026-10-20', '7.5', '2026-11-04', 'active'],
    'a 7.5-day gap: Lapsing to floor(22.5) = 22' => ['2026-10-13', '7.5', '2026-11-04', 'lapsing'],
    'a 7.5-day gap: At risk at 23' => ['2026-10-12', '7.5', '2026-11-04', 'at_risk'],
    'a 3-day gap is held at 7: Lapsing at 15' => ['2026-10-20', '3.0', '2026-11-04', 'lapsing'],
    'a 60-day gap is held at 45: Active to 90' => ['2026-08-06', '60.0', '2026-11-04', 'active'],
    'a 60-day gap is held at 45: Lapsing at 91' => ['2026-08-05', '60.0', '2026-11-04', 'lapsing'],
    'a 45-day gap: At risk to 180, as 4x is capped' => ['2026-05-08', '45.0', '2026-11-04', 'at_risk'],
    'a 45-day gap: Dormant after 180' => ['2026-05-07', '45.0', '2026-11-04', 'dormant'],
]);

test('the Lifecycle Stage counts calendar days, whatever timezone the days were read in', function () {
    // The last day visited as the model casts it (UTC midnight) against the business day (Kuala Lumpur midnight):
    // 20 days quiet on a 10-day gap is still Active, and 21 Lapsing.
    $today = CarbonImmutable::parse('2026-11-04', 'Asia/Kuala_Lumpur')->startOfDay();

    expect(StageRule::of(CarbonImmutable::parse('2026-10-15'), '10.0', $today))->toBe(Stage::Active)
        ->and(StageRule::of(CarbonImmutable::parse('2026-10-14'), '10.0', $today))->toBe(Stage::Lapsing);
});

test('a newer version of an order that moves it to another Member moves both rhythms', function () {
    $first = Member::factory()->for($this->tenant)->create();
    $second = Member::factory()->for($this->tenant)->create();

    deliver(visitOn($first, 'ORD-1', '2026-10-01'));
    deliver(visitOn($second, 'ORD-1', '2026-10-01', version: 2));

    expect(rhythmOf($first))->toBeNull()
        ->and(rhythmOf($second)->days_visited)->toBe(1);
});

test('a customer signed up at the till joins, and first visits, on the order\'s Malaysian business day', function () {
    deliver(orderCompleted(['captured_offline' => true, 'completed_at' => '2026-10-19T17:30:00Z', 'member' => [
        'phone' => '+60123456789', 'first_name' => 'Aina', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => false],
    ]]));
    $member = CurrentTenant::run(3, fn () => Member::query()->sole());

    // 17:30 UTC is 01:30 the next day in Malaysia; the order's business day is still the 20th.
    expect(moments())->toBe(["joined 2026-10-20 {$member->id}", "first_visit 2026-10-20 {$member->id}"]);
});

test('the daily run writes birthdays and lapses, catches up two days, and writes nothing twice', function () {
    $today = Member::factory()->for($this->tenant)->create(['birthday' => '1990-10-29']);
    $yesterday = Member::factory()->for($this->tenant)->create(['birthday' => '1985-10-28']);
    $tooLate = Member::factory()->for($this->tenant)->create(['birthday' => '1985-10-26']);
    $deleted = Member::factory()->for($this->tenant)->anonymised()->create(['birthday' => '1990-10-29']);
    $elsewhere = Member::factory()->for(Tenant::find(4))->create(['birthday' => '1992-10-29']);
    $lapsing = Member::factory()->for($this->tenant)->create();
    deliver(visitOn($lapsing, 'ORD-1', '2026-10-01'), visitOn($lapsing, 'ORD-2', '2026-10-08'));

    expect(rhythmOf($lapsing)->lapses_on->toDateString())->toBe('2026-10-23');

    // Run on the 29th: the 23rd is too far back, so the lapse is not written yet.
    $this->artisan(RecordMoments::class, ['--date' => '2026-10-29'])->assertSuccessful();
    $this->artisan(RecordMoments::class, ['--date' => '2026-10-29'])->assertSuccessful();

    expect(collect(moments())->reject(fn (string $moment): bool => str_starts_with($moment, 'first_visit'))->values()->all())
        ->toEqualCanonicalizing(["birthday 2026-10-28 {$yesterday->id}", "birthday 2026-10-29 {$today->id}"])
        ->and(moments(4))->toBe(["birthday 2026-10-29 {$elsewhere->id}"])
        ->and(implode(' ', moments()))->not->toContain($deleted->id)->not->toContain($tooLate->id);

    $this->artisan(RecordMoments::class, ['--date' => '2026-10-24'])->assertSuccessful();

    expect(moments())->toContain("lapsed 2026-10-23 {$lapsing->id}");
});

test('a Visit before the Member would lapse means no lapse that day', function () {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(visitOn($member, 'ORD-1', '2026-10-01'), visitOn($member, 'ORD-2', '2026-10-08'));
    deliver(visitOn($member, 'ORD-3', '2026-10-20'));

    $this->artisan(RecordMoments::class, ['--date' => '2026-10-23'])->assertSuccessful();

    expect(implode(' ', moments()))->not->toContain('lapsed')
        // Gaps 7 and 12: a usual gap of 9.5, so quiet for more than 19 days.
        ->and(rhythmOf($member)->lapses_on->toDateString())->toBe('2026-11-09');
});

test('those born on 29 February have their birthday on the 28th when the year has no 29th', function () {
    $leapling = Member::factory()->for($this->tenant)->create(['birthday' => '2000-02-29']);

    $this->artisan(RecordMoments::class, ['--date' => '2026-02-28'])->assertSuccessful();
    $this->artisan(RecordMoments::class, ['--date' => '2028-02-29'])->assertSuccessful();

    expect(moments())->toBe(["birthday 2026-02-28 {$leapling->id}", "birthday 2028-02-29 {$leapling->id}"]);
});

test('rhythms are rebuilt from the orders, with no Moments', function () {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(visitOn($member, 'ORD-1', '2026-10-01'), visitOn($member, 'ORD-2', '2026-10-11'));
    CurrentTenant::run(3, fn () => MemberRhythm::query()->delete());
    $before = moments();

    $this->artisan(RebuildRhythms::class)->assertSuccessful();

    expect(rhythmOf($member)->lapses_on->toDateString())->toBe('2026-11-01')
        ->and(moments())->toBe($before);
});

test('the daily run writes birthdays and expiring points up to 60 days ahead, for an Automation to act before them (K8a)', function () {
    $inSixty = Member::factory()->for($this->tenant)->create(['birthday' => '1990-12-28']);
    $inSixtyOne = Member::factory()->for($this->tenant)->create(['birthday' => '1990-12-29']);
    $points = Member::factory()->for($this->tenant)->create();
    $spent = Member::factory()->for($this->tenant)->create();
    enableLoyalty();
    // Two lots on one day are one Moment; one 61 days ahead is not written yet, nor one already spent.
    foreach ([[$points, '2026-11-01'], [$points, '2026-11-01'], [$points, '2026-12-28'], [$points, '2026-12-29'], [$spent, '2026-11-01']] as [$member, $expiresOn]) {
        pointsExpiringOn($member, 100, $expiresOn);
    }
    CurrentTenant::run(3, fn () => PointLot::query()->where('member_id', $spent->id)->update(['remaining' => 0]));

    $this->artisan(RecordMoments::class, ['--date' => '2026-10-29'])
        ->expectsOutputToContain('Wrote 1 birthday, 2 points expiring and 0 lapsed Moments as of 2026-10-29.')
        ->assertSuccessful();

    expect(moments())->toEqualCanonicalizing([
        "birthday 2026-12-28 {$inSixty->id}",
        "points_expiring 2026-11-01 {$points->id}",
        "points_expiring 2026-12-28 {$points->id}",
    ])->and(implode(' ', moments()))->not->toContain($inSixtyOne->id)->not->toContain($spent->id);
});

test('Automations read a kind by the days it falls on, for their own Tenant only, and ask whether each still holds (K8a)', function () {
    $this->travelTo('2026-10-29T04:00:00Z');
    $first = Member::factory()->for($this->tenant)->create(['birthday' => '1990-10-29']);
    $moved = Member::factory()->for($this->tenant)->create(['birthday' => '1991-11-05']);
    $gone = Member::factory()->for($this->tenant)->create(['birthday' => '1991-11-05']);
    Member::factory()->for(Tenant::find(4))->create(['birthday' => '1992-10-29']);
    $this->artisan(RecordMoments::class, ['--date' => '2026-10-29'])->assertSuccessful();
    $moments = app(MemberMoments::class);
    $on = fn (string $from, string $to, int $afterId = 0) => CurrentTenant::run(3, fn () => $moments->on(MomentKind::Birthday, CarbonImmutable::parse($from), CarbonImmutable::parse($to), $afterId));

    $read = $on('2026-10-29', '2026-11-05');

    expect(array_map(fn (array $moment): array => [$moment['member_id'], $moment['occurred_on']], $read))
        ->toEqualCanonicalizing([[$first->id, '2026-10-29'], [$moved->id, '2026-11-05'], [$gone->id, '2026-11-05']])
        ->and($on('2026-10-30', '2026-11-04'))->toBe([])
        // By id, so a batch goes on after the last it read.
        ->and(array_column($on('2026-10-29', '2026-11-05', $read[0]['id']), 'id'))->toBe(array_column(array_slice($read, 1), 'id'));

    // One moves their birthday, one is anonymised: the Moments written ahead for them no longer hold.
    CurrentTenant::run(3, fn () => $moved->forceFill(['birthday' => '1991-11-20'])->save());
    anonymise($gone);

    expect(CurrentTenant::run(3, fn () => $moments->holding(MomentKind::Birthday, array_column($read, 'id'))))->toBe([$read[0]['id']])
        ->and(CurrentTenant::run(4, fn () => $moments->holding(MomentKind::Birthday, array_column($read, 'id'))))->toBe([]);
});

test('a Moment never changes', function () {
    $member = Member::factory()->for($this->tenant)->create(['birthday' => '1990-10-29']);
    $this->artisan(RecordMoments::class, ['--date' => '2026-10-29'])->assertSuccessful();

    CurrentTenant::run(3, fn () => MemberMoment::query()->where('member_id', $member->id)->update(['occurred_on' => '2026-10-30']));
})->throws(QueryException::class, 'member_moments rows are never updated or deleted');

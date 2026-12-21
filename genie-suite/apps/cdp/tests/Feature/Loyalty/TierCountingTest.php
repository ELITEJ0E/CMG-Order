<?php

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\MemberTiers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\TierChange;
use App\Customer\Loyalty\TierMoveDown;
use App\Customer\Loyalty\TierPeriod;
use App\Customer\Loyalty\TierReview;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\VoucherSettings;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

/*
| How tiers are counted (CDP HITL 35, group C3): thresholds are qualifying points, an order's points at the base rate
| of the version in force when it was completed; the period is 12 months rolling or the calendar year; tiers are
| reviewed monthly, quarterly or yearly on the 1st, once a Member has kept their tier 12 months; a Member moves down one
| tier at a time or straight to the tier they qualify for.
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

function qualifyingPoints(Member $member): int
{
    return CurrentTenant::run(3, fn (): int => app(MemberTiers::class)->qualifying($member->id, ProgrammeVersion::current(), BusinessDay::today()));
}

function pointsToReach(Member $member, string $code): int
{
    return CurrentTenant::run(3, function () use ($member, $code): int {
        $programme = ProgrammeVersion::current();

        return app(MemberTiers::class)->toReach($member->id, $programme, $programme->tier($code), BusinessDay::today());
    });
}

function reviewTiersAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse($localTime, 'Asia/Kuala_Lumpur'));
    test()->artisan('loyalty:review-tiers')->assertSuccessful();
}

function tierNow(Member $member): MemberPoints
{
    return CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->sole());
}

test('qualifying points are each order\'s base points at the rate in force when it was completed, less refunds, voids and cash vouchers, loyalty on or off', function () {
    enableLoyalty();
    deliver(paid($this->member, 60000));
    // From 14:00 on 20 Oct, 2 points per RM1: the earlier order keeps its 600.
    enableLoyalty(['points_per_ringgit' => '2.00'], since: '2026-10-20T06:00:00Z');
    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-2', 'completed_at' => '2026-10-20T08:00:00Z']));
    expect(qualifyingPoints($this->member))->toBe(800);

    // An order while loyalty is off still counts, at 1 point per RM1.
    enableLoyalty(['enabled' => false], since: '2026-10-21T00:00:00Z');
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-3', 'business_date' => '2026-10-21', 'completed_at' => '2026-10-21T01:00:00Z']));
    expect(qualifyingPoints($this->member))->toBe(850);

    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-2', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 5000]], 'refund_total' => 5000]));
    expect(qualifyingPoints($this->member))->toBe(750);

    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-3', 'order_version' => 2]));
    expect(qualifyingPoints($this->member))->toBe(700);

    // What a cash voucher paid counts only when the Tenant lets cash vouchers earn (ADR-041).
    CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-1')->update(['cash_voucher_paid' => 10000]));
    $staff = User::factory()->create();
    CurrentTenant::run(3, fn () => app(VoucherSettings::class)->save(false, false, [], $staff->id));
    expect(qualifyingPoints($this->member))->toBe(600);

    CurrentTenant::run(3, fn () => app(VoucherSettings::class)->save(false, true, [], $staff->id));
    expect(qualifyingPoints($this->member))->toBe(700);
});

test('each order\'s qualifying points are rounded down on their own, as points are', function () {
    enableLoyalty(['points_per_ringgit' => '1.50']);
    deliver(paid($this->member, 199));
    deliver(paid($this->member, 199, ['pos_order_id' => 'ORD-2']));

    expect(qualifyingPoints($this->member))->toBe(4);
});

test('12 months rolling counts the 12 months up to the day; the calendar year the more of last year and this year so far', function (string $period, int $qualifying, int $toSilver, int $toGold) {
    enableLoyalty(['tier_period' => $period]);
    // Before the first version, 1 point per RM1.
    deliver(paid($this->member, 60000, ['business_date' => '2025-03-01', 'completed_at' => '2025-03-01T04:00:00Z']));
    deliver(paid($this->member, 20000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-01-02', 'completed_at' => '2026-01-02T04:00:00Z']));

    expect(qualifyingPoints($this->member))->toBe($qualifying)
        ->and(pointsToReach($this->member, 'SILVER'))->toBe($toSilver)
        // What is still to go counts only this year's points: last year's can no longer grow.
        ->and(pointsToReach($this->member, 'GOLD'))->toBe($toGold);
})->with([
    '12 months rolling' => ['rolling_12', 200, 300, 1300],
    'the calendar year' => ['calendar_year', 600, 0, 1300],
]);

test('at the review, the calendar year keeps a tier last year\'s points reach, where 12 months rolling does not', function (string $period, string $tier) {
    enableLoyalty(['tier_period' => $period]);
    deliver(paid($this->member, 60000));
    $this->travelTo('2027-01-05T06:00:00Z');
    // Months on, the till's keys are fetched again.
    test()->keycloak->discovery()->jwks();
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-2', 'business_date' => '2027-01-05', 'completed_at' => '2027-01-05T04:00:00Z']));
    expect(tierNow($this->member)->tier)->toBe('SILVER');

    reviewTiersAt('2027-11-01 00:20');

    expect(tierNow($this->member)->tier)->toBe($tier);
})->with([
    '12 months rolling' => ['rolling_12', 'BRONZE'],
    'the calendar year' => ['calendar_year', 'SILVER'],
]);

test('tiers are reviewed on the 1st of the month, the quarter or the year, once a Member has kept theirs 12 months', function (string $review, string $dayBefore, string $reviewDay) {
    $this->travelTo('2026-05-20T02:00:00Z');
    enableLoyalty(['tier_review' => $review]);
    deliver(paid($this->member, 60000, ['business_date' => '2026-05-20', 'completed_at' => '2026-05-20T01:00:00Z']));
    expect(tierNow($this->member)->tier_review_on->toDateString())->toBe('2027-05-20');

    reviewTiersAt("{$dayBefore} 23:50");
    expect(tierNow($this->member)->tier)->toBe('SILVER');

    reviewTiersAt("{$reviewDay} 00:20");

    expect(tierNow($this->member)->tier)->toBe('BRONZE')
        ->and(tierNow($this->member)->tier_review_on->toDateString())->toBe(CarbonImmutable::parse($reviewDay)->addYear()->toDateString())
        ->and(CurrentTenant::run(3, fn () => TierChange::query()->latest('id')->first()->reason->value))->toBe('review');
})->with([
    'monthly' => ['monthly', '2027-05-31', '2027-06-01'],
    'quarterly' => ['quarterly', '2027-06-30', '2027-07-01'],
    'yearly' => ['yearly', '2027-12-31', '2028-01-01'],
]);

test('a tier is kept 12 months from reaching it, whatever review days come first', function () {
    $this->travelTo('2026-05-20T02:00:00Z');
    enableLoyalty();
    deliver(paid($this->member, 60000, ['business_date' => '2026-05-20', 'completed_at' => '2026-05-20T01:00:00Z']));
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [], 'refund_total' => 60000]));

    reviewTiersAt('2026-06-01 00:20');
    reviewTiersAt('2027-05-01 00:20');
    expect(tierNow($this->member)->tier)->toBe('SILVER');

    reviewTiersAt('2027-06-01 00:20');
    expect(tierNow($this->member)->tier)->toBe('BRONZE');
});

test('a review day the run missed is made up the day after', function () {
    $this->travelTo('2026-05-20T02:00:00Z');
    enableLoyalty();
    deliver(paid($this->member, 60000, ['business_date' => '2026-05-20', 'completed_at' => '2026-05-20T01:00:00Z']));

    reviewTiersAt('2027-06-02 00:20');

    expect(tierNow($this->member)->tier)->toBe('BRONZE')
        ->and(tierNow($this->member)->tier_review_on->toDateString())->toBe('2028-06-02');
});

test('one tier at a time moves a Member down a tier each review day; to the tier they qualify for moves them there at once', function (string $moveDown, array $tiers) {
    $this->travelTo('2026-05-20T02:00:00Z');
    enableLoyalty(['tier_move_down' => $moveDown]);
    deliver(paid($this->member, 160000, ['business_date' => '2026-05-20', 'completed_at' => '2026-05-20T01:00:00Z']));
    expect(tierNow($this->member)->tier)->toBe('GOLD');

    reviewTiersAt('2027-06-01 00:20');
    $first = tierNow($this->member);
    reviewTiersAt('2027-07-01 00:20');

    expect([$first->tier, $first->tier_review_on->toDateString(), tierNow($this->member)->tier])->toBe($tiers);
})->with([
    // Still above the tier they qualify for, they are reviewed again on the next review day.
    'one tier at a time' => ['one_tier', ['SILVER', '2027-07-01', 'BRONZE']],
    'to the tier they qualify for' => ['qualified', ['BRONZE', '2028-06-01', 'BRONZE']],
]);

test('one tier at a time stops at the tier the Member qualifies for', function () {
    $this->travelTo('2026-05-20T02:00:00Z');
    enableLoyalty(['tier_move_down' => 'one_tier']);
    deliver(paid($this->member, 360000, ['business_date' => '2026-05-20', 'completed_at' => '2026-05-20T01:00:00Z']));
    $this->travelTo('2027-01-10T06:00:00Z');
    // Months on, the till's keys are fetched again.
    test()->keycloak->discovery()->jwks();
    deliver(paid($this->member, 160000, ['pos_order_id' => 'ORD-2', 'business_date' => '2027-01-10', 'completed_at' => '2027-01-10T04:00:00Z']));
    expect(tierNow($this->member)->tier)->toBe('PLATINUM');

    reviewTiersAt('2027-06-01 00:20');
    expect(tierNow($this->member)->only(['tier']))->toBe(['tier' => 'GOLD'])
        // Gold is where they qualify, so they keep it 12 months.
        ->and(tierNow($this->member)->tier_review_on->toDateString())->toBe('2028-06-01');
});

test('review days fall on the 1st of the month, the quarter or the year', function (TierReview $review, string $day, string $last, string $next) {
    $on = CarbonImmutable::parse($day);

    expect($review->lastOnOrBefore($on)->toDateString())->toBe($last)
        ->and($review->nextAfter($on)->toDateString())->toBe($next);
})->with([
    [TierReview::Monthly, '2027-05-20', '2027-05-01', '2027-06-01'],
    [TierReview::Monthly, '2027-05-01', '2027-05-01', '2027-06-01'],
    [TierReview::Quarterly, '2027-05-20', '2027-04-01', '2027-07-01'],
    [TierReview::Quarterly, '2027-12-31', '2027-10-01', '2028-01-01'],
    [TierReview::Yearly, '2027-05-20', '2027-01-01', '2028-01-01'],
]);

test('staff save how tiers are counted with the tiers, and the till reads it', function () {
    $user = signInToTenant(Tenant::query()->find(3), ['admin']);

    $this->put('/loyalty', [...ProgrammeVersion::DEFAULTS, 'enabled' => true, 'tier_period' => 'calendar_year', 'tier_review' => 'quarterly', 'tier_move_down' => 'one_tier'])
        ->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => ProgrammeVersion::current()->only(['tier_period', 'tier_review', 'tier_move_down'])))
        ->toEqual(['tier_period' => TierPeriod::CalendarYear, 'tier_review' => TierReview::Quarterly, 'tier_move_down' => TierMoveDown::OneTier]);
    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.tier_period', 'calendar_year')
        ->where('programme.tier_review', 'quarterly')
        ->where('programme.tier_move_down', 'one_tier'));
    posGet('loyalty/programme')->assertJsonPath('tier_counting', ['period' => 'calendar_year', 'review' => 'quarterly', 'move_down' => 'one_tier']);

    $this->put('/loyalty', [...ProgrammeVersion::DEFAULTS, 'enabled' => true, 'tier_period' => 'weekly', 'tier_review' => 'daily', 'tier_move_down' => null])
        ->assertSessionHasErrors(['tier_period', 'tier_review', 'tier_move_down']);
});

test('the migration turns each version\'s RM thresholds into qualifying points at its own base rate, and back', function () {
    enableLoyalty();
    enableLoyalty(['points_per_ringgit' => '2.00'], since: '2026-02-01T00:00:00Z');
    $migration = require database_path('migrations/customer/2026_11_26_000005_tier_counting.php');
    $tiers = fn (): array => CustomerDatabase::connection()->table('loyalty_programme_versions')->orderBy('version')->pluck('tiers')
        ->map(fn (string $json): array => array_column(json_decode($json, true), 'from_points') ?: array_column(json_decode($json, true), 'from_collected'))->all();

    $migration->down();
    // Back in sen: 500 points at 2 points per RM1 were RM250.
    expect($tiers())->toBe([[0, 50000, 150000, 350000], [0, 25000, 75000, 175000]]);

    $migration->up();

    expect($tiers())->toBe([[0, 500, 1500, 3500], [0, 500, 1500, 3500]])
        ->and(CustomerDatabase::connection()->table('loyalty_programme_versions')->distinct()->get(['tier_period', 'tier_review', 'tier_move_down'])->map(fn ($row) => (array) $row)->all())
        ->toBe([['tier_period' => 'rolling_12', 'tier_review' => 'monthly', 'tier_move_down' => 'qualified']]);
});

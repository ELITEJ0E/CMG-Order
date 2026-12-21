<?php

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointLot;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\TierChange;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Finder\Finder;

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

function account(Member $member): MemberPoints
{
    return CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->sole());
}

/**
 * @return array<string, int>
 */
function lotsLeft(Member $member): array
{
    return CurrentTenant::run(3, fn () => PointLot::query()->where('member_id', $member->id)->orderBy('id')->pluck('remaining', 'pos_order_id')->all());
}

/**
 * Run the command at the moment, in Malaysia.
 */
function runAt(string $command, string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse($localTime, 'Asia/Kuala_Lumpur'));
    test()->artisan($command)->assertSuccessful();
}

test('points expire on their day, N months after the business day they were earned on', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000, ['business_date' => '2026-10-20']));
    deliver(paid($this->member, 3000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-10-21']));

    runAt('loyalty:expire-points', '2027-10-19 23:59');
    expect(account($this->member)->balance)->toBe(80);

    runAt('loyalty:expire-points', '2027-10-20 00:05');
    expect(account($this->member)->balance)->toBe(30)
        ->and(array_slice(ledger($this->member), -1))->toBe([['expire', -50, 30, null]])
        ->and(lotsLeft($this->member))->toBe(['ORD-1' => 0, 'ORD-2' => 30]);

    // Run again the same day, nothing more expires.
    runAt('loyalty:expire-points', '2027-10-20 09:00');
    expect(count(ledger($this->member)))->toBe(3);
});

test('points never expire when the programme says so', function () {
    enableLoyalty(['expiry_months' => null]);
    deliver(paid($this->member, 5000));

    runAt('loyalty:expire-points', '2036-01-01 00:05');

    expect(account($this->member)->balance)->toBe(50)
        ->and(CurrentTenant::run(3, fn () => PointLot::query()->sole()->expires_on))->toBeNull();
});

test('spending takes the points that expire first', function () {
    enableLoyalty();
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-NEW', 'business_date' => '2026-10-21']));
    deliver(paid($this->member, 50000, ['pos_order_id' => 'ORD-OLD', 'business_date' => '2026-09-01']));
    $id = holdPoints($this->member, 600, 'ORD-3');

    deliver(paid($this->member, 0, ['pos_order_id' => 'ORD-3', 'reservations' => [$id]]));

    expect(lotsLeft($this->member))->toBe(['ORD-NEW' => 200, 'ORD-OLD' => 0]);
});

test('a tier is reviewed on the first review day 12 months on: kept while the qualifying points still reach it, dropped when they no longer do', function () {
    enableLoyalty();
    $steady = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($this->member, 60000, ['business_date' => '2026-10-20']));
    deliver(paid($steady, 60000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-10-20']));
    // The steady Member keeps spending; the other stops.
    deliver(paid($steady, 60000, ['pos_order_id' => 'ORD-3', 'business_date' => '2027-06-01', 'completed_at' => '2027-06-01T04:00:00Z']));

    // Their 12 months end on 20 Oct, but tiers are reviewed monthly, on the 1st (the default).
    runAt('loyalty:review-tiers', '2027-10-21 00:20');
    expect(account($this->member)->tier)->toBe('SILVER');

    runAt('loyalty:review-tiers', '2027-11-01 00:20');

    expect(account($this->member)->only(['tier']))->toBe(['tier' => 'BRONZE'])
        ->and(account($this->member)->tier_review_on->toDateString())->toBe('2028-11-01')
        ->and(account($steady)->tier)->toBe('SILVER')
        ->and(account($steady)->tier_review_on->toDateString())->toBe('2028-11-01')
        ->and(CurrentTenant::run(3, fn () => TierChange::query()->where('member_id', $this->member->id)->latest('id')->first()->only(['from_tier', 'to_tier'])))->toBe(['from_tier' => 'SILVER', 'to_tier' => 'BRONZE'])
        ->and(CurrentTenant::run(3, fn () => TierChange::query()->where('member_id', $this->member->id)->latest('id')->first()->reason->value))->toBe('review');
});

test('a refund counts against the qualifying points a tier is reviewed on', function () {
    enableLoyalty();
    deliver(paid($this->member, 60000, ['business_date' => '2026-10-20']));
    deliver(paid($this->member, 2000, ['pos_order_id' => 'ORD-2', 'business_date' => '2027-06-01', 'completed_at' => '2027-06-01T04:00:00Z']));
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-2', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1000]], 'refund_total' => 1000]));

    runAt('loyalty:review-tiers', '2027-11-01 00:20');

    expect(account($this->member)->tier)->toBe('BRONZE');
});

test('a Member whose tier the programme no longer has is given the tier their amount gives', function () {
    enableLoyalty();
    deliver(paid($this->member, 160000));
    expect(account($this->member)->tier)->toBe('GOLD');

    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    enableLoyalty(['tiers' => [$tiers[0], $tiers[1], $tiers[3]]], since: '2026-10-21T01:00:00Z');
    // Until the review, they earn at the tier their amount gives.
    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-2', 'completed_at' => '2026-10-21T01:30:00Z']));
    expect(array_column(ledger($this->member), 1))->toBe([1600, 12]);

    runAt('loyalty:review-tiers', '2026-10-22 00:20');

    expect(account($this->member)->tier)->toBe('SILVER')
        ->and(CurrentTenant::run(3, fn () => TierChange::query()->latest('id')->first()->reason->value))->toBe('programme');
});

test('a tier removed by a change that starts on a later day moves its Members at that day\'s review, not before', function () {
    enableLoyalty();
    deliver(paid($this->member, 160000));

    // Saved on 21 Oct to start on 1 Nov (00:00 in Kuala Lumpur).
    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    enableLoyalty(['tiers' => [$tiers[0], $tiers[1], $tiers[3]], 'starts_at' => '2026-10-31T16:00:00Z'], since: '2026-10-21T01:00:00Z');

    runAt('loyalty:review-tiers', '2026-10-31 00:20');
    expect(account($this->member)->tier)->toBe('GOLD');

    // The review on the day the change starts moves them, as Loyalty Rules' form says.
    runAt('loyalty:review-tiers', '2026-11-01 00:20');
    expect(account($this->member)->tier)->toBe('SILVER');
});

test('tiers are not reviewed while loyalty is off', function () {
    enableLoyalty();
    deliver(paid($this->member, 60000));
    enableLoyalty(['enabled' => false], since: '2026-10-21T01:00:00Z');

    runAt('loyalty:review-tiers', '2027-11-01 00:20');

    expect(account($this->member)->tier)->toBe('SILVER');
});

test('balance_after is always the running sum of the entries, and the lots add up to a positive balance', function () {
    enableLoyalty();
    $staff = User::factory()->create();
    deliver(paid($this->member, 12345));
    deliver(paid($this->member, 6789, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-09-01']));
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [], 'refund_total' => 4321]));
    CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(PointsLedger::class)->adjust($this->member->id, -40, $staff, 'Goodwill reversal')));
    CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(PointsLedger::class)->adjust($this->member->id, 15, $staff, 'Birthday')));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-2', 'order_version' => 2]));

    $running = 0;

    foreach (ledger($this->member) as [$kind, $points, $balanceAfter]) {
        $running += $points;
        expect($balanceAfter)->toBe($running);
    }

    expect(account($this->member)->balance)->toBe($running)
        ->and(array_sum(lotsLeft($this->member)))->toBe(max(0, $running));
});

test('staff cannot take more points than the Member can spend', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000));

    expect(fn () => CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(PointsLedger::class)->adjust($this->member->id, -51, User::factory()->create(), 'Too much'))))
        ->toThrow(ValidationException::class);
});

test('the database refuses to change or delete a ledger entry or a programme version', function (string $table) {
    enableLoyalty();
    deliver(paid($this->member, 5000));

    // Each in a transaction of its own (a savepoint), so the refusal leaves the test's transaction usable.
    expect(fn () => CustomerDatabase::transaction(fn () => CustomerDatabase::connection()->table($table)->update(['tenant_id' => 3])))->toThrow(QueryException::class, 'never updated or deleted')
        ->and(fn () => CustomerDatabase::transaction(fn () => CustomerDatabase::connection()->table($table)->delete()))->toThrow(QueryException::class, 'never updated or deleted');
})->with(['point_entries', 'loyalty_programme_versions']);

test('PointEntry rows are written only by the Points Ledger', function () {
    $writers = collect(Finder::create()->files()->in(app_path())->name('*.php'))
        ->filter(fn (SplFileInfo $file): bool => preg_match('/PointEntry::query\(\)->(create|insert|update|delete)|new PointEntry/', (string) file_get_contents($file->getPathname())) === 1)
        ->map(fn (SplFileInfo $file): string => basename($file->getPathname()))
        ->values()
        ->all();

    expect($writers)->toBe(['PointsLedger.php']);
});

<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointLot;
use App\Customer\Loyalty\TierChange;
use App\Customer\Members\Member;
use App\Customer\Pos\PosEvent;
use App\Customer\Pos\PosEventStatus;
use App\Http\Api\ApiProblem;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

function standing(Member $member): ?MemberPoints
{
    return CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->first());
}

/**
 * The order's refund event, for the amount in sen.
 *
 * @return array<string, mixed>
 */
function refund(int $amount, string $posOrderId = 'ORD-1', int $version = 2): array
{
    return posEvent('OrderRefunded', ['pos_order_id' => $posOrderId, 'order_version' => $version, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => $amount]], 'refund_total' => $amount]);
}

test('an order earns what it collected times the base rate and the tier multiplier, rounded down', function () {
    enableLoyalty();

    deliver(paid($this->member, 3190));

    expect(ledger($this->member))->toBe([['earn', 31, 31, 'ORD-1']])
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->sole()->earn_rate))->toBe(1_000_000);

    // RM500 makes the Member Silver; the next order earns 1.25 points per RM1: RM31.80 gives 39.75.
    deliver(paid($this->member, 50000, ['pos_order_id' => 'ORD-2']));
    deliver(paid($this->member, 3180, ['pos_order_id' => 'ORD-3']));

    expect(array_column(ledger($this->member), 1))->toBe([31, 500, 39])
        ->and(standing($this->member)->balance)->toBe(570);
});

test('the base rate may have decimals', function () {
    enableLoyalty(['points_per_ringgit' => '0.50']);

    deliver(paid($this->member, 3190));

    expect(ledger($this->member))->toBe([['earn', 15, 15, 'ORD-1']]);
});

test('a Walk-in earns nothing, and nor does any order while loyalty is off', function () {
    deliver(paid($this->member, 5000));
    enableLoyalty();
    deliver(orderCompleted(['pos_order_id' => 'ORD-2']));

    expect(CurrentTenant::run(3, fn () => PointEntry::query()->count()))->toBe(0);
});

test('an order completed before loyalty was turned on never earns, even when it arrives after', function () {
    enableLoyalty(since: '2026-10-20T05:00:00Z');

    deliver(paid($this->member, 5000));
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-2', 'completed_at' => '2026-10-20T06:00:00Z']));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-2']]);
});

test('an order completed while loyalty was off earns nothing, under the version in force then', function () {
    enableLoyalty();
    enableLoyalty(['enabled' => false], since: '2026-10-20T00:00:00Z');
    enableLoyalty(since: '2026-10-20T08:00:00Z');

    deliver(paid($this->member, 5000));
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-2', 'completed_at' => '2026-10-20T09:00:00Z']));

    expect(array_column(ledger($this->member), 3))->toBe(['ORD-2']);
});

test('an event delivered twice, or an order sent again at the same version, earns once', function () {
    enableLoyalty();
    $event = paid($this->member, 5000);

    deliver($event);
    posPost('events', ['events' => [$event]])->assertJsonPath('results.0.status', 'duplicate');
    deliver(paid($this->member, 5000));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1']]);
});

test('a newer version posts the difference at the rate the order first earned at', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000));
    // A new base rate, and later the Member's tier, never re-price the order (P2).
    enableLoyalty(['points_per_ringgit' => '2.00'], since: '2026-10-20T00:00:00Z');

    deliver(paid($this->member, 8000, ['order_version' => 2]));
    deliver(paid($this->member, 1000, ['order_version' => 3]));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1'], ['order_change', 30, 80, 'ORD-1'], ['order_change', -70, 10, 'ORD-1']]);
});

test('a void takes back what the order earned, and a newer completion earns it again', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1'], ['order_change', -50, 0, 'ORD-1']]);

    deliver(paid($this->member, 5000, ['order_version' => 3]));

    expect(array_column(ledger($this->member), 2))->toBe([50, 0, 50]);
});

test('refunds take back points in proportion, each once, and never more than the order earned', function () {
    enableLoyalty();
    deliver(paid($this->member, 10000));

    deliver(refund(2500));
    deliver(refund(2500, version: 3));

    expect(ledger($this->member))->toBe([['earn', 100, 100, 'ORD-1'], ['order_change', -25, 75, 'ORD-1'], ['order_change', -25, 50, 'ORD-1']])
        ->and(CurrentTenant::run(3, fn () => PosEvent::query()->where('event_type', 'OrderRefunded')->pluck('status')->all()))->toBe([PosEventStatus::Processed, PosEventStatus::Processed]);

    deliver(refund(9000, version: 4));

    expect(array_column(ledger($this->member), 2))->toBe([100, 75, 50, 0]);
});

test('a refund arriving out of order still counts, and leaves the order\'s version alone', function () {
    enableLoyalty();
    deliver(paid($this->member, 10000));
    deliver(refund(2000, version: 3));
    deliver(paid($this->member, 8000, ['order_version' => 2]));

    // Version 2's RM80 less the RM20 refunded.
    expect(standing($this->member)->balance)->toBe(60);
});

test('another Member on a newer version takes the order\'s points from the first', function () {
    enableLoyalty();
    $other = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($this->member, 5000));

    deliver(paid($other, 5000, ['order_version' => 2]));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1'], ['order_change', -50, 0, 'ORD-1']])
        ->and(ledger($other))->toBe([['earn', 50, 50, 'ORD-1']]);
});

test('a refund of points already spent takes the balance below zero; later earnings pay it back first (D7)', function () {
    enableLoyalty();
    deliver(paid($this->member, 10000));
    $reservation = holdPoints($this->member, 100, 'ORD-2', 2000);
    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-2', 'reservations' => [$reservation]]));
    expect(standing($this->member)->balance)->toBe(10);

    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(standing($this->member)->balance)->toBe(-90);
    expect(fn () => holdPoints($this->member, 100, 'ORD-3', 2000))->toThrow(ApiProblem::class, 'The Member can spend 0 points now.');

    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-4']));
    expect(standing($this->member)->balance)->toBe(-40)
        ->and(CurrentTenant::run(3, fn () => PointLot::query()->where('remaining', '>', 0)->count()))->toBe(0);

    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-5']));
    expect(standing($this->member)->balance)->toBe(60)
        ->and(CurrentTenant::run(3, fn () => PointLot::query()->where('remaining', '>', 0)->pluck('remaining', 'pos_order_id')->all()))->toBe(['ORD-5' => 60]);
});

test('a reversal takes from the order\'s own lot first', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000, ['business_date' => '2026-10-01']));
    deliver(paid($this->member, 3000, ['pos_order_id' => 'ORD-2']));

    deliver(refund(3000, 'ORD-2'));

    expect(CurrentTenant::run(3, fn () => PointLot::query()->orderBy('id')->pluck('remaining', 'pos_order_id')->all()))->toBe(['ORD-1' => 50, 'ORD-2' => 0]);
});

test('a Member moves up on the order that crosses a threshold, and keeps the tier for 12 months', function () {
    enableLoyalty();
    deliver(paid($this->member, 49900));
    expect(standing($this->member)->tier)->toBe('BRONZE');

    deliver(paid($this->member, 200, ['pos_order_id' => 'ORD-2']));

    expect(standing($this->member)->only(['tier', 'tier_reached_on', 'tier_review_on']))->toMatchArray(['tier' => 'SILVER'])
        ->and(standing($this->member)->tier_reached_on->toDateString())->toBe('2026-10-21')
        ->and(standing($this->member)->tier_review_on->toDateString())->toBe('2027-10-21')
        // The crossing order earns at the tier the Member had before it.
        ->and(array_column(ledger($this->member), 1))->toBe([499, 2])
        ->and(CurrentTenant::run(3, fn () => TierChange::query()->orderBy('id')->get()->map(fn (TierChange $change) => [$change->from_tier, $change->to_tier, $change->reason->value])->all()))
        ->toBe([[null, 'BRONZE', 'reached'], ['BRONZE', 'SILVER', 'reached']]);
});

test('a voided order does not count toward a tier, and a refunded amount does not either', function () {
    enableLoyalty();
    deliver(paid($this->member, 49000));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));
    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-2']));
    deliver(paid($this->member, 48000, ['pos_order_id' => 'ORD-3']));
    deliver(refund(1000, 'ORD-3'));

    // RM10 + RM480 - RM10 + RM15: RM495, short of Silver's RM500. Without the void and the refund it would be RM995.
    deliver(paid($this->member, 1500, ['pos_order_id' => 'ORD-4']));
    expect(standing($this->member)->tier)->toBe('BRONZE');

    deliver(paid($this->member, 500, ['pos_order_id' => 'ORD-5']));
    expect(standing($this->member)->tier)->toBe('SILVER');
});

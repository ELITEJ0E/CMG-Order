<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\Member;
use App\Customer\Pos\PosEvent;
use App\Customer\Pos\PosEventStatus;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationStatus;
use App\Http\Api\ApiProblem;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aina', 'phone' => '60123456789']);
});

/**
 * Give the Member points by an order earning them at 1 point per RM1.
 */
function earn(Member $member, int $points, string $posOrderId = 'ORD-EARN'): void
{
    deliver(paid($member, $points * 100, ['pos_order_id' => $posOrderId]));
}

function reservation(string $id): Reservation
{
    return CurrentTenant::run(3, fn () => Reservation::query()->findOrFail($id));
}

function lookUpAina(): TestResponse
{
    return posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12']);
}

test('the till reads the programme, with an ETag it can send back for a 304', function () {
    enableLoyalty();

    $response = posGet('loyalty/programme')->assertOk()->assertExactJson([
        'status' => 'active',
        'version' => 1,
        'earn' => ['points_per_ringgit' => 1, 'channels' => ['pos', 'mini_program', 'app']],
        'tiers' => [
            ['code' => 'BRONZE', 'name' => 'Bronze', 'rank' => 1, 'multiplier_bp' => 10000, 'qualifying_points_from' => 0, 'perk' => null],
            ['code' => 'SILVER', 'name' => 'Silver', 'rank' => 2, 'multiplier_bp' => 12500, 'qualifying_points_from' => 500, 'perk' => null],
            ['code' => 'GOLD', 'name' => 'Gold', 'rank' => 3, 'multiplier_bp' => 15000, 'qualifying_points_from' => 1500, 'perk' => null],
            ['code' => 'PLATINUM', 'name' => 'Platinum', 'rank' => 4, 'multiplier_bp' => 20000, 'qualifying_points_from' => 3500, 'perk' => null],
        ],
        'tier_counting' => ['period' => 'rolling_12', 'review' => 'monthly', 'move_down' => 'qualified'],
        'points_name' => ['one' => 'point', 'many' => 'points'],
        'expiry' => ['months' => 12],
    ]);

    $this->getJson('/api/v1/loyalty/programme', posHeaders(headers: ['If-None-Match' => $response->headers->get('ETag')]))->assertStatus(304);

    enableLoyalty(['expiry_months' => null]);

    $this->getJson('/api/v1/loyalty/programme', posHeaders(headers: ['If-None-Match' => $response->headers->get('ETag')]))
        ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('expiry', null);
});

test('a Tenant that never set up its programme is inactive, with the defaults', function () {
    posGet('loyalty/programme')->assertOk()->assertJsonPath('status', 'inactive')->assertJsonPath('version', 0)->assertJsonPath('tiers.0.code', 'BRONZE');
});

test('the till sees the Member\'s tier, points and next tier, and nothing while loyalty is off', function () {
    lookUpAina()->assertOk()->assertJson(['tier' => null, 'points_balance' => 0, 'points_held' => 0, 'points_available' => 0, 'points_expiring' => null, 'next_tier' => null]);

    enableLoyalty();
    earn($this->member, 420);
    holdPoints($this->member, 300);

    lookUpAina()->assertOk()->assertExactJson([
        'member_id' => $this->member->id,
        'first_name' => 'Aina',
        'tier' => ['code' => 'BRONZE', 'name' => 'Bronze', 'multiplier_bp' => 10000, 'perk' => null],
        'points_balance' => 420,
        'points_held' => 300,
        'points_available' => 120,
        'points_expiring' => ['points' => 420, 'on' => '2027-10-20'],
        'points_name' => ['one' => 'point', 'many' => 'points'],
        'next_tier' => ['code' => 'SILVER', 'name' => 'Silver', 'points_to_go' => 80],
    ]);
});

test('Genie POS can no longer spend points at the till', function () {
    enableLoyalty();
    earn($this->member, 500);
    $id = holdPoints($this->member, 100);

    posPost('points/reservations', ['member_id' => $this->member->id, 'points' => 100, 'pos_order_id' => 'ORD-1', 'outlet_id' => 'OUT-12', 'amount_due' => 5000])->assertNotFound();
    posPost("reservations/{$id}/release", [])->assertNotFound();

    expect(reservation($id)->status)->toBe(ReservationStatus::Held);
});

test('a completed order that lists the reservation held for it spends the points, once', function () {
    enableLoyalty();
    earn($this->member, 500);
    $id = holdPoints($this->member, 300, amountDue: 3180);

    deliver(paid($this->member, 2880, ['reservations' => [$id]]));

    expect(reservation($id)->only(['status', 'confirmed_late']))->toBe(['status' => ReservationStatus::Confirmed, 'confirmed_late' => false])
        // RM500 made the Member Silver, so RM28.80 earns 36.
        ->and(ledger($this->member))->toBe([['earn', 500, 500, 'ORD-EARN'], ['redeem', -300, 200, 'ORD-1'], ['earn', 36, 236, 'ORD-1']]);

    // A newer version of the order lists it again: it is spent once.
    deliver(paid($this->member, 2880, ['order_version' => 2, 'reservations' => [$id]]));
    expect(count(ledger($this->member)))->toBe(3);
});

test('a reservation held for another order is never confirmed by this one', function () {
    enableLoyalty();
    earn($this->member, 500);
    $id = holdPoints($this->member, 300, 'ORD-2');

    deliver($event = paid($this->member, 2880, ['reservations' => [$id]]));

    expect(CurrentTenant::run(3, fn () => PosEvent::query()->where('event_id', $event['event_id'])->sole()->only(['status', 'failure'])))
        ->toBe(['status' => PosEventStatus::Failed, 'failure' => 'reservation_not_for_order'])
        ->and(reservation($id)->status)->toBe(ReservationStatus::Held);
});

test('an order has one points reservation in use', function () {
    enableLoyalty();
    earn($this->member, 500);
    holdPoints($this->member, 100);

    expect(fn () => holdPoints($this->member, 200))->toThrow(ApiProblem::class, 'The order already has a points reservation.');
});

test('a reservation not confirmed in time expires, and its points are free again', function () {
    enableLoyalty();
    earn($this->member, 500);
    // Held until now: due to expire. Travelling in time would expire the cached Keycloak keys.
    $id = holdPoints($this->member, 500, hours: 0);

    $this->artisan('reservations:expire')->expectsOutputToContain('Expired 1 reservation.');

    expect(reservation($id)->status)->toBe(ReservationStatus::Expired);
    holdPoints($this->member, 500, 'ORD-2');
});

test('a reservation confirmed after it expired is still spent, and marked late, even below zero (P3)', function () {
    enableLoyalty();
    earn($this->member, 500);
    $late = holdPoints($this->member, 500, hours: 0);
    $this->artisan('reservations:expire');
    // The points were spent elsewhere in the meantime.
    deliver(paid($this->member, 0, ['pos_order_id' => 'ORD-2', 'reservations' => [holdPoints($this->member, 500, 'ORD-2')]]));

    deliver(paid($this->member, 0, ['reservations' => [$late]]));

    expect(reservation($late)->only(['status', 'confirmed_late']))->toBe(['status' => ReservationStatus::Confirmed, 'confirmed_late' => true])
        ->and(CurrentTenant::run(3, fn () => MemberPoints::query()->sole()->balance))->toBe(-500);
});

test('a reservation the CDP has not stored yet keeps the event waiting, to be tried again', function () {
    enableLoyalty();
    deliver($event = paid($this->member, 1000, ['reservations' => [(string) Str::uuid()]]));

    expect(CurrentTenant::run(3, fn () => PosEvent::query()->where('event_id', $event['event_id'])->sole()->status))->toBe(PosEventStatus::Pending)
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->count()))->toBe(0);
});

test('a reservation ID that cannot exist fails the event at once', function () {
    deliver($event = paid($this->member, 1000, ['reservations' => ['r-77']]));

    expect(CurrentTenant::run(3, fn () => PosEvent::query()->where('event_id', $event['event_id'])->sole()->only(['status', 'failure'])))
        ->toBe(['status' => PosEventStatus::Failed, 'failure' => 'reservation_not_found']);
});

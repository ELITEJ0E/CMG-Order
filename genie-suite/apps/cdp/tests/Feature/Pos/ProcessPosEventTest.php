<?php

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Orders\PosOrder;
use App\Customer\Pos\AcceptPosEvents;
use App\Customer\Pos\ApplyPosEvent;
use App\Customer\Pos\PosEvent;
use App\Customer\Pos\PosEventStatus;
use App\Customer\Pos\ProcessPosEvent;
use App\Customer\Pos\Producer;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

function order(string $posOrderId = 'ORD-1'): ?PosOrder
{
    return CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', $posOrderId)->first());
}

/**
 * @param  array<string, mixed>  $member
 * @return array<string, mixed>
 */
function capturedOffline(array $member = []): array
{
    return orderCompleted(['captured_offline' => true, 'member' => [
        'phone' => '+60123456789',
        'first_name' => 'Aina',
        'email' => 'aina@example.my',
        'consent' => ['sms' => true, 'email' => true, 'whatsapp' => false],
        'asked_by' => ['pos_staff_id' => 'STF-4'],
        ...$member,
    ]]);
}

test('a Walk-in order is stored with no Member', function () {
    deliver($event = orderCompleted());

    expect(order()->only(['member_id', 'order_version', 'outlet_id', 'channel', 'order_type', 'collected', 'currency', 'captured_offline', 'voided_at']))
        ->toBe(['member_id' => null, 'order_version' => 1, 'outlet_id' => 'OUT-12', 'channel' => 'pos', 'order_type' => 'dine_in', 'collected' => 3180, 'currency' => 'MYR', 'captured_offline' => false, 'voided_at' => null])
        ->and(order()->business_date->toDateString())->toBe('2026-10-20')
        ->and(order()->completed_at->toIso8601ZuluString())->toBe('2026-10-20T04:16:00Z')
        ->and(storedEvent($event)->status)->toBe(PosEventStatus::Processed)
        ->and(storedEvent($event)->processed_at)->not->toBeNull();
});

test('a delivery platform\'s order is stored as Genie POS sends it, with no Member', function () {
    deliver($event = orderCompleted(['channel' => 'grabfood', 'order_type' => 'delivery']));

    expect(order()->only(['member_id', 'channel', 'order_type']))->toBe(['member_id' => null, 'channel' => 'grabfood', 'order_type' => 'delivery'])
        ->and(storedEvent($event)->status)->toBe(PosEventStatus::Processed);
});

test('an order keeps its sales before discounts and the discounts, for Campaign Results (slice 11, D5)', function () {
    deliver(orderCompleted(['totals' => ['gross' => 4000, 'promotion_discount' => 300, 'voucher_discount' => 500, 'service_charge' => 320, 'collected' => 3520, 'currency' => 'MYR']]));
    deliver(orderCompleted(['pos_order_id' => 'ORD-2']));

    expect(order()->only(['gross', 'promotion_discount', 'voucher_discount', 'collected']))
        ->toBe(['gross' => 4000, 'promotion_discount' => 300, 'voucher_discount' => 500, 'collected' => 3520])
        ->and(order('ORD-2')->only(['gross', 'promotion_discount', 'voucher_discount']))
        ->toBe(['gross' => 3180, 'promotion_discount' => 0, 'voucher_discount' => 0]);
});

test('an order for a Member looked up online is one of their Visits', function () {
    $member = Member::factory()->create(['tenant_id' => 3]);

    deliver(orderCompleted(['member' => ['member_id' => $member->id]]));

    expect(CurrentTenant::run(3, fn () => $member->visits()->pluck('pos_order_id')->all()))->toBe(['ORD-1']);
});

test('a Member of another Tenant is never linked: the event fails with member_not_found', function () {
    $other = Member::factory()->create();

    deliver($event = orderCompleted(['member' => ['member_id' => $other->id]]));

    expect(order())->toBeNull()
        ->and(storedEvent($event)->only(['status', 'failure']))->toBe(['status' => PosEventStatus::Failed, 'failure' => 'member_not_found']);
});

test('a customer captured offline is signed up when the order was completed, with the consent recorded at the till', function () {
    $this->travelTo('2026-10-22T09:00:00Z');
    deliver(capturedOffline());

    CurrentTenant::run(3, function () {
        $member = Member::query()->sole();

        expect(order()->member_id)->toBe($member->id)
            ->and(order()->captured_offline)->toBeTrue()
            ->and($member->only(['phone', 'first_name', 'email', 'joined_outlet_id']))->toBe(['phone' => '60123456789', 'first_name' => 'Aina', 'email' => 'aina@example.my', 'joined_outlet_id' => 'OUT-12'])
            ->and($member->created_at->toIso8601ZuluString())->toBe('2026-10-20T04:16:00Z')
            // Written now, so the warehouse's next load picks the Member up.
            ->and($member->updated_at->toIso8601ZuluString())->toBe('2026-10-22T09:00:00Z')
            ->and(MemberConsent::query()->orderBy('channel')->get()->map(fn (MemberConsent $row) => [$row->channel->value, $row->granted, $row->pos_staff_id, $row->recorded_at->toIso8601ZuluString()])->all())
            ->toBe([['email', true, 'STF-4', '2026-10-20T04:16:00Z'], ['sms', true, 'STF-4', '2026-10-20T04:16:00Z'], ['whatsapp', false, 'STF-4', '2026-10-20T04:16:00Z']]);
    });
});

test('without consent, the customer is signed up with none recorded', function () {
    deliver(orderCompleted(['captured_offline' => true, 'member' => ['phone' => '+60123456789', 'first_name' => 'Aina']]));

    CurrentTenant::run(3, fn () => expect(Member::query()->count())->toBe(1)->and(MemberConsent::query()->count())->toBe(0));
});

test('consent to email stands without a usable email, which is not kept (R4)', function (?string $email) {
    deliver(capturedOffline(['email' => $email]));

    CurrentTenant::run(3, fn () => expect(Member::query()->sole()->email)->toBeNull()
        ->and(MemberConsent::query()->where('granted', true)->pluck('channel')->map->value->sort()->values()->all())->toBe(['email', 'sms']));
})->with(['none' => [null], 'blank' => ['  '], 'not an email' => ['aina@']]);

test('a phone that is already a Member links the order to them, unchanged', function () {
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Nur']);

    deliver(capturedOffline(['phone' => '012-345 6789']));

    CurrentTenant::run(3, fn () => expect(order()->member_id)->toBe($member->id)
        ->and(Member::query()->sole()->first_name)->toBe('Nur')
        ->and(MemberConsent::query()->count())->toBe(0));
});

test('a phone that is not a Malaysian mobile makes the order a Walk-in', function () {
    deliver(capturedOffline(['phone' => '03-1234 5678']));

    expect(order()->member_id)->toBeNull()
        ->and(CurrentTenant::run(3, fn () => Member::query()->count()))->toBe(0);
});

test('the newest version of an order wins, whatever order its events arrive in', function () {
    deliver(orderCompleted(['order_version' => 2, 'totals' => ['gross' => 5000, 'collected' => 5000, 'currency' => 'MYR']]));
    deliver($older = orderCompleted(['order_version' => 1]));

    expect(order()->only(['order_version', 'collected']))->toBe(['order_version' => 2, 'collected' => 5000])
        ->and(storedEvent($older)->only(['status', 'superseded_by_version']))->toBe(['status' => PosEventStatus::Superseded, 'superseded_by_version' => 2]);

    deliver(orderCompleted(['order_version' => 3, 'totals' => ['gross' => 4000, 'collected' => 4000, 'currency' => 'MYR']]));

    expect(order()->only(['order_version', 'collected']))->toBe(['order_version' => 3, 'collected' => 4000]);
});

test('a void marks the order and takes it out of its Member\'s Visits, unless the order has a newer version', function () {
    $member = Member::factory()->create(['tenant_id' => 3]);
    $visits = fn (): array => CurrentTenant::run(3, fn () => $member->visits()->pluck('pos_order_id')->all());
    deliver(orderCompleted(['member' => ['member_id' => $member->id]]));
    deliver($void = posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2], ['occurred_at' => '2026-10-20T05:00:00Z']));

    expect(order()->voided_at->toIso8601ZuluString())->toBe('2026-10-20T05:00:00Z')
        ->and(order()->order_version)->toBe(2)
        ->and(storedEvent($void)->status)->toBe(PosEventStatus::Processed)
        ->and($visits())->toBe([]);

    deliver(orderCompleted(['order_version' => 3, 'member' => ['member_id' => $member->id]]));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(order()->voided_at)->toBeNull()
        ->and($visits())->toBe(['ORD-1']);
});

test('a failure while processing leaves nothing behind: no Member, consent or order', function () {
    Queue::fake();
    deliver($event = capturedOffline());
    PosOrder::creating(fn () => throw new RuntimeException('The order cannot be stored.'));

    expect(fn () => (new ProcessPosEvent(3, $event['event_id']))->handle(app(ApplyPosEvent::class)))->toThrow(RuntimeException::class);

    CurrentTenant::run(3, function () use ($event): void {
        expect(Member::query()->count())->toBe(0)
            ->and(MemberConsent::query()->count())->toBe(0)
            ->and(PosOrder::query()->count())->toBe(0)
            ->and(storedEvent($event)->status)->toBe(PosEventStatus::Pending);
    });
});

test('an accepted event and its job are stored in one transaction on the Customer API\'s database', function () {
    config(['queue.connections.customer.driver' => 'database', 'queue.connections.customer.after_commit' => false]);
    $jobs = fn (): int => CustomerDatabase::connection()->table('jobs')->count();
    // As POST /events hands them over: decoded from JSON, with objects for JSON objects.
    $accept = fn (array $event): string => app(AcceptPosEvents::class)->handle([json_decode(json_encode($event))], Producer::GeniePos)[0]->status;

    CurrentTenant::run(3, function () use ($jobs, $accept): void {
        expect(fn () => CustomerDatabase::transaction(function () use ($accept, $jobs): void {
            // The job is already stored inside the transaction, not queued once it commits.
            expect($accept(orderCompleted()))->toBe('accepted')->and($jobs())->toBe(1);

            throw new RuntimeException('The transaction is rolled back.');
        }))->toThrow(RuntimeException::class, 'The transaction is rolled back.');

        expect(PosEvent::query()->count())->toBe(0)->and($jobs())->toBe(0);

        expect($accept($event = orderCompleted()))->toBe('accepted');

        expect(storedEvent($event)->status)->toBe(PosEventStatus::Pending)
            ->and($jobs())->toBe(1)
            ->and(CustomerDatabase::connection()->table('jobs')->value('payload'))->toContain($event['event_id']);
    });
});

test('a void that arrives before its order waits for it', function () {
    deliver($void = posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(storedEvent($void)->status)->toBe(PosEventStatus::Pending);

    deliver(orderCompleted());
    $this->travel(61)->minutes();
    $this->artisan('pos-events:retry', ['--stale' => true])->assertSuccessful();

    expect(storedEvent($void)->status)->toBe(PosEventStatus::Processed)
        ->and(order()->voided_at)->not->toBeNull();
});

test('a refund adds to what the order refunded, and leaves its version and Visit as they were', function () {
    deliver(orderCompleted());
    deliver($refund = posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1590]], 'refund_total' => 1590]));

    expect(storedEvent($refund)->status)->toBe(PosEventStatus::Processed)
        ->and(order()->only(['order_version', 'collected', 'refunded', 'voided_at']))->toBe(['order_version' => 1, 'collected' => 3180, 'refunded' => 1590, 'voided_at' => null]);
});

test('a refund that arrives before its order waits for it', function () {
    deliver($refund = posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [], 'refund_total' => 1000]));

    expect(storedEvent($refund)->status)->toBe(PosEventStatus::Pending);
});

test('failed events are queued again by pos-events:retry, and only those asked for', function () {
    $id = (string) Str::uuid();
    deliver($missing = orderCompleted(['member' => ['member_id' => $id]]));
    deliver($other = orderCompleted(['pos_order_id' => 'ORD-2', 'member' => ['member_id' => (string) Str::uuid()]]));
    Member::factory()->create(['id' => $id, 'tenant_id' => 3]);

    $this->artisan('pos-events:retry', ['--failure' => 'member_not_found', '--tenant' => '4'])->expectsOutputToContain('Queued 0 failed POS events.');
    $this->artisan('pos-events:retry', ['--failure' => 'member_not_found', '--tenant' => '3'])->expectsOutputToContain('Queued 2 failed POS events.');

    expect(order()->member_id)->toBe($id)
        ->and(storedEvent($missing)->only(['status', 'failure', 'failure_detail']))->toBe(['status' => PosEventStatus::Processed, 'failure' => null, 'failure_detail' => null])
        ->and(storedEvent($other)->status)->toBe(PosEventStatus::Failed);
});

test('POS events are never pruned: they hold order data the CDP keeps nowhere else yet', function () {
    deliver($processed = orderCompleted());
    deliver($failed = orderCompleted(['pos_order_id' => 'ORD-2', 'member' => ['member_id' => (string) Str::uuid()]]));

    $this->travel(400)->days();
    $this->artisan('model:prune', ['--model' => [PosEvent::class]])->assertSuccessful();
    $scheduled = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

    expect(class_uses_recursive(PosEvent::class))->not->toContain(MassPrunable::class)
        ->and($scheduled)->toContain('model:prune')->not->toContain('PosEvent')
        ->and(CurrentTenant::run(3, fn () => PosEvent::query()->orderBy('id')->pluck('event_id')->all()))
        ->toBe([$processed['event_id'], $failed['event_id']]);
});

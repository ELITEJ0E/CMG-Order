<?php

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\AuditAction;
use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAddress;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Orders\PosOrder;
use App\Customer\Pos\PosEventStatus;
use App\Customer\Reservations\Reservation;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->member = Member::factory()->for($this->tenant)->withConsent(['sms' => true, 'email' => false])
        ->create(['phone' => '60123456789', 'first_name' => 'Aina', 'created_at' => now()->subMonth()]);
});

/*
| Anonymise (HITL 10b, ADR-043) replaces Delete Member: the Member keeps their row, Member ID, orders and points, and
| their personal data moves to `anonymised_members`, shown nowhere. The CDP's screens leave them out but the Closed tab
| and their orders; the warehouse keeps counting them.
*/

/**
 * The Member, anonymised or not.
 */
function trashed(Member $member): Member
{
    return CurrentTenant::run($member->tenant_id, fn (): Member => Member::withTrashed()->findOrFail($member->id));
}

/**
 * The Member's current consent on each channel: true, false, or null when never asked.
 *
 * @return array<string, bool|null>
 */
function currentConsent(Member $member): array
{
    $current = CurrentTenant::run($member->tenant_id, fn () => MemberConsent::current()->where('member_id', $member->id)->get()->keyBy(fn (MemberConsent $consent) => $consent->channel->value));

    return collect(Channel::cases())->mapWithKeys(fn (Channel $channel): array => [$channel->value => $current[$channel->value]->granted ?? null])->all();
}

test('an admin anonymises a Member: their personal data moves to the archive, their marketing stops, points held are let go, and it is audited', function () {
    enableLoyalty(['points_to_cash' => true]);
    deliver(paid($this->member, 100000));
    $held = holdPoints($this->member, 500, (string) Str::uuid());
    $user = signInToTenant($this->tenant, ['admin']);

    $email = $this->member->email;

    $this->post("/members/{$this->member->id}/anonymise", ['reason' => 'Asked by email on 28 Oct'])
        ->assertRedirect("/members/{$this->member->id}")
        ->assertSessionHas('status', 'Member anonymised. Their personal data is removed; Member ID CUS-000001 is kept.');

    $row = trashed($this->member);
    expect($row->deleted_at?->toIso8601String())->toBe('2026-10-28T04:00:00+00:00')
        ->and($row->only('phone', 'first_name', 'last_name', 'email', 'birthday', 'gender', 'code'))->toBe([
            'phone' => null, 'first_name' => null, 'last_name' => null, 'email' => null, 'birthday' => null, 'gender' => null,
            'code' => 'CUS-000001',
        ])
        ->and((array) CustomerDatabase::connection()->table('anonymised_members')->sole())->toMatchArray([
            'member_id' => $this->member->id, 'tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina', 'email' => $email,
        ])
        ->and(currentConsent($this->member))->toBe(['sms' => false, 'email' => false, 'whatsapp' => null, 'push' => null]);

    CurrentTenant::run(3, function () use ($user, $held) {
        // Only the consent that was given is withdrawn, by the anonymising.
        expect(MemberConsent::query()->where('member_id', $this->member->id)->where('source', 'deletion')->pluck('channel')->map->value->all())->toBe(['sms'])
            ->and(Reservation::query()->find($held)->status->value)->toBe('released')
            ->and(MemberAudit::query()->sole()->only('action', 'user_id', 'changes'))->toEqual([
                'action' => AuditAction::Deleted, 'user_id' => $user->id, 'changes' => ['reason' => 'Asked by email on 28 Oct'],
            ]);
    });

    // The ledger is kept as it was, and so are the points: an anonymised Member's figures do not change.
    expect(ledger($this->member))->toBe([['earn', 1000, 1000, 'ORD-1']]);
});

test('the Member\'s delivery addresses move to the archive with the rest of their personal data (HITL 11)', function () {
    $address = giveAddress($this->member);
    signInToTenant($this->tenant, ['admin']);

    $this->post("/members/{$this->member->id}/anonymise")->assertRedirect("/members/{$this->member->id}");

    // jsonb keeps its keys in its own order.
    expect(json_decode(CustomerDatabase::connection()->table('anonymised_members')->value('addresses'), true))->toEqual([[
        'id' => $address->id, 'label' => 'home', 'line1' => '12, Jalan Telawi 3', 'line2' => null, 'postcode' => '59100',
        'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur', 'primary' => true,
    ]])->and(CurrentTenant::run(3, fn () => MemberAddress::query()->count()))->toBe(0);

    // The app can no longer reach them.
    appGet("members/{$this->member->id}/addresses")->assertNotFound()->assertJsonPath('code', 'member_not_found');
});

test('a Member anonymised with no addresses keeps none in the archive', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->post("/members/{$this->member->id}/anonymise")->assertRedirect("/members/{$this->member->id}");

    expect(CustomerDatabase::connection()->table('anonymised_members')->value('addresses'))->toBeNull();
});

test('the reason is optional, and at most 200 characters', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->post("/members/{$this->member->id}/anonymise", ['reason' => str_repeat('a', 201)])->assertSessionHasErrors('reason');
    expect(trashed($this->member)->deleted_at)->toBeNull();

    $this->post("/members/{$this->member->id}/anonymise")->assertRedirect("/members/{$this->member->id}");
    expect(trashed($this->member)->deleted_at)->not->toBeNull()
        ->and(CurrentTenant::run(3, fn () => MemberAudit::query()->sole()->changes))->toBeNull();
});

test('anonymising needs members.delete, which only admins have', function (string $role) {
    signInToTenant($this->tenant, [$role]);

    $this->post("/members/{$this->member->id}/anonymise")->assertForbidden();

    expect(trashed($this->member)->deleted_at)->toBeNull()
        ->and(currentConsent($this->member)['sms'])->toBeTrue();
})->with(['support', 'marketer', 'analyst']);

test('the profile offers Anonymise to admins only', function () {
    signInToTenant($this->tenant, ['support']);
    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page->where('can.delete', false));

    signInToTenant($this->tenant, ['admin']);
    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page->where('can.delete', true));
});

test('an anonymised Member leaves every tab but Closed, which lists them by Member ID only; nothing finds their personal data', function () {
    $other = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['first_name' => 'Mei']);
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->where('tabs.members', 1)->where('tabs.active', 0)->where('tabs.lapsing', 0)->where('tabs.reachable', 1)->where('tabs.closed', 1)
        ->where('list.rows', fn ($rows) => collect($rows)->pluck('id')->all() === [$other->id]));

    $this->get('/members?filter[stage]=anonymised')->assertInertia(fn ($page) => $page
        ->where('list.rows', fn ($rows) => collect($rows)->map(fn (array $row): array => Arr::only($row, ['id', 'code', 'phone', 'name', 'stage']))->all() === [
            ['id' => $this->member->id, 'code' => 'CUS-000001', 'phone' => null, 'name' => null, 'stage' => 'anonymised'],
        ]));
    foreach (['Aina', '0123456789', 'example'] as $words) {
        $this->get("/members?filter[stage]=anonymised&q={$words}")->assertInertia(fn ($page) => $page->where('list.rows', []));
    }
    $this->get('/members?filter[stage]=anonymised&q=cus-000001')->assertInertia(fn ($page) => $page->where('list.rows.0.id', $this->member->id));
});

test('an anonymised Member\'s profile is their Member ID and orders; nothing else of theirs can be opened or changed', function () {
    enableLoyalty();
    deliver(paid($this->member, 100000));
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    $this->get("/members/{$this->member->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Members/Anonymised')
        ->where('member', ['id' => $this->member->id, 'code' => 'CUS-000001', 'joinedAt' => '2026-09-28T04:00:00+00:00', 'anonymisedAt' => '2026-10-28T04:00:00+00:00'])
        ->where('orders.rows.0.order', 'ORD-1')
        ->missing('member.name')->missing('member.phone'));
    $this->post("/members/{$this->member->id}/export")->assertNotFound();
    $this->post("/members/{$this->member->id}/do-not-market", ['via' => 'hq_crm'])->assertNotFound();
    $this->post("/members/{$this->member->id}/anonymise")->assertNotFound();
    expect(CurrentTenant::run(3, fn () => MemberAudit::query()->count()))->toBe(1);
});

test('Genie POS and the mini program find no anonymised Member, and an order naming one is kept as theirs, earning nothing (R15)', function () {
    enableLoyalty(['points_to_cash' => true]);
    deliver(paid($this->member, 100000));
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertNotFound()->assertJsonPath('code', 'member_not_found');
    holdPointsOnOrder(['member_id' => $this->member->id, 'order_id' => (string) Str::uuid(), 'outlet_id' => 'OUT-12', 'amount_due' => 2190, 'points' => 500])
        ->assertNotFound()->assertJsonPath('code', 'member_not_found');

    // Completed before the anonymising, reported after it: the order is kept (slice 5, D7) as the Member's, as their
    // earlier orders are, and it earns nothing.
    deliver($event = paid($this->member, 2000, ['pos_order_id' => 'ORD-2']));
    expect(storedEvent($event)->status)->toBe(PosEventStatus::Processed)
        ->and(CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-2')->sole()->member_id))->toBe($this->member->id)
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->where('pos_order_id', 'ORD-2')->exists()))->toBeFalse();

    // An order they earned on before the anonymising still follows its changes: a refund takes back what it no longer earns.
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 50000]], 'refund_total' => 50000]));
    expect(ledger($this->member))->toBe([['earn', 1000, 1000, 'ORD-1'], ['order_change', -500, 500, 'ORD-1']]);
});

test('the anonymised Member\'s phone signs up again at Genie POS as a new Member, who starts afresh', function () {
    enableLoyalty();
    deliver(paid($this->member, 100000));
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    $id = posPost('members', ['phone' => '+60123456789', 'first_name' => 'Aina', 'outlet_id' => 'OUT-12', 'consent' => ['sms' => false, 'email' => false, 'whatsapp' => false], 'asked_by' => ['pos_staff_id' => 'STF-4']])
        ->assertCreated()->assertJson(['points_balance' => 0])->json('member_id');

    expect($id)->not->toBe($this->member->id);
    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertOk()->assertJsonPath('member_id', $id);
});

test('the anonymised Member\'s phone signs in to the mini program as a new Member', function () {
    $otp = fakeOtpSender();
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    $challenge = signInCode('0123456789')->assertCreated()->json('challenge_id');
    $id = verifySignIn($challenge, $otp->last(), ['outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => false]])
        ->assertCreated()->json('member.member_id');

    expect($id)->not->toBe($this->member->id)
        ->and(trashed($this->member)->phone_verified_at)->toBeNull();
});

test('a Broadcast that still lists an anonymised Member sends them nothing', function () {
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$this->member->id}/anonymise");

    // The warehouse is a day behind, so the Segment may still name them.
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(7, SmsText::of('RM0 Hungry House: 20% off.'), [$this->member->id]));

    expect(CurrentTenant::run(3, fn () => SmsDelivery::query()->sole()->status->value))->toBe('skipped');
});

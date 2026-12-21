<?php

use App\Customer\Members\Member;
use App\Customer\Rewards\ExchangeReward;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Voucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T04:00:00Z');
    $this->voucher = makeVoucher(['name' => 'RM5 off', 'description' => 'Any bill.']);
});

test('admins and marketers manage Rewards, as they do Vouchers; support and analysts get a 403 on every route', function (string $role, bool $allowed) {
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    signInToTenant($this->tenant, [$role]);

    $status = fn (int $ok): int => $allowed ? $ok : 403;
    $this->get('/rewards')->assertStatus($status(200));
    $this->get('/rewards/create')->assertStatus($status(200));
    $this->get("/rewards/{$reward->id}")->assertStatus($status(200));

    if (! $allowed) {
        $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => 1, 'active' => true])->assertForbidden();
        $this->put("/rewards/{$reward->id}", ['points' => 1, 'active' => true])->assertForbidden();
    }
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('staff offer a Voucher for points; the shop shows the Voucher\'s name and description unless they write their own', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/rewards/create')->assertInertia(fn ($page) => $page->component('Rewards/Edit')->where('vouchers.0.id', $this->voucher->id));

    $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => '150', 'name' => ' ', 'description' => '', 'active' => true])
        ->assertRedirect('/rewards/'.CurrentTenant::run(3, fn () => Reward::query()->sole()->id))
        ->assertSessionHas('status', 'Reward saved. Members can exchange points for it in the app now.');

    $reward = CurrentTenant::run(3, fn () => Reward::query()->sole());
    expect([$reward->name, $reward->description, $reward->points, $reward->active, $reward->tiers])->toBe(['RM5 off', 'Any bill.', 150, true, null]);

    // Offered already, it can be offered again at another price (13e, D7).
    $this->get('/rewards/create')->assertInertia(fn ($page) => $page->where('vouchers.0.id', $this->voucher->id));
    $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => 100, 'name' => 'RM5 off, Gold price', 'active' => true, 'tiers' => ['GOLD']])->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => Reward::query()->orderBy('id')->get()->map(fn (Reward $reward) => [$reward->voucher_id, $reward->points, $reward->tiers])->all()))
        ->toBe([[$this->voucher->id, 150, null], [$this->voucher->id, 100, ['GOLD']]]);
});

test('staff limit a Reward to some of the programme\'s Tiers, or offer it to every Member (13e)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/rewards/create')->assertInertia(fn ($page) => $page->where('tiers', [
        ['code' => 'BRONZE', 'name' => 'Bronze'], ['code' => 'SILVER', 'name' => 'Silver'], ['code' => 'GOLD', 'name' => 'Gold'], ['code' => 'PLATINUM', 'name' => 'Platinum'],
    ]));

    $offer = fn (mixed $tiers) => $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => 100, 'active' => true, 'tiers' => $tiers]);
    $offer([])->assertSessionHasErrors(['tiers' => 'Tick at least one Tier, or offer it to every Member.']);
    $offer(['DIAMOND'])->assertSessionHasErrors(['tiers.0' => 'One of the ticked Tiers is no longer in the loyalty programme.']);
    $offer(['GOLD', 'GOLD'])->assertSessionHasErrors('tiers.0');
    $offer('GOLD')->assertSessionHasErrors('tiers');
    $offer(['GOLD', 'PLATINUM'])->assertSessionHasNoErrors();

    $reward = CurrentTenant::run(3, fn () => Reward::query()->sole());
    expect($reward->tiers)->toBe(['GOLD', 'PLATINUM']);
    $this->get('/rewards')->assertInertia(fn ($page) => $page->where('rewards.0.tiers', [['code' => 'GOLD', 'name' => 'Gold'], ['code' => 'PLATINUM', 'name' => 'Platinum']]));

    $this->put("/rewards/{$reward->id}", ['points' => 100, 'active' => true, 'tiers' => null])->assertSessionHasNoErrors();
    expect($reward->fresh()->tiers)->toBeNull();
});

test('a Tier the programme no longer has keeps no name, and saving needs current Tiers only (13e, D9)', function () {
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'Old', 'points' => 100, 'active' => true, 'tiers' => ['DIAMOND', 'GOLD'], 'created_by' => 1]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/rewards/{$reward->id}")->assertInertia(fn ($page) => $page->where('reward.tiers', [['code' => 'DIAMOND', 'name' => null], ['code' => 'GOLD', 'name' => 'Gold']]));
    $this->put("/rewards/{$reward->id}", ['points' => 100, 'active' => true, 'tiers' => ['DIAMOND', 'GOLD']])->assertSessionHasErrors('tiers.0');
    $this->put("/rewards/{$reward->id}", ['points' => 100, 'active' => true, 'tiers' => ['GOLD']])->assertSessionHasNoErrors();
});

test('a Reward needs a Voucher that can still be issued, and a whole price of at least 1 point', function (array $body, string $field) {
    signInToTenant($this->tenant, ['marketer']);
    $ended = makeVoucher(['name' => 'Ended', 'ended_at' => now()]);
    $expired = makeVoucher(['name' => 'Expired', 'valid_until' => '2026-10-28']);

    $body = array_map(fn (mixed $value) => match ($value) {
        'ended' => $ended->id,
        'expired' => $expired->id,
        default => $value,
    }, $body);

    $this->post('/rewards', [...['voucher_id' => $this->voucher->id, 'points' => 100, 'active' => true], ...$body])->assertSessionHasErrors($field);
    $this->get('/rewards/create')->assertInertia(fn ($page) => $page->where('vouchers.0.id', $this->voucher->id)->count('vouchers', 1));
})->with([
    'ended Voucher' => [['voucher_id' => 'ended'], 'voucher_id'],
    'expired Voucher' => [['voucher_id' => 'expired'], 'voucher_id'],
    'unknown Voucher' => [['voucher_id' => 999999], 'voucher_id'],
    'no points' => [['points' => 0], 'points'],
    'part points' => [['points' => 1.5], 'points'],
]);

test('another Tenant\'s Voucher cannot be offered, nor its Reward seen', function () {
    Tenant::factory()->create(['id' => 4]);
    signInToTenant($this->tenant, ['marketer']);
    $kopi = CurrentTenant::run(4, fn () => Voucher::query()->create(['name' => 'Kopi', 'discount_type' => 'amount', 'amount' => 100, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31', 'created_by' => 1]));
    $theirs = CurrentTenant::run(4, fn () => Reward::query()->create(['voucher_id' => $kopi->id, 'name' => 'Kopi', 'points' => 1, 'active' => true, 'created_by' => 1]));

    $this->post('/rewards', ['voucher_id' => $kopi->id, 'points' => 10, 'active' => true])->assertSessionHasErrors('voucher_id');
    $this->get("/rewards/{$theirs->id}")->assertNotFound();
});

test('staff change a Reward\'s price and text and take it off sale, but not its Voucher', function () {
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    $other = makeVoucher(['name' => 'Other']);
    signInToTenant($this->tenant, ['marketer']);

    $this->put("/rewards/{$reward->id}", ['voucher_id' => $other->id, 'points' => 120, 'name' => 'Tea treat', 'description' => 'For our regulars.', 'active' => false])
        ->assertRedirect("/rewards/{$reward->id}")->assertSessionHas('status', 'Reward saved.');

    $reward = CurrentTenant::run(3, fn () => $reward->fresh());
    expect([$reward->voucher_id, $reward->points, $reward->name, $reward->description, $reward->active])->toBe([$this->voucher->id, 120, 'Tea treat', 'For our regulars.', false]);
});

test('the list shows each Reward\'s exchanges, uses and points spent, and why one is not in the shop', function () {
    fakeGeniePos();
    enableLoyalty();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    $ended = makeVoucher(['name' => 'Ended later']);
    CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $ended->id, 'name' => 'Ended later', 'points' => 50, 'active' => true, 'created_by' => 1]));
    CurrentTenant::run(3, fn () => $ended->forceFill(['ended_at' => now()])->save());

    foreach (range(1, 2) as $i) {
        $member = Member::factory()->create(['tenant_id' => 3]);
        deliver(paid($member, 20000, ['pos_order_id' => "ORD-{$i}"]));
        CurrentTenant::run(3, fn () => app(ExchangeReward::class)->handle($member, $reward->id));
    }

    signInToTenant($this->tenant, ['marketer']);

    $this->get('/rewards')->assertInertia(fn ($page) => $page->component('Rewards/Index')
        ->where('rewards.0.name', 'Ended later')
        ->where('rewards.0.onSale', false)
        ->where('rewards.0.voucher.ended', true)
        ->where('rewards.1.id', $reward->id)
        ->where('rewards.1.onSale', true)
        ->where('rewards.1.counts', ['exchanged' => 2, 'used' => 0, 'spent' => 200]));

    // A new price leaves the points already spent at the old one.
    CurrentTenant::run(3, fn () => $reward->update(['points' => 150]));
    $this->get('/rewards')->assertInertia(fn ($page) => $page->where('rewards.1.points', 150)->where('rewards.1.counts.spent', 200));

    $this->get("/vouchers/{$this->voucher->id}?tab=issues")->assertInertia(fn ($page) => $page->where('issues.0.source', 'reward')->where('issues.0.issued', 2));
});

test('Points-to-voucher counts the chosen dates, in Kuala Lumpur\'s days: claims in them, those of them used, and the points spent (LR-17)', function () {
    fakeGeniePos();
    enableLoyalty();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    $member = Member::factory()->create(['tenant_id' => 3]);
    $this->travelTo('2026-09-01T04:00:00Z');
    deliver(paid($member, 50000, ['pos_order_id' => 'ORD-1', 'business_date' => '2026-09-01', 'completed_at' => '2026-09-01T04:00:00Z']));

    // 40 days ago, then 17:00 UTC on 28 Oct: 01:00 on 29 Oct in Kuala Lumpur, so in the last 28 days either way.
    $this->travelTo('2026-09-19T04:00:00Z');
    CurrentTenant::run(3, fn () => app(ExchangeReward::class)->handle($member, $reward->id));
    $this->travelTo('2026-10-28T17:00:00Z');
    CurrentTenant::run(3, fn () => app(ExchangeReward::class)->handle($member, $reward->id));
    $this->travelTo('2026-10-29T04:00:00Z');

    signInToTenant($this->tenant, ['marketer']);

    $this->get('/rewards')->assertInertia(fn ($page) => $page->component('Rewards/Index')
        ->where('period.days', 28)
        ->where('asOf', '2026-10-29')
        ->where('rewards.0.counts', ['exchanged' => 1, 'used' => 0, 'spent' => 100]));

    $this->get('/rewards?period=91')->assertInertia(fn ($page) => $page->where('period.days', 91)
        ->where('rewards.0.counts', ['exchanged' => 2, 'used' => 0, 'spent' => 200]));

    // A Reward's own page counts every day.
    $this->get("/rewards/{$reward->id}")->assertInertia(fn ($page) => $page->where('reward.counts.exchanged', 2));
});

test('before the Tenant\'s first POS Order, Points-to-voucher has no period and counts every day', function () {
    CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/rewards')->assertInertia(fn ($page) => $page->where('period', null)->where('firstOrderOn', null)->where('rewards.0.counts.exchanged', 0));
});

test('staff limit how many times one Member redeems a Reward and its last day to redeem, both optional (HITL 45)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => 100, 'active' => true, 'redemptions_per_member' => 2, 'redeem_until' => '2026-11-30'])->assertSessionHasNoErrors();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->sole());
    expect([$reward->redemptions_per_member, $reward->redeem_until->toDateString()])->toBe([2, '2026-11-30']);
    $this->get("/rewards/{$reward->id}")->assertInertia(fn ($page) => $page->where('reward.redemptionsPerMember', 2)->where('reward.redeemUntil', '2026-11-30'));

    // Left empty: no limit, and the Voucher's own last day.
    $this->put("/rewards/{$reward->id}", ['points' => 100, 'active' => true, 'redemptions_per_member' => null, 'redeem_until' => ''])->assertSessionHasNoErrors();
    $reward = CurrentTenant::run(3, fn () => $reward->fresh());
    expect([$reward->redemptions_per_member, $reward->redeem_until])->toBe([null, null]);
});

test('a Reward\'s last day to redeem runs from today to its Voucher\'s last day; one already saved may stay once past (HITL 45)', function (array $body, ?string $error) {
    signInToTenant($this->tenant, ['marketer']);

    $response = $this->post('/rewards', ['voucher_id' => $this->voucher->id, 'points' => 100, 'active' => true, ...$body]);
    $error === null ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors([array_key_first($body) => $error]);
})->with([
    'today' => [['redeem_until' => '2026-10-29'], null],
    'the Voucher\'s last day' => [['redeem_until' => '2026-12-31'], null],
    'after the Voucher\'s last day' => [['redeem_until' => '2027-01-01'], 'Choose a day no later than the Voucher\'s last day, 31 Dec 2026.'],
    'yesterday' => [['redeem_until' => '2026-10-28'], 'Choose today or a later day.'],
    'no times' => [['redemptions_per_member' => 0], 'The redemptions per member field must be at least 1.'],
    'part of a time' => [['redemptions_per_member' => 1.5], 'The redemptions per member field must be an integer.'],
]);

test('a Reward saved with a last day that has since passed can still be changed with it', function () {
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1, 'redeem_until' => '2026-10-01']));
    signInToTenant($this->tenant, ['marketer']);

    $this->put("/rewards/{$reward->id}", ['points' => 90, 'active' => true, 'redeem_until' => '2026-10-01'])->assertSessionHasNoErrors();
    $this->put("/rewards/{$reward->id}", ['points' => 90, 'active' => true, 'redeem_until' => '2026-10-02'])->assertSessionHasErrors(['redeem_until' => 'Choose today or a later day.']);
});

test('a Voucher a Reward gives reads, on its page, where it is redeemed, its redemptions and the points spent; Distribution links the Reward with its price (VC-12, VC-13)', function () {
    fakeGeniePos();
    enableLoyalty();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $this->voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]));

    foreach (range(1, 2) as $i) {
        $member = Member::factory()->create(['tenant_id' => 3]);
        deliver(paid($member, 20000, ['pos_order_id' => "ORD-{$i}"]));
        CurrentTenant::run(3, fn () => app(ExchangeReward::class)->handle($member, $reward->id));
    }

    // A new price leaves the points already spent at the old one; Redeemed In reads the price now.
    CurrentTenant::run(3, fn () => $reward->update(['points' => 150]));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$this->voucher->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Show')
        ->where('voucher.givenThrough', ['reward'])
        ->where('profile.issued', 2)
        ->where('profile.redeemed', ['rewards' => [['id' => $reward->id, 'name' => 'RM5 off', 'points' => 150]], 'redemptions' => 2, 'pointsSpent' => 200])
        ->where('distribution', [['source' => 'reward', 'name' => 'RM5 off', 'id' => $reward->id, 'points' => 150]]));

    // A Voucher no Reward gives has none of it.
    $other = makeVoucher(['name' => 'Teh Tarik']);
    $this->get("/vouchers/{$other->id}")->assertInertia(fn ($page) => $page->where('profile.redeemed', null));
});

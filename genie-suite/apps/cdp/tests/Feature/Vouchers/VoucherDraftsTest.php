<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStages;
use App\Customer\Vouchers\VoucherStatus;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;

/*
| Create Voucher and Save as Draft (CDP prototype v1.1 `voucher-builder.html`, `voucher-draft.html`; ADR-041 §3, HITL
| 104 answered 2): Create makes a Voucher live, Ready, Scheduled or Running; Save as Draft keeps an unfinished one,
| which may lack its terms and is never issued, tested or offered. Redeem with Points at Create puts it on sale as a
| Reward.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October, 10:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * A Voucher as the builder sends it to Create: RM5 off, through November, saved to the catalogue.
 *
 * @return array<string, mixed>
 */
function builtVoucher(array $overrides = []): array
{
    return [
        'name' => 'Tea time', 'kind' => 'discount', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0,
        'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'distribution' => 'catalogue',
        'order_types' => ['dine_in', 'pickup', 'delivery'],
        ...$overrides,
    ];
}

function soleVoucher(): Voucher
{
    return CurrentTenant::run(3, fn (): Voucher => Voucher::query()->sole());
}

test('a line-level draft keeps its deal half set: a Bundle of one item, a Member price with no price yet (V13a)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', ['kind' => 'bundle', 'deal_item_ids' => ['ITM-1'], 'validity' => 'fixed', 'step' => 0])->assertSessionHasNoErrors();
    $draft = soleVoucher();
    expect([$draft->kind->value, $draft->deal_item_ids, $draft->deal_price, $draft->amount])->toBe(['bundle', ['ITM-1'], null, null]);

    $this->put("/vouchers/{$draft->id}/draft", ['kind' => 'member_price', 'deal_item_ids' => ['ITM-1'], 'validity' => 'fixed', 'step' => 0])->assertSessionHasNoErrors();
    expect([$draft->fresh()->kind->value, $draft->fresh()->deal_price])->toBe(['member_price', null]);
});

test('a Buy X Get Y draft left At a Discount with no percent yet keeps the tab; with a percent, or Free, it keeps none (V13b)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $deal = ['kind' => 'buy_x_get_y', 'deal_item_ids' => ['ITM-1'], 'get_item_id' => 'ITM-2', 'buy_qty' => 2, 'get_qty' => 1, 'validity' => 'fixed', 'step' => 0];

    $this->post('/vouchers/drafts', [...$deal, 'get_kind' => 'percent', 'get_percent' => null])->assertSessionHasNoErrors();
    $draft = soleVoucher();
    expect([$draft->get_percent, $draft->draft['get_kind']])->toBe([null, 'percent']);
    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.get_kind', 'percent')->where('voucher.terms.get_percent', null));
    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')->where('draft.get_kind', 'percent'));

    $this->put("/vouchers/{$draft->id}/draft", [...$deal, 'get_kind' => 'percent', 'get_percent' => 40])->assertSessionHasNoErrors();
    expect([$draft->fresh()->get_percent, $draft->fresh()->draft['get_kind']])->toBe([40, null]);

    // Another kind keeps no tab, whatever the form still holds.
    $this->put("/vouchers/{$draft->id}/draft", [...$deal, 'kind' => 'bundle', 'get_kind' => 'percent'])->assertSessionHasNoErrors();
    expect($draft->fresh()->draft['get_kind'])->toBeNull();
});

test('Save as Draft keeps a Voucher with no name, no offer and no dates, at its step, and the builder opens on it again', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', ['kind' => 'cash', 'validity' => 'fixed', 'step' => 0])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Draft Untitled draft saved to All Vouchers'
            && $toast['view'] === ['href' => '/vouchers', 'label' => 'View']);
    $draft = soleVoucher();

    expect([$draft->status, $draft->name, $draft->amount, $draft->valid_from, $draft->valid_until, $draft->draft_step])
        ->toBe([VoucherStatus::Draft, '', null, null, null, 0])
        ->and($draft->draft)->toEqual(['distribution' => null, 'points' => null, 'redemptions_per_member' => null, 'redeem_until' => null, 'when' => null, 'choose_outlets' => false, 'no_order_types' => false, 'promo' => null, 'get_kind' => null]);

    // Later, half set at step 5 with Redeem with Points chosen: the builder's own state comes back.
    $this->put("/vouchers/{$draft->id}/draft", ['name' => 'Tea time', 'kind' => 'cash', 'validity' => 'fixed', 'valid_from' => '2026-11-01', 'distribution' => 'points', 'points' => 300, 'step' => 4])
        ->assertRedirect("/vouchers/{$draft->id}/edit")
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['message'] === 'Draft Tea time saved to All Vouchers');

    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->component('Vouchers/Edit')
        ->where('voucher.status', 'draft')
        ->where('voucher.terms.valid_from', '2026-11-01')
        ->where('voucher.terms.valid_until', null)
        ->where('draft', ['distribution' => 'points', 'points' => 300, 'redemptions_per_member' => null, 'redeem_until' => null, 'when' => null, 'choose_outlets' => false, 'no_order_types' => false, 'promo' => null, 'get_kind' => null])
        ->where('step', 4));
    // The Draft page's Step N names a step: it opens there.
    $this->get("/vouchers/{$draft->id}/edit?step=2")->assertInertia(fn ($page) => $page->where('step', 2));

    // Its own page, the list and the Change Log name it.
    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')
        ->where('voucher.name', 'Tea time')
        ->where('voucher.stage.key', 'draft')
        ->where('voucher.terms.amount', null)
        ->where('voucher.deletable', true)
        ->has('voucher.savedAt')
        ->where('draft.distribution', 'points'));
    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers.0.stage.key', 'draft')
        ->where('vouchers.0.terms.valid_until', null)
        ->where('vouchers.0.expired', false));
    expect(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->orderBy('id')->pluck('action')->all()))->toBe(['voucher.create', 'voucher.update']);
});

test('a draft is checked for what it holds, not for what it lacks', function (array $fields, string $error) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', ['kind' => 'discount', 'discount_type' => 'percent', 'validity' => 'fixed', ...$fields])->assertSessionHasErrors($error);
    expect(CurrentTenant::run(3, fn () => Voucher::query()->count()))->toBe(0);
})->with([
    'a percentage over 100' => [['percent' => 500], 'percent'],
    'a last day before the first' => [['valid_from' => '2026-11-10', 'valid_until' => '2026-11-01'], 'valid_until'],
    'a step that is not one' => [['step' => 9], 'step'],
    'a way that is not one' => [['distribution' => 'promo'], 'distribution'],
    'points that are not a number' => [['distribution' => 'points', 'points' => 'lots'], 'points'],
]);

test('Save as Draft keeps an unfinished When It Can Be Used as it was left, as v1.1 does, out of the terms; Create refuses it', function () {
    signInToTenant($this->tenant, ['marketer']);
    $overlapping = [['starts_at' => '18:00', 'ends_at' => '21:00'], ['starts_at' => '14:00', 'ends_at' => '19:00']];

    // Times that overlap, on Mondays and Tuesdays.
    $this->post('/vouchers/drafts', builtVoucher(['days' => [2, 1], 'times' => $overlapping, 'step' => 2]))->assertSessionHasNoErrors();
    $draft = soleVoucher();
    $when = ['days' => [1, 2], 'times' => [['starts_at' => '14:00', 'ends_at' => '19:00'], ['starts_at' => '18:00', 'ends_at' => '21:00']]];

    // jsonb keeps the keys in its own order: compared by key.
    expect([$draft->days, $draft->times, $draft->draft['when']])->toEqual([null, null, $when]);
    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.when', $when)->where('voucher.terms.times', null));
    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')->where('draft.when', $when));

    // Create says what is wrong, and the draft stays as it was.
    $this->put("/vouchers/{$draft->id}", builtVoucher(['days' => [1, 2], 'times' => $overlapping]))
        ->assertSessionHasErrors(['times' => 'End time must be after start time, and times can\'t overlap.']);
    expect(CurrentTenant::run(3, fn () => $draft->fresh()->status))->toBe(VoucherStatus::Draft);

    $afternoon = [['starts_at' => '14:00', 'ends_at' => '17:00']];

    // Finished, it is the terms' again, and the draft keeps no When of its own.
    $this->put("/vouchers/{$draft->id}/draft", builtVoucher(['days' => [1], 'times' => $afternoon, 'step' => 2]))->assertSessionHasNoErrors();
    $saved = CurrentTenant::run(3, fn () => $draft->fresh());
    expect([$saved->days, $saved->times, $saved->draft['when']])->toBe([[1], $afternoon, null]);
});

test('Create from a draft needs every term, then makes it live and logs Status Draft to Active', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    $draft = makeVoucher(['name' => '', 'amount' => null, 'valid_from' => null, 'valid_until' => null, 'status' => VoucherStatus::Draft, 'draft' => ['distribution' => 'catalogue'], 'draft_step' => 2]);

    $this->put("/vouchers/{$draft->id}", builtVoucher(['name' => '', 'amount' => null, 'valid_until' => null, 'distribution' => null]))
        ->assertSessionHasErrors(['name', 'amount', 'valid_until', 'distribution' => 'Choose how members get this voucher.']);
    expect(CurrentTenant::run(3, fn () => $draft->fresh()->status))->toBe(VoucherStatus::Draft);

    $this->put("/vouchers/{$draft->id}", builtVoucher())
        ->assertRedirect("/vouchers/{$draft->id}")
        ->assertSessionHas('status', 'Voucher Tea time created; send it in a campaign or set it as a reward.');

    $created = CurrentTenant::run(3, fn () => $draft->fresh());
    expect([$created->status, $created->draft, $created->draft_step])->toBe([VoucherStatus::Active, null, null])
        ->and(CurrentTenant::run(3, fn () => app(VoucherStages::class)->one($created)->key))->toBe('scheduled')
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first()))
        ->action->toBe('voucher.update')
        ->user_id->toBe($user->id);

    // Created already, it is no longer a draft: Save as Draft is refused.
    $this->put("/vouchers/{$draft->id}/draft", builtVoucher())
        ->assertSessionHasErrors(['status' => 'That Voucher has been created, so it is no longer a draft.']);
});

test('Create with Redeem with Points puts the Voucher on sale as a Reward: Running, and in the shop', function () {
    fakeGeniePos();
    enableLoyalty(['points_to_voucher' => true]);
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', builtVoucher(['valid_from' => '2026-10-01', 'distribution' => 'points', 'points' => 300, 'redemptions_per_member' => 2, 'redeem_until' => '2026-11-20']))
        ->assertSessionHas('status', 'Voucher Tea time created.');
    $voucher = soleVoucher();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->sole());

    expect($reward->only(['voucher_id', 'name', 'points', 'active', 'tiers', 'redemptions_per_member']))
        ->toBe(['voucher_id' => $voucher->id, 'name' => 'Tea time', 'points' => 300, 'active' => true, 'tiers' => null, 'redemptions_per_member' => 2])
        ->and($reward->redeem_until->toDateString())->toBe('2026-11-20')
        ->and(CurrentTenant::run(3, fn () => app(VoucherStages::class)->one($voucher)->key))->toBe('running')
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->orderBy('id')->pluck('action')->all()))->toBe(['voucher.create', 'reward.create']);
    appGet('rewards', ['member_id' => $member->id])->assertOk()->assertJsonPath('data.0.reward_id', $reward->id);

    // Edit Terms shows the way, read only, with the Reward to change in Points-to-voucher.
    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page
        ->where('draft', null)
        ->where('rewards', [['id' => $reward->id, 'name' => 'Tea time', 'points' => 300, 'active' => true]]));
});

test('Redeem with Points needs its points, at least 1 redemption per member, and a last day within the Voucher\'s', function (array $fields, array $errors) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', builtVoucher(['distribution' => 'points', 'points' => 300, ...$fields]))->assertSessionHasErrors($errors);
    expect(CurrentTenant::run(3, fn () => [Voucher::query()->count(), Reward::query()->count()]))->toBe([0, 0]);
})->with([
    'no points' => [['points' => null], ['points' => 'Enter points to redeem.']],
    'no redemptions' => [['redemptions_per_member' => 0], ['redemptions_per_member' => 'Enter at least 1 redemption per member.']],
    'a last day after the Voucher\'s' => [['redeem_until' => '2026-12-05'], ['redeem_until' => 'Choose a day no later than the Voucher\'s last day, 30 Nov 2026.']],
    'a last day gone by' => [['redeem_until' => '2026-10-20'], ['redeem_until' => 'Choose today or a later day.']],
]);

test('a draft cannot be ended; Delete Draft removes it', function () {
    signInToTenant($this->tenant, ['marketer']);
    $draft = makeVoucher(['status' => VoucherStatus::Draft]);

    $this->post("/vouchers/{$draft->id}/end")->assertSessionHasErrors(['status' => 'A draft is not live, so it cannot be ended. Delete it instead.']);
    expect(CurrentTenant::run(3, fn () => $draft->fresh()->status))->toBe(VoucherStatus::Draft);

    $this->delete("/vouchers/{$draft->id}/draft")->assertRedirect('/vouchers')->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => Voucher::query()->count()))->toBe(0);
});

test('only a draft may lack its name or dates, and a cash draft its value', function () {
    $cash = makeVoucher(['name' => '', 'kind' => 'cash', 'discount_type' => null, 'amount' => null, 'valid_from' => null, 'valid_until' => null, 'status' => VoucherStatus::Draft]);
    expect($cash->exists)->toBeTrue();

    // Each refused insert in its own savepoint, so the test's transaction goes on.
    $refused = fn (array $attributes): Closure => fn () => CustomerDatabase::transaction(fn () => makeVoucher($attributes));

    expect($refused(['name' => 'No dates', 'valid_from' => null, 'valid_until' => null, 'status' => VoucherStatus::Active]))->toThrow(QueryException::class, 'vouchers_complete')
        ->and($refused(['name' => '', 'status' => VoucherStatus::Active]))->toThrow(QueryException::class, 'vouchers_complete')
        // A builder state is a draft's alone.
        ->and($refused(['draft' => ['distribution' => 'catalogue']]))->toThrow(QueryException::class, 'vouchers_draft');
});

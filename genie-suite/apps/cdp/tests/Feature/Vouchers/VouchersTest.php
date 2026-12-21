<?php

use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Reservations\Reservation;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Http\SaveVoucherRequest;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * Tea time: RM5 off a bill of RM30 or more, Monday to Thursday afternoons, for pickup at two outlets, in November.
 *
 * @return array<string, mixed>
 */
function teaTime(array $overrides = []): array
{
    return [
        'name' => 'Tea time',
        'discount_type' => 'amount',
        'amount' => 500,
        'min_spend' => 3000,
        'valid_from' => '2026-11-01',
        'valid_until' => '2026-11-30',
        'outlet_ids' => [' OUT-12 ', 'OUT-7', ''],
        'order_types' => ['pickup'],
        'days' => [4, 1, 2, 3],
        'times' => [['starts_at' => '14:00', 'ends_at' => '17:00']],
        'distribution' => 'catalogue',
        ...$overrides,
    ];
}

test('admins and marketers manage Vouchers; support and analysts open one to read and get a 403 on every other route', function (string $role, bool $allowed) {
    $voucher = makeVoucher();
    signInToTenant($this->tenant, [$role]);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.vouchers', $allowed));

    $status = fn (int $ok): int => $allowed ? $ok : 403;
    $this->get('/vouchers')->assertStatus($status(200));
    $this->get('/vouchers/create')->assertStatus($status(200));
    // A Voucher opens from Voucher Performance for everyone who sees it (HITL 53).
    $this->get("/vouchers/{$voucher->id}")->assertOk();

    if (! $allowed) {
        $this->get("/vouchers/{$voucher->id}/edit")->assertForbidden();
        $this->post('/vouchers', teaTime())->assertForbidden();
        $this->put("/vouchers/{$voucher->id}", teaTime())->assertForbidden();
        $this->post("/vouchers/{$voucher->id}/copy")->assertForbidden();
        $this->post("/vouchers/{$voucher->id}/end")->assertForbidden();
    }
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('a Voucher is saved with its terms in sen, and an empty condition means any', function () {
    $user = signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', teaTime())->assertRedirect('/vouchers/'.CurrentTenant::run(3, fn () => Voucher::query()->sole()->id))
        ->assertSessionHas('status', 'Voucher Tea time created; send it in a campaign or set it as a reward.');

    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());
    expect($voucher->terms()->toArray())->toBe([
        'kind' => 'discount',
        'discount_type' => 'amount',
        'amount' => 500,
        'percent' => null,
        'max_discount' => null,
        'min_spend' => 3000,
        'valid_from' => '2026-11-01',
        'valid_until' => '2026-11-30',
        'outlet_ids' => ['OUT-12', 'OUT-7'],
        'order_types' => ['pickup'],
        'days' => [1, 2, 3, 4],
        'times' => [['starts_at' => '14:00', 'ends_at' => '17:00']],
        'not_on_public_holidays' => false,
        'menu_item_ids' => null,
        'uses_per_member' => null,
        'uses_period' => 'total',
        'stackable' => false,
        'points_multiplier' => null,
        'who_can_use' => 'all',
        'tier_codes' => null,
        'segment_ids' => null,
        'deal_item_ids' => null,
        'get_item_id' => null,
        'buy_qty' => null,
        'get_qty' => null,
        'get_percent' => null,
        'deal_price' => null,
    ])->and([$voucher->description, $voucher->created_by, $voucher->first_issued_at, $voucher->status])->toBe([null, $user->id, null, VoucherStatus::Active]);

    $this->post('/vouchers', teaTime([
        'name' => '10% off',
        'discount_type' => 'percent',
        'amount' => 500,
        'percent' => 10,
        'max_discount' => null,
        'min_spend' => 0,
        'outlet_ids' => [],
        // Every order type is any.
        'order_types' => ['pickup', 'dine_in', 'delivery'],
        'days' => [],
        'times' => null,
    ]))->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => Voucher::query()->where('name', '10% off')->sole()->terms()->toArray()))->toMatchArray([
        'discount_type' => 'percent',
        'amount' => null,
        'percent' => 10,
        'max_discount' => null,
        'outlet_ids' => null,
        'order_types' => null,
        'days' => null,
        'times' => null,
        'not_on_public_holidays' => false,
    ]);
});

test('a Voucher is used in up to three times a day, by start, and Not on Public Holidays (v1.1 When It Can Be Used)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', teaTime([
        'times' => [['starts_at' => '19:00', 'ends_at' => '24:00'], ['starts_at' => '07:30', 'ends_at' => '10:00'], ['starts_at' => '14:00', 'ends_at' => '17:00']],
        'not_on_public_holidays' => true,
    ]))->assertSessionHasNoErrors();
    $this->post('/vouchers', teaTime(['name' => 'All day', 'times' => [['starts_at' => '00:00', 'ends_at' => '24:00']]]))->assertSessionHasNoErrors();

    $saved = CurrentTenant::run(3, fn () => Voucher::query()->orderBy('id')->get()->map(fn (Voucher $voucher): array => $voucher->terms()->toArray()));
    expect($saved[0])->toMatchArray([
        'days' => [1, 2, 3, 4],
        'times' => [['starts_at' => '07:30', 'ends_at' => '10:00'], ['starts_at' => '14:00', 'ends_at' => '17:00'], ['starts_at' => '19:00', 'ends_at' => '24:00']],
        'not_on_public_holidays' => true,
    ])
        // One time from 12am to midnight is all day.
        ->and($saved[1])->toMatchArray(['days' => [1, 2, 3, 4], 'times' => null, 'not_on_public_holidays' => false]);

    // A save of the same times, which Postgres keeps with its own key order, changes nothing.
    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->orderBy('id')->first());
    $voucher->times = [['starts_at' => '07:30', 'ends_at' => '10:00'], ['starts_at' => '14:00', 'ends_at' => '17:00'], ['starts_at' => '19:00', 'ends_at' => '24:00']];
    expect($voucher->isDirty('times'))->toBeFalse();
});

test('the migration to times in the day keeps a Voucher\'s one time of day as its one time, and back', function () {
    $migration = require database_path('migrations/customer/2026_12_12_000001_voucher_time_windows.php');
    $vouchers = fn () => DB::connection('customer')->table('vouchers')->orderBy('id');
    $migration->down();
    // Unguarded: a test before this one may have cached the Voucher's columns, without starts_at and ends_at, and a
    // guarded create would drop them.
    Voucher::unguarded(function () {
        makeVoucher(['name' => 'Tea time', 'starts_at' => '14:00', 'ends_at' => '24:00', 'days' => [1, 2]]);
        makeVoucher(['name' => 'All day']);
        // A draft with only one end of its time keeps neither.
        makeVoucher(['name' => 'Half', 'status' => VoucherStatus::Draft, 'starts_at' => '09:00']);
    });

    $migration->up();

    expect(CurrentTenant::run(3, fn () => Voucher::query()->orderBy('id')->get()->map(fn (Voucher $voucher): array => [$voucher->name, $voucher->days, $voucher->times, $voucher->not_on_public_holidays])->all()))->toBe([
        ['Tea time', [1, 2], [['starts_at' => '14:00', 'ends_at' => '24:00']], false],
        ['All day', null, null, false],
        ['Half', null, null, false],
    ]);

    $migration->down();
    expect($vouchers()->pluck('starts_at')->all())->toBe(['14:00:00', null, null])
        ->and($vouchers()->pluck('ends_at')->all())->toBe(['24:00:00', null, null]);
    $migration->up();
});

test('rolling back the line-level Vouchers refuses, changing nothing, while one is issued or held; else it removes them', function () {
    $migration = require database_path('migrations/customer/2026_12_13_000001_vouchers_line_level.php');
    $combo = makeVoucher(['name' => 'Combo', 'kind' => 'bundle', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['A', 'B'], 'deal_price' => 990]);
    makeVoucher(['name' => 'Free tea', 'kind' => 'free_item', 'status' => VoucherStatus::Draft, 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['TEA']]);
    makeVoucher(['name' => 'Tea time']);
    issueVoucher($combo, Member::factory()->for($this->tenant)->create());

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, "Tenant 3's Voucher {$combo->id} (Combo): issued, held by member_vouchers, offer_issues");
    expect(Schema::connection('customer')->hasColumn('vouchers', 'deal_price'))->toBeTrue();

    // Its copies gone and never issued, it goes with the draft; the discount stays.
    DB::connection('customer')->table('member_vouchers')->delete();
    DB::connection('customer')->table('offer_issues')->delete();
    DB::connection('customer')->table('vouchers')->update(['first_issued_at' => null]);
    $migration->down();

    expect(DB::connection('customer')->table('vouchers')->pluck('name')->all())->toBe(['Tea time'])
        ->and(Schema::connection('customer')->hasColumn('vouchers', 'deal_price'))->toBeFalse();
    $migration->up();
});

test('a Voucher\'s terms are checked', function (array $overrides, string $field) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', teaTime($overrides))->assertSessionHasErrors($field);
    expect(CurrentTenant::run(3, fn () => Voucher::query()->count()))->toBe(0);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'no amount' => [['amount' => null], 'amount'],
    'a percentage over 100' => [['discount_type' => 'percent', 'percent' => 101], 'percent'],
    'no percentage' => [['discount_type' => 'percent', 'percent' => null], 'percent'],
    'a negative minimum spend' => [['min_spend' => -1], 'min_spend'],
    'the last day before the first' => [['valid_until' => '2026-10-31'], 'valid_until'],
    'the last day past' => [['valid_from' => '2026-10-01', 'valid_until' => '2026-10-26'], 'valid_until'],
    'an order type the CDP does not know' => [['order_types' => ['takeaway']], 'order_types.0'],
    'a day that is not one' => [['days' => [8]], 'days.0'],
    'a time with no end' => [['times' => [['starts_at' => '14:00']]], 'times.0.ends_at'],
    'a time that is not one' => [['times' => [['starts_at' => '14:00', 'ends_at' => '24:30']]], 'times.0.ends_at'],
    'an end before the start' => [['times' => [['starts_at' => '14:00', 'ends_at' => '13:00']]], 'times'],
    'an end at the start' => [['times' => [['starts_at' => '14:00', 'ends_at' => '14:00']]], 'times'],
    'times that overlap' => [['times' => [['starts_at' => '14:00', 'ends_at' => '17:00'], ['starts_at' => '12:00', 'ends_at' => '14:30']]], 'times'],
    'four times' => [['times' => [['starts_at' => '08:00', 'ends_at' => '09:00'], ['starts_at' => '10:00', 'ends_at' => '11:00'], ['starts_at' => '12:00', 'ends_at' => '13:00'], ['starts_at' => '14:00', 'ends_at' => '15:00']]], 'times'],
    'not on public holidays not a yes or no' => [['not_on_public_holidays' => 'maybe'], 'not_on_public_holidays'],
    'too many outlets' => [['outlet_ids' => array_map(fn (int $n): string => "OUT-{$n}", range(1, SaveVoucherRequest::MAX_OUTLETS + 1))], 'outlet_ids'],
    'no use per member' => [['uses_per_member' => 0], 'uses_per_member'],
    'a period the CDP does not know' => [['uses_per_member' => 2, 'uses_period' => 'year'], 'uses_period'],
    'a daily cap of none' => [['daily_cap_per_outlet' => 0], 'daily_cap_per_outlet'],
    'bonus points with no multiplier' => [['kind' => 'bonus_points', 'points_multiplier' => null], 'points_multiplier'],
    'bonus points below ×1.5' => [['kind' => 'bonus_points', 'points_multiplier' => 100], 'points_multiplier'],
    'bonus points over ×10' => [['kind' => 'bonus_points', 'points_multiplier' => 1050], 'points_multiplier'],
    'bonus points not in halves' => [['kind' => 'bonus_points', 'points_multiplier' => 175], 'points_multiplier'],
    'a kind the CDP does not know' => [['kind' => 'bogo'], 'kind'],
]);

test('a bonus points Voucher is saved with its multiplier, a minimum spend and menu items, and nothing off the bill (HITL 27)', function () {
    signInToTenant($this->tenant, ['marketer']);

    // What the form leaves of a discount is not kept.
    $this->post('/vouchers', teaTime(['name' => 'Double points', 'kind' => 'bonus_points', 'points_multiplier' => 200, 'menu_item_ids' => ['ITM-88'], 'discount_type' => 'percent', 'percent' => 10, 'max_discount' => 500]))
        ->assertSessionHasNoErrors();

    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());
    expect($voucher->terms()->toArray())->toMatchArray([
        'kind' => 'bonus_points',
        'discount_type' => null,
        'amount' => null,
        'percent' => null,
        'max_discount' => null,
        'min_spend' => 3000,
        'menu_item_ids' => ['ITM-88'],
        'points_multiplier' => 200,
    ]);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page->where('voucher.kind', 'bonus_points')->where('voucher.terms.points_multiplier', 200));
});

test('each line-level Voucher is saved with its deal and nothing of a discount; only a Free item keeps a minimum subtotal (V13a)', function (array $deal, array $kept) {
    signInToTenant($this->tenant, ['marketer']);

    // What the form leaves of a discount and of the other kinds is not kept.
    $this->post('/vouchers', teaTime(['menu_item_ids' => ['ITM-1'], 'points_multiplier' => 200, 'deal_item_ids' => ['ITM-1'], 'get_item_id' => 'ITM-2', 'buy_qty' => 2, 'get_qty' => 1, 'get_percent' => 50, 'deal_price' => 990, ...$deal]))
        ->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => Voucher::query()->sole()->terms()->toArray()))->toMatchArray([
        'discount_type' => null,
        'amount' => null,
        'percent' => null,
        'max_discount' => null,
        'menu_item_ids' => null,
        'points_multiplier' => null,
        ...$kept,
    ]);
})->with([
    'Buy 1 Free 1' => [['kind' => 'buy_1_free_1'], ['kind' => 'buy_1_free_1', 'min_spend' => 0, 'deal_item_ids' => ['ITM-1'], 'get_item_id' => null, 'buy_qty' => null, 'get_qty' => null, 'get_percent' => null, 'deal_price' => null]],
    'Buy X Get Y' => [['kind' => 'buy_x_get_y'], ['kind' => 'buy_x_get_y', 'min_spend' => 0, 'deal_item_ids' => ['ITM-1'], 'get_item_id' => 'ITM-2', 'buy_qty' => 2, 'get_qty' => 1, 'get_percent' => 50, 'deal_price' => null]],
    'Buy X Get Y free' => [['kind' => 'buy_x_get_y', 'get_percent' => null], ['get_percent' => null]],
    'Free item' => [['kind' => 'free_item'], ['kind' => 'free_item', 'min_spend' => 3000, 'deal_item_ids' => ['ITM-1'], 'get_item_id' => null, 'deal_price' => null]],
    'Free item with no minimum subtotal' => [['kind' => 'free_item', 'min_spend' => null], ['min_spend' => 0]],
    'Member price' => [['kind' => 'member_price'], ['kind' => 'member_price', 'min_spend' => 0, 'deal_item_ids' => ['ITM-1'], 'deal_price' => 990, 'get_item_id' => null]],
    'Bundle' => [['kind' => 'bundle', 'deal_item_ids' => ['ITM-1', ' ITM-2 ', '']], ['kind' => 'bundle', 'min_spend' => 0, 'deal_item_ids' => ['ITM-1', 'ITM-2'], 'deal_price' => 990, 'buy_qty' => null]],
]);

test('a line-level Voucher\'s deal is checked, in v1.1\'s words', function (array $deal, string $field, string $message) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', teaTime($deal))->assertSessionHasErrors([$field => $message]);
})->with([
    'B1F1 with no item' => [['kind' => 'buy_1_free_1'], 'deal_item_ids', 'Choose the item to buy.'],
    'B1F1 with two items' => [['kind' => 'buy_1_free_1', 'deal_item_ids' => ['A', 'B']], 'deal_item_ids', 'Choose the item to buy.'],
    'Free item with no item' => [['kind' => 'free_item'], 'deal_item_ids', 'Choose the free item.'],
    'Free item with a minimum below RM 0' => [['kind' => 'free_item', 'deal_item_ids' => ['A'], 'min_spend' => -1], 'min_spend', 'Enter an amount of RM 0 or more.'],
    'Member price with no item' => [['kind' => 'member_price', 'deal_price' => 990], 'deal_item_ids', 'Choose an item.'],
    'Member price with no price' => [['kind' => 'member_price', 'deal_item_ids' => ['A']], 'deal_price', 'Enter a member price above RM 0.'],
    'Bundle of one item' => [['kind' => 'bundle', 'deal_item_ids' => ['A'], 'deal_price' => 990], 'deal_item_ids', 'Choose at least 2 items for a bundle.'],
    'Bundle of one item twice' => [['kind' => 'bundle', 'deal_item_ids' => ['A', 'A'], 'deal_price' => 990], 'deal_item_ids.1', 'Choose at least 2 items for a bundle.'],
    'Bundle with no price' => [['kind' => 'bundle', 'deal_item_ids' => ['A', 'B']], 'deal_price', 'Enter a bundle price above RM 0.'],
    'BXGY with no item got' => [['kind' => 'buy_x_get_y', 'deal_item_ids' => ['A'], 'buy_qty' => 1, 'get_qty' => 1], 'get_item_id', 'Choose the item they get.'],
    'BXGY buying none' => [['kind' => 'buy_x_get_y', 'deal_item_ids' => ['A'], 'get_item_id' => 'B', 'buy_qty' => 0, 'get_qty' => 1], 'buy_qty', 'Enter a quantity of 1 or more.'],
    'BXGY getting 100 off' => [['kind' => 'buy_x_get_y', 'deal_item_ids' => ['A'], 'get_item_id' => 'B', 'buy_qty' => 1, 'get_qty' => 100], 'get_qty', 'Enter a quantity of 1 or more.'],
    'BXGY at 100%' => [['kind' => 'buy_x_get_y', 'deal_item_ids' => ['A'], 'get_item_id' => 'B', 'buy_qty' => 1, 'get_qty' => 1, 'get_percent' => 100], 'get_percent', 'Enter a discount between 1% and 99%.'],
]);

test('the database keeps a line-level Voucher\'s deal whole', function (array $columns) {
    expect(fn () => makeVoucher(['discount_type' => null, 'amount' => null, ...$columns]))->toThrow(QueryException::class, 'vouchers_line_deals');
})->with([
    'a discount kept on a line-level kind' => [['kind' => 'free_item', 'deal_item_ids' => ['A'], 'discount_type' => 'amount', 'amount' => 500]],
    'a deal kept on a discount' => [['kind' => 'discount', 'discount_type' => 'amount', 'amount' => 500, 'deal_price' => 990]],
    'a bundle of one item, active' => [['kind' => 'bundle', 'status' => 'active', 'deal_item_ids' => ['A'], 'deal_price' => 990]],
    'a member price of 0' => [['kind' => 'member_price', 'deal_item_ids' => ['A'], 'deal_price' => 0]],
    'Buy X Get Y at 100%' => [['kind' => 'buy_x_get_y', 'deal_item_ids' => ['A'], 'get_item_id' => 'B', 'buy_qty' => 1, 'get_qty' => 1, 'get_percent' => 100]],
    'a minimum spend on B1F1' => [['kind' => 'buy_1_free_1', 'deal_item_ids' => ['A'], 'min_spend' => 3000]],
]);

test('a Voucher\'s limits on use are saved with its terms; the daily cap per outlet is a cap, changed once it is issued (HITL 31)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', teaTime(['uses_per_member' => 2, 'uses_period' => 'week', 'stackable' => true, 'daily_cap_per_outlet' => 50]))->assertSessionHasNoErrors();
    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());
    expect($voucher->terms()->toArray())->toMatchArray(['uses_per_member' => 2, 'uses_period' => 'week', 'stackable' => true])
        ->and($voucher->daily_cap_per_outlet)->toBe(50);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page
        ->where('voucher.caps', ['total' => null, 'perMember' => null, 'perOutletDaily' => 50])
        ->where('voucher.terms.uses_period', 'week'));

    // Without a limit, the period is in total; a cash voucher always adds up, so it is never stackable.
    $this->post('/vouchers', teaTime(['name' => 'RM10 cash', 'kind' => 'cash', 'amount' => 1000, 'uses_period' => 'day', 'stackable' => true]))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => Voucher::query()->where('name', 'RM10 cash')->sole()->terms()->toArray()))
        ->toMatchArray(['uses_per_member' => null, 'uses_period' => 'total', 'stackable' => false]);

    CurrentTenant::run(3, fn () => $voucher->forceFill(['status' => 'active'])->save());
    issueVoucher($voucher, Member::factory()->for($this->tenant)->create());
    $this->put("/vouchers/{$voucher->id}", teaTime(['uses_per_member' => 9, 'stackable' => false, 'daily_cap_per_outlet' => 80]))->assertSessionHasNoErrors();
    $saved = CurrentTenant::run(3, fn () => $voucher->fresh());
    expect([$saved->uses_per_member, $saved->stackable, $saved->daily_cap_per_outlet])->toBe([2, true, 80]);
});

test('once issued, only a Voucher\'s name and caps change; a copy takes the terms to change them', function () {
    $voucher = makeVoucher(teaTime(['description' => 'RM5 off your afternoon order.']));
    issueVoucher($voucher, Member::factory()->for($this->tenant)->create());
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $page->where('voucher.issuedAt', '2026-10-27T02:00:00+00:00'));
    // Staff no longer write a description (v1.1): one sent is ignored, and the Voucher keeps the one it has.
    $this->put("/vouchers/{$voucher->id}", teaTime(['name' => 'Tea time treat', 'description' => null, 'amount' => 5000, 'valid_until' => 'not a date']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Voucher saved.');

    $saved = CurrentTenant::run(3, fn () => $voucher->fresh());
    expect([$saved->name, $saved->description, $saved->amount, $saved->valid_until->toDateString()])->toBe(['Tea time treat', 'RM5 off your afternoon order.', 500, '2026-11-30']);

    $this->post("/vouchers/{$voucher->id}/copy")->assertSessionHas('status', 'Voucher copied as a draft. Change its terms, then create it.');

    $copy = CurrentTenant::run(3, fn () => Voucher::query()->latest('id')->first());
    expect([$copy->name, $copy->description, $copy->first_issued_at, $copy->terms()->toArray()])->toEqual(['Tea time treat (copy)', 'RM5 off your afternoon order.', null, $saved->terms()->toArray()]);

    $this->put("/vouchers/{$copy->id}", teaTime(['name' => 'Tea time RM8', 'amount' => 800]))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => $copy->fresh()->amount))->toBe(800);
});

test('Edit Terms pauses and resumes a live Voucher with the other changes; a draft, a new or an ended Voucher cannot be paused there (HITL 32)', function () {
    $voucher = makeVoucher(teaTime(['status' => VoucherStatus::Active]));
    issueVoucher($voucher, Member::factory()->for($this->tenant)->create());
    $draft = makeVoucher(teaTime(['status' => VoucherStatus::Draft]));
    $ended = makeVoucher(teaTime(['status' => VoucherStatus::Ended, 'ended_at' => now()]));
    signInToTenant($this->tenant, ['marketer']);
    $status = fn (Voucher $voucher): VoucherStatus => CurrentTenant::run(3, fn () => $voucher->fresh()->status);

    $this->put("/vouchers/{$voucher->id}", teaTime(['name' => 'Tea time treat', 'paused' => true]))->assertSessionHasNoErrors();
    expect($status($voucher))->toBe(VoucherStatus::Paused)
        ->and(CurrentTenant::run(3, fn () => $voucher->fresh()->name))->toBe('Tea time treat');

    $this->put("/vouchers/{$voucher->id}", teaTime())->assertSessionHasNoErrors();
    expect($status($voucher))->toBe(VoucherStatus::Paused);

    $this->put("/vouchers/{$voucher->id}", teaTime(['paused' => false]))->assertSessionHasNoErrors();
    expect($status($voucher))->toBe(VoucherStatus::Active);

    $this->put("/vouchers/{$draft->id}", teaTime(['paused' => true]))->assertSessionHasErrors('paused');
    $this->put("/vouchers/{$ended->id}", teaTime(['paused' => false]))->assertSessionHasErrors('paused');
    $this->post('/vouchers', teaTime(['paused' => true]))->assertSessionHasErrors('paused');
    expect([$status($draft), $status($ended)])->toBe([VoucherStatus::Draft, VoucherStatus::Ended]);
});

test('an ended Voucher is no longer issued, its unused copies can no longer be held, and the list counts its use', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $voucher = makeVoucher();
    issueVoucher($voucher, $member);
    CurrentTenant::run(3, function () use ($voucher, $member) {
        Reservation::query()->create(['kind' => 'voucher', 'member_id' => $member->id, 'member_voucher_id' => copyOf($voucher, $member)->id, 'pos_order_id' => 'ORD-1', 'outlet_id' => 'OUT-12', 'discount' => 500, 'currency' => 'MYR', 'status' => 'confirmed', 'expires_at' => now(), 'confirmed_at' => now()]);
        MemberVoucher::query()->update(['status' => 'used', 'used_at' => now()]);
    });
    $older = makeVoucher(['name' => 'Older']);
    signInToTenant($this->tenant, ['marketer']);

    $this->post("/vouchers/{$older->id}/end")->assertSessionHas('status', 'Voucher ended.');

    $this->get('/vouchers')->assertInertia(fn ($page) => $page->component('Vouchers/Index')
        ->where('vouchers.0.name', 'RM5 off')
        ->where('vouchers.0.counts', ['issued' => 1, 'used' => 1, 'held' => 0, 'discount' => 500])
        // Before the first POS Order there are no dates to count in: the list falls back on the counts.
        ->where('period', null)
        ->where('vouchers.0.figures', null)
        ->where('vouchers.1.name', 'Older')
        ->where('vouchers.1.ended', true));
    $this->get("/vouchers/{$older->id}")->assertInertia(fn ($page) => $page->where('voucher.issuable', false));
});

test('another Tenant\'s Voucher cannot be seen or changed', function () {
    $theirs = CurrentTenant::run(4, fn () => Voucher::query()->create(['name' => 'Theirs', 'discount_type' => 'amount', 'amount' => 100, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31', 'created_by' => 1]));
    signInToTenant($this->tenant, ['admin']);

    $this->get("/vouchers/{$theirs->id}")->assertNotFound();
    $this->put("/vouchers/{$theirs->id}", teaTime())->assertNotFound();
    $this->post("/vouchers/{$theirs->id}/end")->assertNotFound();
    $this->get('/vouchers')->assertInertia(fn ($page) => $page->where('vouchers', []));
});

test('All Vouchers says how each Voucher is given and the Segments its issues went to', function () {
    $voucher = makeVoucher();
    $quiet = makeVoucher(['name' => 'Not given yet']);
    CurrentTenant::run(3, function () use ($voucher) {
        $issue = ['offer' => 'voucher', 'voucher_id' => $voucher->id, 'members' => 1, 'issued' => 1, 'already_held' => 0, 'issued_at' => now()];
        OfferIssue::query()->create([...$issue, 'source' => 'campaign', 'source_name' => 'Win back', 'segment_name' => 'Lapsing']);
        OfferIssue::query()->create([...$issue, 'source' => 'campaign', 'source_name' => 'Win back again', 'segment_name' => 'Lapsing']);
        OfferIssue::query()->create([...$issue, 'source' => 'automation', 'source_name' => 'Birthday', 'segment_name' => null]);
        Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'RM5 off', 'points' => 100, 'active' => true, 'created_by' => 1]);
    });
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers')->assertInertia(fn ($page) => $page
        ->where('vouchers.1.id', $voucher->id)
        ->where('vouchers.1.givenThrough', ['automation', 'campaign', 'reward'])
        ->where('vouchers.1.segments', ['Lapsing'])
        ->where('vouchers.1.pointsPrices', [100])
        ->where('vouchers.0.id', $quiet->id)
        ->where('vouchers.0.givenThrough', [])
        ->where('vouchers.0.segments', [])
        ->where('vouchers.0.pointsPrices', []));
});

test('All Vouchers counts each Voucher in the chosen dates as Voucher Performance does, with Points Spent from the ledger and Outstanding as at today (PV-38, PV-40)', function () {
    WarehouseMarts::fresh();
    [$ana, $ben, $cy] = Member::factory()->for($this->tenant)->count(3)->create()->all();
    $voucher = makeVoucher();
    $ended = makeVoucher(['name' => 'Ended']);
    $quiet = makeVoucher(['name' => 'Not given yet']);
    issueVoucher($voucher, $ana, $ben, $cy);
    issueVoucher($ended, $ana);
    orderOn($ana, '2026-04-01');
    // Voucher Order Sales is the order's value before the discount, its gross, whatever was collected (PV-40).
    orderOn($ana, '2026-10-20', ['gross' => 6000, 'collected' => 5500], copyOf($voucher, $ana));
    CurrentTenant::run(3, function () use ($voucher, $ana, $ben) {
        MemberVoucher::query()->whereKey(copyOf($voucher, $ana)->id)->update(['status' => 'used', 'used_at' => now()]);
        $entry = ['member_id' => $ben->id, 'kind' => PointKind::Redeem, 'balance_after' => 0, 'member_voucher_id' => copyOf($voucher, $ben)->id];
        PointEntry::query()->create([...$entry, 'points' => -300, 'recorded_at' => '2026-10-25T04:00:00Z']);
        // Before the dates: not counted.
        PointEntry::query()->create([...$entry, 'points' => -999, 'recorded_at' => '2026-06-01T04:00:00Z']);
    });
    signInToTenant($this->tenant, ['marketer']);
    $this->post("/vouchers/{$ended->id}/end")->assertSessionHasNoErrors();

    $this->get('/vouchers?period=28')->assertInertia(fn ($page) => $page->component('Vouchers/Index')
        ->where('period.start', '2026-09-30')
        ->where('firstOrderOn', '2026-04-01')
        ->where('asOf', '2026-10-27')
        ->where('vouchers', fn ($rows) => collect($rows)->firstWhere('id', $voucher->id)['figures'] === [
            'issued' => 3, 'used' => 1, 'useRate' => 1 / 3, 'discount' => 500, 'sales' => 6000, 'roi' => 11,
            'users' => 1, 'new' => 0, 'wonBack' => 0, 'regular' => 1, 'back30' => null, 'back60' => null,
            'pointsSpent' => 300, 'outstanding' => 2,
        ])
        // Ended, its unused copy is not outstanding; never given, it has nothing.
        ->where('vouchers', fn ($rows) => collect($rows)->firstWhere('id', $ended->id)['figures']['issued'] === 1
            && collect($rows)->firstWhere('id', $ended->id)['figures']['outstanding'] === 0)
        ->where('vouchers', fn ($rows) => collect($rows)->firstWhere('id', $quiet->id)['figures'] === [
            'issued' => 0, 'used' => 0, 'useRate' => null, 'discount' => 0, 'sales' => 0, 'roi' => null,
            'users' => 0, 'new' => null, 'wonBack' => null, 'regular' => null, 'back30' => null, 'back60' => null,
            'pointsSpent' => 0, 'outstanding' => 0,
        ]));
});

test('Delete Draft removes a Draft never issued that nothing names, with its Change Log row (VC-14)', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    $draft = makeVoucher(['name' => 'Tea time', 'status' => VoucherStatus::Draft]);

    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')->where('voucher.deletable', true));
    $this->delete("/vouchers/{$draft->id}/draft")->assertRedirect('/vouchers')->assertSessionHas('status', 'Tea time deleted.');

    expect(CurrentTenant::run(3, fn () => Voucher::query()->find($draft->id)))->toBeNull()
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'voucher.delete')->sole()->only(['user_id', 'area', 'subject_type', 'subject_id', 'subject_name'])))
        ->toEqual(['user_id' => $user->id, 'area' => ChangeArea::Vouchers, 'subject_type' => 'voucher', 'subject_id' => (string) $draft->id, 'subject_name' => 'Tea time']);
});

test('Delete Draft keeps a Voucher that is not a Draft, one given to Test Members, and one a Campaign draft or an Automation names', function () {
    $user = $this->user = signInToTenant($this->tenant, ['marketer']);
    $member = Member::factory()->for($this->tenant)->create();
    $active = makeVoucher(['name' => 'Live']);
    $tested = makeVoucher(['name' => 'Tested', 'status' => VoucherStatus::Draft]);
    // A test copy, as Send to Test Members gave a Draft before Create made Vouchers live (HITL 105, ADR-041 §3).
    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($tested, $member->id, IssueSource::test(1))->forceFill(['test' => true])->save());
    $named = makeVoucher(['name' => 'In a draft Campaign', 'status' => VoucherStatus::Draft]);
    CurrentTenant::run(3, fn () => Campaign::query()->create([
        'name' => 'Not yet', 'timing' => CampaignTiming::Once, 'status' => CampaignStatus::Draft, 'offer' => 'voucher', 'voucher_id' => $named->id, 'created_by' => $user->id,
    ]));
    $automated = makeVoucher(['name' => 'In an Automation', 'status' => VoucherStatus::Draft]);
    automation('birthday', ['name' => 'Birthday', 'voucher_id' => $automated->id]);

    foreach ([$active, $tested, $named, $automated] as $voucher) {
        // A Draft's own page offers Delete Draft only when it can go; a created Voucher's has none.
        $this->get("/vouchers/{$voucher->id}")->assertInertia(fn ($page) => $voucher === $active
            ? $page->component('Vouchers/Show')->missing('voucher.deletable')
            : $page->component('Vouchers/Draft')->where('voucher.deletable', false));
        $this->delete("/vouchers/{$voucher->id}/draft")->assertRedirect("/vouchers/{$voucher->id}")
            ->assertSessionHasErrors(['status' => 'Only a draft nothing has issued or uses can be deleted. End the Voucher instead.']);
    }

    expect(CurrentTenant::run(3, fn () => Voucher::query()->count()))->toBe(4)
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'voucher.delete')->count()))->toBe(0);
});

test('Delete Draft is for staff who manage Vouchers', function () {
    $draft = makeVoucher(['status' => VoucherStatus::Draft]);
    signInToTenant($this->tenant, ['support']);

    $this->delete("/vouchers/{$draft->id}/draft")->assertForbidden();
    expect(CurrentTenant::run(3, fn () => Voucher::query()->find($draft->id)))->not->toBeNull();
});

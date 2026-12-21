<?php

use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\Http\AdjustPointsRequest;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Members\MemberRecord;
use App\Customer\Rewards\ExchangeReward;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherHolds;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| A Member's profile (slice 15, D11 to D15, D3): where they stand, live from their rhythm; what they prefer, from the
| warehouse as of its last build; every order, a page at a time, with what their Visits add up to; what they buy; how
| their points balance was arrived at; and the Vouchers in their Wallet and the messages sent to them.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-11-04T04:00:00Z');
});

/**
 * The Member's order on a business day, collecting RM31.80 unless given, with the given lines or one of two ITM-88.
 *
 * @param  list<array<string, mixed>>|null  $lines
 * @return array<string, mixed>
 */
function profileOrder(Member $member, string $posOrderId, string $day, int $collected = 3180, ?array $lines = null): array
{
    return orderCompleted([
        ...($lines === null ? [] : ['lines' => $lines]),
        'pos_order_id' => $posOrderId,
        'business_date' => $day,
        'completed_at' => $day.'T04:00:00Z',
        'member' => ['member_id' => $member->id],
        'totals' => ['gross' => $collected, 'collected' => $collected, 'currency' => 'MYR'],
    ]);
}

/**
 * The profile's props.
 *
 * @return array<string, mixed>
 */
function profileOf(Member $member, string $query = ''): array
{
    $props = [];
    test()->get("/members/{$member->id}{$query}")->assertOk()->assertInertia(function ($page) use (&$props) {
        $props = $page->component('Members/Show')->toArray()['props'];

        return $page;
    });

    return $props;
}

test('the profile shows where the Member stands, live: a refund takes off what it refunded, a void takes its order out', function () {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(
        profileOrder($member, 'ORD-A', '2026-10-14'),
        profileOrder($member, 'ORD-B', '2026-10-24'),
        profileOrder($member, 'ORD-C', '2026-11-03'),
        profileOrder($member, 'ORD-D', '2026-11-03'),
    );
    deliver(
        posEvent('OrderRefunded', ['pos_order_id' => 'ORD-B', 'order_version' => 2, 'lines' => [], 'refund_total' => 1000]),
        posEvent('OrderVoided', ['pos_order_id' => 'ORD-D', 'order_version' => 2]),
    );
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['engagement'])->toBe([
        'visits' => 3,
        'spent' => 3 * 3180 - 1000,
        // 8540 / 3, rounded as All Members rounds it.
        'averageSpend' => 2847,
        'firstVisit' => '2026-10-14',
        'lastVisit' => '2026-11-03',
        'quietDays' => 1,
        // Through JSON, as the page gets it: 10.0 is 10.
        'usualGap' => 10,
        'rhythm' => 'fortnightly',
        'stage' => 'active',
    ]);
});

test('a Member who never visited has no Visits, rhythm or orders', function () {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    $props = profileOf($member);

    expect([$props['member']['id'], $props['member']['code']])->toBe([$member->id, 'CUS-000001'])
        ->and($props['engagement'])->toBe([
            'visits' => 0, 'spent' => 0, 'averageSpend' => null, 'firstVisit' => null, 'lastVisit' => null,
            'quietDays' => null, 'usualGap' => null, 'rhythm' => 'not_known_yet', 'stage' => 'never_visited',
        ])->and($props['orders'])->toBe(['rows' => [], 'page' => 1, 'lastPage' => 1, 'from' => 0, 'to' => 0, 'total' => 0, 'sort' => '-date'])
        ->and($props['asOf'])->toBe('2026-11-04');
});

test('the profile lists the delivery addresses the Member keeps in the app, their primary first (HITL 11)', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $home = giveAddress($member, ['line2' => 'Unit 3-2']);
    $this->travel(1)->minutes();
    giveAddress($member, ['label' => 'work', 'line1' => 'Menara B', 'postcode' => '47500', 'city' => 'Subang Jaya', 'state' => 'selangor']);
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['addresses'])->toBe([
        ['id' => $home->id, 'label' => 'home', 'line1' => '12, Jalan Telawi 3', 'line2' => 'Unit 3-2', 'postcode' => '59100', 'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur', 'primary' => true],
        [...profileOf($member)['addresses'][1], 'label' => 'work', 'line1' => 'Menara B', 'line2' => null, 'postcode' => '47500', 'city' => 'Subang Jaya', 'state' => 'selangor', 'primary' => false],
    ])->and(profileOf(Member::factory()->for($this->tenant)->create())['addresses'])->toBe([]);
});

test('every order is listed, newest first, voided ones too; each Visit\'s running total adds up to Total Spent', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $other = Member::factory()->for($this->tenant)->create();
    deliver(
        profileOrder($member, 'ORD-1', '2026-10-01', 1000),
        profileOrder($member, 'ORD-2', '2026-10-02', 2000),
        profileOrder($member, 'ORD-3', '2026-10-03', 4000),
        profileOrder($member, 'ORD-4', '2026-10-04', 500),
        profileOrder($other, 'ORD-9', '2026-10-05'),
        orderCompleted(['pos_order_id' => 'ORD-W', 'business_date' => '2026-10-05', 'completed_at' => '2026-10-05T04:00:00Z']),
    );
    deliver(
        posEvent('OrderVoided', ['pos_order_id' => 'ORD-2', 'order_version' => 2]),
        // More than the order collected: it counts as nothing, never less.
        posEvent('OrderRefunded', ['pos_order_id' => 'ORD-4', 'order_version' => 2, 'lines' => [], 'refund_total' => 900]),
        posEvent('OrderRefunded', ['pos_order_id' => 'ORD-3', 'order_version' => 2, 'lines' => [], 'refund_total' => 1500]),
    );
    signInToTenant($this->tenant, ['support']);

    $props = profileOf($member);
    $rows = collect($props['orders']['rows'])->map(fn (array $row): array => [
        $row['order'], $row['status'], $row['net'], $row['runningTotal'],
    ])->all();

    expect($rows)->toBe([
        ['ORD-4', 'refunded', 0, 3500],
        ['ORD-3', 'partly_refunded', 2500, 3500],
        ['ORD-2', 'voided', 0, null],
        ['ORD-1', 'completed', 1000, 1000],
    ])->and($props['orders']['total'])->toBe(4)
        ->and($props['engagement']['spent'])->toBe(3500);
});

test('orders come ten a page, and the running total carries over from the earlier pages', function () {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(...array_map(fn (int $day): array => profileOrder($member, "ORD-{$day}", sprintf('2026-10-%02d', $day), 100 * $day), range(1, 12)));
    signInToTenant($this->tenant, ['support']);

    $first = profileOf($member)['orders'];
    $second = profileOf($member, '?orders=2')['orders'];

    expect($first)->page->toBe(1)->lastPage->toBe(2)->from->toBe(1)->to->toBe(10)->total->toBe(12)
        ->and(array_column($first['rows'], 'order'))->toBe(array_map(fn (int $day): string => "ORD-{$day}", range(12, 3, -1)))
        // 100 + 200 + … + 1200.
        ->and($first['rows'][0]['runningTotal'])->toBe(7800)
        ->and($second)->page->toBe(2)->from->toBe(11)->to->toBe(12)
        ->and(array_column($second['rows'], 'runningTotal'))->toBe([300, 100])
        ->and(profileOf($member, '?orders=9')['orders']['page'])->toBe(2);
});

test('the Orders tab sorts every order by any column, either way, from page one; each keeps its own running total', function () {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(...array_map(fn (int $day): array => profileOrder($member, sprintf('ORD-%02d', $day), sprintf('2026-10-%02d', $day), 100 * (13 - $day)), range(1, 12)));
    signInToTenant($this->tenant, ['support']);

    $byAmount = profileOf($member, '?orders_sort=net')['orders'];
    $secondPage = profileOf($member, '?orders_sort=net&orders=2')['orders'];
    $byRunningTotal = profileOf($member, '?orders_sort=-runningTotal')['orders'];

    // The cheapest is the last order, whose running total is the whole 100 + 200 + … + 1200.
    expect($byAmount['sort'])->toBe('net')
        ->and(array_column($byAmount['rows'], 'order'))->toBe(array_map(fn (int $day): string => sprintf('ORD-%02d', $day), range(12, 3, -1)))
        ->and($byAmount['rows'][0]['runningTotal'])->toBe(7800)
        ->and(array_column($secondPage['rows'], 'order'))->toBe(['ORD-02', 'ORD-01'])
        ->and(array_column($secondPage['rows'], 'runningTotal'))->toBe([2300, 1200])
        ->and($byRunningTotal['rows'][0])->order->toBe('ORD-12')->runningTotal->toBe(7800)
        ->and(array_column(profileOf($member, '?orders_sort=-order')['orders']['rows'], 'order')[0])->toBe('ORD-12')
        ->and(array_column(profileOf($member, '?orders_sort=date')['orders']['rows'], 'order')[0])->toBe('ORD-01');
});

test('each Orders tab column sorts, and an unknown one is newest first', function (string $sort, string $read) {
    $member = Member::factory()->for($this->tenant)->create();
    deliver(
        profileOrder($member, 'ORD-1', '2026-10-01', 1000),
        profileOrder($member, 'ORD-2', '2026-10-02', 2000),
    );
    signInToTenant($this->tenant, ['support']);

    $orders = profileOf($member, '?orders_sort='.urlencode($sort))['orders'];

    expect($orders['sort'])->toBe($read)->and($orders['rows'])->toHaveCount(2);
})->with([
    ...collect(MemberRecord::ORDER_SORTS)->flatMap(fn (string $column): array => [$column => [$column, $column], "-{$column}" => ["-{$column}", "-{$column}"]])->all(),
    'unknown' => ['nonsense', '-date'],
    'a column of All Orders the tab does not show' => ['tax', '-date'],
]);

test('an order\'s points show as expired from their expiry day', function () {
    enableLoyalty(['expiry_months' => 1]);
    $member = Member::factory()->for($this->tenant)->create();
    deliver(profileOrder($member, 'ORD-OLD', '2026-10-04'), profileOrder($member, 'ORD-NEW', '2026-11-03'));
    signInToTenant($this->tenant, ['support']);

    $rows = collect(profileOf($member)['orders']['rows'])->keyBy('order');

    expect($rows['ORD-OLD']['pointsExpire'])->not->toBeNull()
        ->and($rows['ORD-OLD']['pointsExpired'])->toBe($rows['ORD-OLD']['pointsExpire'] <= '2026-11-04')
        ->and($rows['ORD-NEW']['pointsExpired'])->toBeFalse();
});

test('the Points Balance card says what they earn per RM1 at their tier', function () {
    enableLoyalty();
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    $expected = CurrentTenant::run(3, fn (): int => ProgrammeVersion::current()->earnRate(ProgrammeVersion::current()->tierFor(0)));

    expect(profileOf($member)['points']['earnRate'])->toBe($expected)->toBeGreaterThan(0);
});

test('with loyalty off there is no earn rate', function () {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['points'])->enabled->toBeFalse()->earnRate->toBeNull();
});

test('what the Member prefers comes from the warehouse, as of its last build', function () {
    $member = Member::factory()->for($this->tenant)->create();
    WarehouseMarts::profile([
        'tenant_id' => 3, 'member_id' => $member->id, 'favourite_outlet_id' => 'OUT-7', 'top_outlet_share' => 0.75,
        'main_channel' => 'grabfood', 'main_order_type' => 'delivery', 'main_day_part' => 'dinner', 'main_payment' => 'ewallet',
    ]);
    WarehouseMarts::refresh('2026-11-03');
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['preferences'])->toBe([
        'asOf' => '2026-11-03',
        'favouriteOutlet' => 'OUT-7',
        'favouriteOutletShare' => 0.75,
        'mainChannel' => 'grabfood',
        'mainOrderType' => 'delivery',
        'mainDayPart' => 'dinner',
        'mainPayment' => 'ewallet',
    ]);
});

test('before the warehouse has built, the preferences are not known and the profile still opens', function () {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['preferences'])->toBe([
        'asOf' => null, 'favouriteOutlet' => null, 'favouriteOutletShare' => null, 'mainChannel' => null, 'mainOrderType' => null, 'mainDayPart' => null, 'mainPayment' => null,
    ]);
});

test('Back to All Members keeps the list\'s filters, and goes nowhere but the list', function (string $back, string $href) {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member, '?back='.urlencode($back))['back'])->toBe($href);
})->with([
    'the list\'s query' => ['?filter[stage]=active&sort=-spent&page=2', '/members?filter[stage]=active&sort=-spent&page=2'],
    'another site' => ['https://example.com', '/members'],
    'another path' => ['/settings', '/members'],
]);

test('another Tenant\'s Member is not found', function () {
    $theirs = Member::factory()->for(Tenant::factory()->create(['id' => 4]))->create();
    signInToTenant($this->tenant, ['support']);

    $this->get("/members/{$theirs->id}")->assertNotFound();
});

/**
 * An order line of the item, in the category.
 *
 * @return array<string, mixed>
 */
function profileLine(string $lineId, string $item, ?string $category, int $qty = 1): array
{
    return ['line_id' => $lineId, 'item_id' => $item, 'category_id' => $category, 'qty' => $qty, 'unit_price' => 1000, 'net' => 1000 * $qty];
}

test('What They Order is the items in most of the Member\'s orders; a voided order counts for nothing', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $order = fn (string $id, array $lines): array => profileOrder($member, $id, '2026-11-01', lines: $lines);
    deliver(
        $order('ORD-1', [profileLine('1', 'NASI', 'RICE', 3), profileLine('2', 'TEH', 'DRINK')]),
        // Two lines of TEH: one order.
        $order('ORD-2', [profileLine('1', 'NASI', 'RICE'), profileLine('2', 'TEH', 'DRINK'), profileLine('3', 'TEH', 'DRINK')]),
        $order('ORD-3', [profileLine('1', 'KUIH', null, 3)]),
        $order('ORD-4', [profileLine('1', 'NASI', 'RICE', 9)]),
    );
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-4', 'order_version' => 2]));
    signInToTenant($this->tenant, ['support']);

    expect(profileOf($member)['items'])->toBe([
        'orders' => 3,
        'top' => [
            // In two orders; NASI before TEH as more of it was bought.
            ['item' => 'NASI', 'category' => 'RICE', 'orders' => 2, 'share' => 2 / 3],
            ['item' => 'TEH', 'category' => 'DRINK', 'orders' => 2, 'share' => 2 / 3],
            ['item' => 'KUIH', 'category' => null, 'orders' => 1, 'share' => 1 / 3],
        ],
    ]);
});

test('a Member with no orders has nothing in What They Order, and no orders in any month', function () {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);

    $profile = profileOf($member);

    expect($profile['items'])->toBe(['orders' => 0, 'top' => []])
        ->and($profile['months'])->toHaveCount(12)
        ->and(array_sum(array_column($profile['months'], 'orders')))->toBe(0);
});

test('Orders by Month counts the orders not voided by their business date\'s month, the last twelve months to this one', function () {
    $this->travelTo('2026-11-19T04:00:00Z');
    $member = Member::factory()->for($this->tenant)->create();
    deliver(
        profileOrder($member, 'ORD-1', '2026-11-02'),
        profileOrder($member, 'ORD-2', '2026-11-18'),
        profileOrder($member, 'ORD-3', '2026-09-30'),
        profileOrder($member, 'ORD-4', '2025-12-01'),
        // Before the twelve months.
        profileOrder($member, 'ORD-5', '2025-11-30'),
        profileOrder($member, 'ORD-6', '2026-10-05'),
    );
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-6', 'order_version' => 2]));
    signInToTenant($this->tenant, ['support']);

    $months = collect(profileOf($member)['months'])->pluck('orders', 'month')->all();

    expect(array_key_first($months))->toBe('2025-12')
        ->and(array_key_last($months))->toBe('2026-11')
        ->and($months)->toHaveCount(12)
        ->and($months['2026-11'])->toBe(2)
        ->and($months['2026-10'])->toBe(0)
        ->and($months['2026-09'])->toBe(1)
        ->and($months['2025-12'])->toBe(1);
});

test('the points reconciliation adds up to the balance, each adjustment on its own line; Points Used lists each exchange once, made in the app', function () {
    enableLoyalty();
    $member = Member::factory()->for($this->tenant)->create();
    // 300 and 100 points at 1 point per RM1; the refund of RM40 takes 40 back.
    deliver(paid($member, 30000, ['pos_order_id' => 'ORD-1']), paid($member, 10000, ['pos_order_id' => 'ORD-2']));
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-2', 'order_version' => 2, 'lines' => [], 'refund_total' => 4000]));
    $user = signInToTenant($this->tenant, ['support']);
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => makeVoucher(['name' => 'RM5 off'])->id, 'name' => 'Free kopi', 'points' => 120, 'active' => true, 'created_by' => 1]));
    CurrentTenant::run(3, function () use ($member, $reward, $user): void {
        app(ExchangeReward::class)->handle($member, $reward->id);
        app(ExchangeReward::class)->handle($member, $reward->id);
        CustomerDatabase::transaction(fn () => app(PointsLedger::class)->adjust($member->id, 15, $user, 'Goodwill'));
    });
    CurrentTenant::run(3, fn () => MemberVoucher::query()->latest('issued_at')->latest('id')->first()->update(['status' => MemberVoucherStatus::Used, 'used_at' => now()]));

    $points = profileOf($member)['points'];

    expect($points['reconciliation'])->toBe([
        'earned' => 400, 'earnedOrders' => 2, 'bonuses' => 0, 'referrals' => 0, 'adjusted' => 15, 'opening' => 0, 'spentOnRewards' => -240, 'spentOnOrders' => 0,
        'givenBack' => 0, 'takenBack' => -40, 'expired' => 0, 'balance' => 135,
    ])->and($points['balance'])->toBe(135)
        ->and(array_map(fn (array $row): array => [$row['points'], $row['by'], $row['note']], $points['adjustments']))->toBe([[15, $user->name, 'Goodwill']])
        ->and($points['expiryMonths'])->toBe(12)
        ->and($points['adjustReasons'])->toBe(AdjustPointsRequest::REASONS)
        // The used copy was bought with points: it shows once, as its exchange.
        ->and($points['uses']['total'])->toBe(2)
        ->and(array_map(fn (array $row): array => [$row['kind'], $row['what'], $row['channel'], $row['points'], $row['cashOff']], $points['uses']['latest']))->toBe([
            ['reward', 'Free kopi', 'app', 120, null],
            ['reward', 'Free kopi', 'app', 120, null],
        ]);
});

test('Points Used lists points taken off a bill with the money off, and a Voucher given to them used on an order, newest first', function () {
    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['mini_program', 'pos']]);
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);
    deliver(paid($member, 30000, ['pos_order_id' => 'ORD-1']));
    $this->travel(1)->minutes();
    $reservation = holdPoints($member, 100, 'ORD-2', 2000);
    deliver(paid($member, 1900, ['pos_order_id' => 'ORD-2', 'reservations' => [$reservation]]));
    $this->travel(1)->minutes();
    $voucher = makeVoucher(['name' => 'RM5 off lunch']);
    issueVoucher($voucher, $member);
    $held = CurrentTenant::run(3, fn () => app(VoucherHolds::class)->hold($member->id, $voucher->id, 'ORD-3', new Order('OUT-12', null, 3000)));
    deliver(paid($member, 2500, ['pos_order_id' => 'ORD-3', 'reservations' => [$held->id], 'totals' => ['gross' => 3000, 'voucher_discount' => 500, 'collected' => 2500, 'currency' => 'MYR']]));

    $points = profileOf($member)['points'];

    expect($points['uses']['total'])->toBe(2)
        ->and(array_map(fn (array $row): array => [$row['kind'], $row['what'], $row['channel'], $row['points'], $row['cashOff']], $points['uses']['latest']))->toBe([
            ['voucher', 'RM5 off lunch', 'pos', 0, null],
            ['cash', null, 'pos', 100, 100],
        ])
        // They hold enough to spend as cash, where the programme lets them.
        ->and($points['spendAsCashIn'])->toBe(['mini_program', 'pos']);
});

test('a Member holding too few points, or under a programme without points to cash, can spend none as cash', function () {
    enableLoyalty(['points_to_cash' => true]);
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);
    deliver(paid($member, 5000, ['pos_order_id' => 'ORD-1']));

    expect(profileOf($member)['points'])->spendAsCashIn->toBe([])->uses->toBe(['total' => 0, 'latest' => []]);

    enableLoyalty(['points_to_cash' => false]);
    deliver(paid($member, 30000, ['pos_order_id' => 'ORD-2']));

    expect(profileOf($member)['points']['spendAsCashIn'])->toBe([]);
});

test('the Wallet lists each copy held, used or expired, with the Campaign that issued it', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $user = signInToTenant($this->tenant, ['support']);
    $lunch = makeVoucher(['name' => 'RM5 off lunch']);
    $issue = issueVoucher($lunch, $member);
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'voucher_id' => $lunch->id, 'created_by' => $user->id]));
    $segment = lapsingSegment();
    CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => now(),
        'status' => BroadcastStatus::Sent, 'scheduled_by' => $user->id, 'recipients' => 1, 'sent_at' => now(), 'offer_issue_id' => $issue['issue_id'],
    ]));
    $this->travel(1)->minutes();
    $ended = makeVoucher(['name' => 'Old deal']);
    issueVoucher($ended, $member);
    CurrentTenant::run(3, fn () => $ended->update(['ended_at' => now()]));
    $this->travel(1)->minutes();
    $used = makeVoucher(['name' => 'Used deal']);
    issueVoucher($used, $member);
    CurrentTenant::run(3, fn () => copyOf($used, $member)->update(['status' => MemberVoucherStatus::Used, 'used_at' => now()]));

    $wallet = profileOf($member)['wallet'];

    expect($wallet['total'])->toBe(3)
        ->and(array_map(fn (array $copy): array => [$copy['voucher'], $copy['status']], $wallet['latest']))->toBe([
            ['Used deal', 'used'],
            ['Old deal', 'expired'],
            ['RM5 off lunch', 'held'],
        ])
        ->and($wallet['latest'][2])->source->toBe('campaign')->validUntil->toBe('2026-12-31')
        ->and($wallet['latest'][2]['outreach'])->toMatchArray(['kind' => 'campaign', 'name' => 'Win back', 'href' => "/campaigns/{$campaign->id}"]);
});

test('a paused Direct to Wallet Voucher\'s copy reads Paused, as it is out of the app\'s Wallet until resumed; past its last day, Expired', function () {
    $member = Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['support']);
    // Each copy made as an order held it while the Voucher was in Wallets; both are paused since, and October's last day
    // (3 November) has gone.
    $copy = fn (Voucher $voucher): MemberVoucher => CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addWalletCopy($voucher, $member->id));
    $over = makeVoucher(['name' => 'October offer', 'distribution' => 'wallet', 'status' => VoucherStatus::Active, 'valid_from' => '2026-10-01', 'valid_until' => '2026-11-03']);
    $copy($over);
    $this->travel(1)->minutes();
    $direct = makeVoucher(['name' => 'Member offer', 'distribution' => 'wallet', 'status' => VoucherStatus::Active, 'validity' => 'until_paused', 'valid_from' => '2026-10-01', 'valid_until' => null]);
    $copy($direct);
    CurrentTenant::run(3, fn () => Voucher::query()->whereKey([$over->id, $direct->id])->update(['status' => VoucherStatus::Paused]));
    $statuses = fn (): array => array_map(fn (array $row): array => [$row['voucher'], $row['status']], profileOf($member)['wallet']['latest']);

    expect($statuses())->toBe([['Member offer', 'paused'], ['October offer', 'expired']]);

    CurrentTenant::run(3, fn () => $direct->fresh()->update(['status' => VoucherStatus::Active]));
    expect($statuses())->toBe([['Member offer', 'held'], ['October offer', 'expired']]);

    CurrentTenant::run(3, fn () => $direct->fresh()->update(['status' => VoucherStatus::Paused, 'ended_at' => now()]));
    expect($statuses())->toBe([['Member offer', 'expired'], ['October offer', 'expired']]);
});

test('Can Be Messaged On knows a number WhatsApp said is not on WhatsApp, until a WhatsApp to them is delivered (v1.1 reachBy)', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true, 'whatsapp' => true])->create();
    signInToTenant($this->tenant, ['support']);
    $whatsapp = fn (string $status, string $at) => CurrentTenant::run(3, function () use ($member, $status, $at): void {
        $message = WhatsappMessage::query()->create([
            'template_version_id' => 1, 'template_name' => 'we_miss_you', 'language' => 'en', 'content' => [], 'fills' => [],
        ]);
        WhatsappDelivery::query()->create([
            'whatsapp_message_id' => $message->id, 'member_id' => $member->id, 'status' => $status, 'queued_at' => $at,
            ...($status === 'failed' ? ['failure_reason' => 'not_on_whatsapp', 'failure' => 'Number not on WhatsApp', 'failed_at' => $at] : ['delivered_at' => $at]),
        ]);
    });

    expect(profileOf($member)['notOnWhatsapp'])->toBeFalse();

    $whatsapp('failed', '2026-11-01T04:00:00Z');
    expect(profileOf($member)['notOnWhatsapp'])->toBeTrue();

    $whatsapp('delivered', '2026-11-02T04:00:00Z');
    expect(profileOf($member)['notOnWhatsapp'])->toBeFalse();
});

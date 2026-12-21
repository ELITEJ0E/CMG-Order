<?php

use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\Member;
use App\Customer\Orders\OrderRecord;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\Order;
use App\Customer\Vouchers\VoucherHolds;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Testing\TestResponse;

/*
| All Transactions (slice 12d): every POS Order of the Tenant, live, for every CDP user (D2, D3), filtered, sorted and
| paged in the database (D8), exported as a CSV (D9), and each on a page of its own (D10).
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    // 2 November 2026, 10:00 in Malaysia.
    $this->travelTo('2026-11-02T02:00:00Z');
});

/**
 * An order of Hungry House's, by default a Walk-in's RM20 at OUT-1 today at 12:30 Malaysian time.
 *
 * @param  array<string, mixed>  $attributes
 */
function sale(array $attributes = []): PosOrder
{
    $at = $attributes['completed_at'] ?? '2026-11-02T04:30:00Z';

    return PosOrder::factory()->create([
        'tenant_id' => 3,
        'outlet_id' => 'OUT-1',
        'completed_at' => $at,
        'business_date' => substr((string) $at, 0, 10),
        'gross' => 2000,
        'collected' => 2000,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $query
 */
function transactions(array $query = []): TestResponse
{
    return test()->get('/transactions'.($query === [] ? '' : '?'.http_build_query($query)))->assertOk();
}

/**
 * The page's rows' Order Nos.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listed(array $query = []): array
{
    return array_column(transactions($query)->inertiaProps('list.rows'), 'order');
}

test('the list holds the Tenant\'s orders of the period up to today, newest first, with its tabs\' counts: the last 28 days unless another is chosen', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    sale(['pos_order_id' => 'TODAY', 'member_id' => $member->id, 'points_earned' => 20, 'refunded' => 500]);
    sale(['pos_order_id' => 'VOIDED', 'completed_at' => '2026-10-10T04:00:00Z', 'voided_at' => '2026-10-10T05:00:00Z', 'gross' => 9900, 'collected' => 9900]);
    sale(['pos_order_id' => 'FIRST-DAY', 'completed_at' => '2026-08-04T04:00:00Z', 'gross' => 1000, 'collected' => 1000]);
    sale(['pos_order_id' => 'TOO-OLD', 'completed_at' => '2026-08-03T04:00:00Z']);
    PosOrder::factory()->create(['tenant_id' => 4, 'pos_order_id' => 'THEIRS', 'business_date' => '2026-11-02', 'completed_at' => '2026-11-02T04:00:00Z']);

    transactions(['period' => 91])->assertInertia(fn ($page) => $page->component('Transactions/Index')
        ->where('period.days', 91)
        ->where('period.start', '2026-08-04')
        ->where('period.end', '2026-11-02')
        ->where('asOf', '2026-11-02')
        // The tabs count what the list shows, the voided order included (CDP hi-fi `transactions.html`).
        ->where('tabs', ['total' => 3, 'all' => 3, 'member' => 1, 'walkIn' => 2])
        ->missing('totals')
        ->where('list.total', 3)
        ->where('list.rows.0', fn ($row) => $row['order'] === 'TODAY' && $row['memberId'] === $member->id && $row['memberCode'] === 'CUS-000001' && $row['status'] === 'partly_refunded'
            && $row['time'] === '12:30' && $row['dayPart'] === 'lunch')
        ->where('choices.outlet', ['OUT-1'])
        ->where('can.viewMembers', false));

    // The default period is v1.1's last 28 days (HITL 111).
    transactions()->assertInertia(fn ($page) => $page->where('period.days', 28)->where('period.start', '2026-10-06'));
    expect(listed())->toBe(['TODAY', 'VOIDED'])
        ->and(listed(['period' => 91]))->toBe(['TODAY', 'VOIDED', 'FIRST-DAY']);

    // Dates picked (W16): a month, or a range ending past today, which ends today, the live business day (D6).
    transactions(['period' => '2026-10'])->assertInertia(fn ($page) => $page
        ->where('period.start', '2026-10-01')->where('period.end', '2026-10-31')->where('period.query', ['period' => '2026-10']));
    expect(listed(['period' => '2026-10']))->toBe(['VOIDED'])
        ->and(listed(['period' => '2026-10-10..2026-12-31']))->toBe(['TODAY', 'VOIDED']);
    transactions(['period' => '2026-10-10..2026-12-31'])->assertInertia(fn ($page) => $page->where('period.end', '2026-11-02')->where('period.days', 24));
});

test('every order is listed, refunded and voided ones included, each with its Net Total', function () {
    signInToTenant($this->tenant, ['analyst']);
    sale(['pos_order_id' => 'DONE']);
    sale(['pos_order_id' => 'PART', 'refunded' => 500, 'completed_at' => '2026-11-01T04:00:00Z']);
    sale(['pos_order_id' => 'FULL', 'refunded' => 2000, 'completed_at' => '2026-10-31T04:00:00Z']);
    sale(['pos_order_id' => 'VOID', 'voided_at' => '2026-10-30T05:00:00Z', 'completed_at' => '2026-10-30T04:00:00Z']);

    // Every order is listed: there is no filter until the user sets one (the user, 2026-11-04).
    transactions()->assertInertia(fn ($page) => $page
        ->missing('query.filter')
        ->where('list.total', 4)
        ->where('list.rows', fn ($rows) => collect($rows)->pluck('net', 'order')->all() === ['DONE' => 2000, 'PART' => 1500, 'FULL' => 0, 'VOID' => 0]));
});

test('before the Tenant\'s first order there is no period and no list', function () {
    signInToTenant($this->tenant, ['analyst']);

    transactions()->assertInertia(fn ($page) => $page->where('period', null)->where('list', null)->where('tabs', null));
});

test('every filter runs in the database, and one that does not read is ignored', function (array $filter, array $expected) {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3, 'id' => '3f2a0000-0000-4000-8000-000000000001']);
    sale(['pos_order_id' => 'HH-100', 'channel' => 'pos', 'order_type' => 'dine_in', 'collected' => 1500, 'items' => 1, 'tier' => 'BRONZE', 'points_earned' => 15, 'member_id' => $member->id]);
    sale(['pos_order_id' => 'HH-200', 'channel' => 'mini_program', 'order_type' => 'pickup', 'collected' => 4550, 'items' => 4, 'completed_at' => '2026-10-30T12:00:00Z', 'captured_offline' => true]);
    sale(['pos_order_id' => 'MP_300', 'channel' => 'mini_program', 'order_type' => 'delivery', 'collected' => 9000, 'refunded' => 9000, 'completed_at' => '2026-11-01T15:00:00Z']);
    sale(['pos_order_id' => 'HH-400', 'voided_at' => '2026-11-02T05:00:00Z', 'collected' => 2000, 'outlet_id' => 'OUT-2']);

    expect(listed(['filter' => $filter, 'sort' => 'order']))->toBe($expected);
})->with([
    'order contains, any case' => [['order' => 'hh-'], ['HH-100', 'HH-200', 'HH-400']],
    'a LIKE wildcard is plain text' => [['order' => '_'], ['MP_300']],
    'one of the channels' => [['channel' => 'mini_program'], ['HH-200', 'MP_300']],
    'one of the outlets' => [['outlet' => 'OUT-2,OUT-9'], ['HH-400']],
    'status' => [['status' => 'voided,refunded'], ['HH-400', 'MP_300']],
    'day part, in Malaysian time' => [['dayPart' => 'supper,dinner'], ['HH-200', 'MP_300']],
    'tier, none included' => [['tier' => 'none'], ['HH-200', 'HH-400', 'MP_300']],
    'captured offline' => [['capturedOffline' => 'yes'], ['HH-200']],
    'Members only' => [['member' => 'member'], ['HH-100']],
    'Walk-ins only' => [['member' => 'walk_in'], ['HH-200', 'HH-400', 'MP_300']],
    'part of a Member ID' => [['member' => 'member:cus-0000'], ['HH-100']],
    'part of the UUID, which is not shown, finds nothing' => [['member' => 'member:3F2A'], []],
    'grand total in ringgit' => [['total' => '15..45.50'], ['HH-100', 'HH-200', 'HH-400']],
    'grand total from' => [['total' => '45.51..'], ['MP_300']],
    'net total: a full refund and a void come to nothing' => [['net' => '..0'], ['HH-400', 'MP_300']],
    'net total from' => [['net' => '45..'], ['HH-200']],
    'items' => [['items' => '2..'], ['HH-200']],
    'points' => [['points' => '1..'], ['HH-100']],
    'dates' => [['date' => '2026-10-30..2026-10-31'], ['HH-200']],
    'dates from' => [['date' => '2026-11-01..'], ['HH-100', 'HH-400', 'MP_300']],
    'combined' => [['channel' => 'mini_program', 'status' => 'completed'], ['HH-200']],
    'unreadable values are ignored' => [['total' => 'lots', 'date' => '2026-13-40..', 'nope' => 'x', 'time' => '12:00'], ['HH-100', 'HH-200', 'HH-400', 'MP_300']],
]);

test('the search finds part of an order number, a Member ID or an outlet, any case', function (string $words, array $expected) {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3, 'id' => '3f2a0000-0000-4000-8000-000000000001']);
    sale(['pos_order_id' => 'HH-100', 'member_id' => $member->id]);
    sale(['pos_order_id' => 'HH-200', 'outlet_id' => 'BANGSAR', 'completed_at' => '2026-11-01T04:00:00Z']);
    sale(['pos_order_id' => 'MP_300', 'completed_at' => '2026-10-31T04:00:00Z']);

    expect(listed(['q' => $words, 'sort' => 'order']))->toBe($expected);
    transactions(['q' => $words])->assertInertia(fn ($page) => $page->where('tabs.total', 3)->where('tabs.all', count($expected))->where('query.q', $words));
})->with([
    'order number' => ['hh-2', ['HH-200']],
    'Member ID' => ['cus-000001', ['HH-100']],
    'part of the UUID, which is not shown' => ['3F2A', []],
    'outlet' => ['bangsar', ['HH-200']],
    'a LIKE wildcard is plain text' => ['_', ['MP_300']],
    'nothing' => ['zzz', []],
]);

test('each tab counts what it would show under the search and the other filters, whichever tab is chosen', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    sale(['pos_order_id' => 'HH-100', 'member_id' => $member->id, 'channel' => 'pos']);
    sale(['pos_order_id' => 'HH-200', 'channel' => 'pos']);
    sale(['pos_order_id' => 'HH-300', 'channel' => 'mini_program']);
    sale(['pos_order_id' => 'XX-400', 'channel' => 'pos']);

    // CDP hi-fi v1.0 `tablefilter.js`: All is the list's "Showing n"; the total is its "of N".
    transactions(['q' => 'hh', 'filter' => ['channel' => 'pos', 'member' => 'walk_in']])->assertInertia(fn ($page) => $page
        ->where('tabs', ['total' => 4, 'all' => 2, 'member' => 1, 'walkIn' => 1])
        ->where('list.total', 1));
});

test('the search keeps to the other filters', function () {
    signInToTenant($this->tenant, ['analyst']);
    sale(['pos_order_id' => 'HH-100', 'channel' => 'pos']);
    sale(['pos_order_id' => 'HH-200', 'channel' => 'mini_program', 'completed_at' => '2026-11-01T04:00:00Z']);

    expect(listed(['q' => 'hh', 'filter' => ['channel' => 'pos']]))->toBe(['HH-100']);
});

test('any column sorts either way, and the page size and page are kept within bounds', function () {
    signInToTenant($this->tenant, ['analyst']);
    foreach (range(1, 30) as $n) {
        sale(['pos_order_id' => sprintf('ORD-%02d', $n), 'collected' => $n * 100, 'completed_at' => sprintf('2026-10-%02dT04:00:00Z', $n)]);
    }

    expect(listed(['period' => 91, 'sort' => 'total'])[0])->toBe('ORD-01')
        ->and(listed(['period' => 91, 'sort' => '-total'])[0])->toBe('ORD-30')
        ->and(listed(['period' => 91, 'sort' => 'nonsense'])[0])->toBe('ORD-30')
        ->and(listed(['period' => 91, 'per' => 7]))->toHaveCount(30)
        ->and(listed(['period' => 91, 'per' => 25]))->toHaveCount(25)
        ->and(listed(['period' => 91, 'per' => 25, 'page' => 2]))->toBe(['ORD-05', 'ORD-04', 'ORD-03', 'ORD-02', 'ORD-01']);

    // 50 a page unless asked, as the CDP hi-fi's list.
    transactions(['period' => 91])->assertInertia(fn ($page) => $page->where('query.per', 50)->where('list.lastPage', 1));
    transactions(['period' => 91, 'per' => 25, 'page' => 99])->assertInertia(fn ($page) => $page->where('list.page', 2)->where('list.lastPage', 2)->where('list.from', 26)->where('list.to', 30));
});

test('a page in the list\'s second half, read from its end, holds the same rows as reading from the start', function (string $sort) {
    signInToTenant($this->tenant, ['analyst']);
    // Ties and empty cells, so the order rests on the tie-break and on where the empty cells go.
    foreach (range(1, 30) as $n) {
        sale(['pos_order_id' => sprintf('ORD-%02d', $n), 'collected' => ($n % 4) * 100, 'tax' => $n % 3 === 0 ? null : ($n % 5) * 10, 'completed_at' => sprintf('2026-10-%02dT04:00:00Z', 1 + $n % 7)]);
    }

    $whole = listed(['period' => 91, 'sort' => $sort, 'per' => 50]);
    $paged = [...listed(['period' => 91, 'sort' => $sort, 'per' => 25, 'page' => 1]), ...listed(['period' => 91, 'sort' => $sort, 'per' => 25, 'page' => 2])];

    expect($whole)->toHaveCount(30)->and($paged)->toBe($whole);
})->with(['total', '-total', 'tax', '-tax', 'date', '-date', 'member', 'dayPart']);

test('Day Part sorts breakfast to supper, and by the time within each', function () {
    signInToTenant($this->tenant, ['analyst']);
    // Malaysian times: 23:00 and 06:59 are supper, 08:00 breakfast, 16:00 tea, 07:00 the first breakfast.
    sale(['pos_order_id' => 'SUPPER-LATE', 'completed_at' => '2026-10-31T22:59:00Z', 'business_date' => '2026-11-01']);
    sale(['pos_order_id' => 'BREAKFAST', 'completed_at' => '2026-11-01T00:00:00Z', 'business_date' => '2026-11-01']);
    sale(['pos_order_id' => 'SUPPER-EARLY', 'completed_at' => '2026-10-31T15:00:00Z', 'business_date' => '2026-10-31']);
    sale(['pos_order_id' => 'TEA', 'completed_at' => '2026-11-01T08:00:00Z', 'business_date' => '2026-11-01']);
    sale(['pos_order_id' => 'FIRST', 'completed_at' => '2026-10-31T23:00:00Z', 'business_date' => '2026-11-01']);

    expect(listed(['sort' => 'dayPart']))->toBe(['FIRST', 'BREAKFAST', 'TEA', 'SUPPER-EARLY', 'SUPPER-LATE'])
        ->and(listed(['sort' => '-dayPart']))->toBe(['SUPPER-LATE', 'SUPPER-EARLY', 'TEA', 'BREAKFAST', 'FIRST']);
});

test('each Day Part starts on its hour in Malaysian time, on v1.1\'s hours, and an order before 07:00 is the night\'s', function () {
    signInToTenant($this->tenant, ['analyst']);
    // Malaysian time is UTC+8: 07:00 there is 23:00 UTC the day before.
    $at = [
        '06:59' => '2026-10-31T22:59:00Z', '07:00' => '2026-10-31T23:00:00Z', '10:59' => '2026-11-01T02:59:00Z',
        '11:00' => '2026-11-01T03:00:00Z', '14:59' => '2026-11-01T06:59:00Z', '15:00' => '2026-11-01T07:00:00Z',
        '16:59' => '2026-11-01T08:59:00Z', '17:00' => '2026-11-01T09:00:00Z', '20:59' => '2026-11-01T12:59:00Z',
        '21:00' => '2026-11-01T13:00:00Z',
    ];

    foreach ($at as $time => $completedAt) {
        sale(['pos_order_id' => $time, 'completed_at' => $completedAt, 'business_date' => '2026-11-01']);
    }

    $parts = collect(transactions(['sort' => 'dayPart'])->inertiaProps('list.rows'))->pluck('dayPart', 'order')->all();

    expect($parts)->toBe([
        '07:00' => 'breakfast', '10:59' => 'breakfast', '11:00' => 'lunch', '14:59' => 'lunch', '15:00' => 'tea',
        '16:59' => 'tea', '17:00' => 'dinner', '20:59' => 'dinner', '21:00' => 'supper', '06:59' => 'supper',
    ]);
});

test('empty cells sort last either way, and Walk-ins after Members', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    sale(['pos_order_id' => 'NO-TAX', 'tax' => null]);
    sale(['pos_order_id' => 'TAX-1', 'tax' => 100, 'member_id' => $member->id]);
    sale(['pos_order_id' => 'TAX-2', 'tax' => 200]);

    expect(listed(['sort' => 'tax']))->toBe(['TAX-1', 'TAX-2', 'NO-TAX'])
        ->and(listed(['sort' => '-tax']))->toBe(['TAX-2', 'TAX-1', 'NO-TAX'])
        ->and(listed(['sort' => 'member'])[0])->toBe('TAX-1')
        ->and(listed(['sort' => '-member'])[0])->toBe('TAX-1');
});

test('Payment lists how each order was paid, each method once in the order paid, and filters and sorts by it', function () {
    signInToTenant($this->tenant, ['analyst']);
    deliver(
        orderCompleted(['pos_order_id' => 'SPLIT', 'business_date' => '2026-11-01', 'completed_at' => '2026-11-01T04:00:00Z', 'payments' => [
            ['method' => 'ewallet', 'provider' => 'TNG eWallet', 'amount' => 2000],
            ['method' => 'cash', 'amount' => 800],
            ['method' => 'ewallet', 'provider' => 'GrabPay', 'amount' => 380],
        ]]),
        orderCompleted(['pos_order_id' => 'CARD', 'business_date' => '2026-11-01', 'completed_at' => '2026-11-01T05:00:00Z', 'payments' => [['method' => 'card', 'amount' => 3180]]]),
        orderCompleted(['pos_order_id' => 'UNSAID', 'business_date' => '2026-11-01', 'completed_at' => '2026-11-01T06:00:00Z']),
    );

    $rows = collect(transactions(['sort' => 'order'])->inertiaProps('list.rows'))->mapWithKeys(fn (array $row): array => [$row['order'] => $row['payments']])->all();

    expect($rows)->toBe(['CARD' => ['card'], 'SPLIT' => ['ewallet', 'cash'], 'UNSAID' => []])
        // Any method paid, not only the first.
        ->and(listed(['filter' => ['payment' => 'cash'], 'sort' => 'order']))->toBe(['SPLIT'])
        ->and(listed(['filter' => ['payment' => 'card,ewallet'], 'sort' => 'order']))->toBe(['CARD', 'SPLIT'])
        // By the first method paid; an order with none last either way.
        ->and(listed(['sort' => 'payment']))->toBe(['CARD', 'SPLIT', 'UNSAID'])
        ->and(listed(['sort' => '-payment']))->toBe(['SPLIT', 'CARD', 'UNSAID']);
});

test('Customer sorts Members\' orders before Guests\' or after; its filter is Member ID\'s', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    sale(['pos_order_id' => 'GUEST-1', 'completed_at' => '2026-11-02T03:00:00Z']);
    sale(['pos_order_id' => 'MEMBER-1', 'member_id' => $member->id]);
    sale(['pos_order_id' => 'GUEST-2', 'completed_at' => '2026-11-02T01:00:00Z']);

    expect(listed(['sort' => 'customer']))->toBe(['MEMBER-1', 'GUEST-1', 'GUEST-2'])
        ->and(listed(['sort' => '-customer']))->toBe(['GUEST-2', 'GUEST-1', 'MEMBER-1'])
        // The column has no filter of its own: the page sends Member ID's.
        ->and(listed(['filter' => ['customer' => 'member']]))->toBe(['MEMBER-1', 'GUEST-1', 'GUEST-2']);
});

test('a tick-list offers the values of the period\'s orders only, and none of another Tenant\'s', function () {
    signInToTenant($this->tenant, ['analyst']);
    sale(['outlet_id' => 'OUT-2', 'channel' => 'mini_program', 'tier' => 'GOLD']);
    sale(['outlet_id' => 'OUT-1', 'channel' => 'pos']);
    sale(['outlet_id' => 'OUT-OLD', 'completed_at' => '2026-09-01T04:00:00Z']);
    PosOrder::factory()->create(['tenant_id' => 4, 'outlet_id' => 'THEIRS', 'business_date' => '2026-11-02', 'completed_at' => '2026-11-02T04:00:00Z']);

    transactions(['period' => 28])->assertInertia(fn ($page) => $page
        ->where('choices.outlet', ['OUT-1', 'OUT-2'])
        ->where('choices.channel', ['mini_program', 'pos'])
        ->where('choices.tier', ['GOLD']));
    transactions(['period' => 91])->assertInertia(fn ($page) => $page->where('choices.outlet', ['OUT-1', 'OUT-2', 'OUT-OLD']));
});

test('the export is the filtered list, every column, in its sort, money in ringgit, with no personal data', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aina', 'phone' => '60123456789']);
    sale(['pos_order_id' => 'A-1', 'member_id' => $member->id, 'collected' => 1999, 'service_charge' => 180, 'tier' => 'BRONZE', 'points_earned' => 19, 'items' => 2]);
    sale(['pos_order_id' => '=HYPERLINK("x")', 'completed_at' => '2026-11-01T04:00:00Z']);
    sale(['pos_order_id' => 'POS-ONLY', 'channel' => 'mini_program']);

    $csv = $this->get('/transactions/export?'.http_build_query(['filter' => ['channel' => 'pos']]))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=transactions-2026-11-01-to-2026-11-02.csv')
        ->streamedContent();
    $rows = array_map(str_getcsv(...), array_filter(explode("\n", $csv)));

    expect($rows[0])->toBe(['Order No', 'Business date', 'Time', 'Day part', 'Outlet ID', 'Channel', 'Order type', 'Status', 'Payment', 'Member ID', 'Tier', 'Items', 'Gross', 'Promotion discount', 'Voucher discount', 'Service charge', 'Tax', 'Grand total', 'Refunded', 'Net total', 'Currency', 'Points earned', 'Points spent', 'Points expire', 'Captured offline'])
        ->and($rows[1])->toBe(['A-1', '2026-11-02', '12:30', 'lunch', 'OUT-1', 'pos', 'dine_in', 'completed', '', 'CUS-000001', 'BRONZE', '2', '20.00', '0.00', '0.00', '1.80', '', '19.99', '0.00', '19.99', 'MYR', '19', '0', '', 'no'])
        ->and($rows[2][0])->toBe("'=HYPERLINK(\"x\")")
        ->and($rows)->toHaveCount(3)
        ->and($csv)->not->toContain('Aina')->not->toContain('60123456789');
});

test('the export keeps to the search', function () {
    signInToTenant($this->tenant, ['analyst']);
    sale(['pos_order_id' => 'HH-100']);
    sale(['pos_order_id' => 'MP-200']);

    $csv = $this->get('/transactions/export?q=hh')->assertOk()->streamedContent();
    $rows = array_map(str_getcsv(...), array_filter(explode("\n", $csv)));

    expect(array_column(array_slice($rows, 1), 0))->toBe(['HH-100']);
});

test('the export holds every row, a batch at a time', function () {
    signInToTenant($this->tenant, ['analyst']);
    PosOrder::factory()->count(1203)->create(['tenant_id' => 3, 'business_date' => '2026-11-01', 'completed_at' => '2026-11-01T04:00:00Z']);

    $csv = $this->get('/transactions/export')->assertOk()->streamedContent();

    expect(substr_count($csv, "\n"))->toBe(1204);
});

test('an order\'s page shows every field, its lines and refunds, its points, and its Member all time', function () {
    // Support may see Members' personal data, so the Member ID links to the profile.
    signInToTenant($this->tenant, ['support']);
    enableLoyalty();
    $member = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($member, 3000, ['pos_order_id' => 'EARLIER', 'completed_at' => '2026-10-20T04:16:00Z']));
    deliver(paid($member, 5000, [
        'lines' => [
            ['line_id' => 'L1', 'item_id' => 'ITM-1', 'category_id' => 'CAT-1', 'qty' => 2, 'unit_price' => 2000, 'net' => 4000],
            ['line_id' => 'L2', 'item_id' => 'ITM-2', 'qty' => 1, 'unit_price' => 600, 'net' => 600],
        ],
        'totals' => ['gross' => 4600, 'service_charge' => 160, 'tax' => 240, 'collected' => 5000, 'currency' => 'MYR'],
        'completed_at' => '2026-11-01T11:00:00Z', 'business_date' => '2026-11-01',
    ]));
    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [['line_id' => 'L2', 'qty' => 1, 'amount' => 600]], 'refund_total' => 600]));
    $order = CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-1')->sole());

    $this->get("/transactions/{$order->id}?back=".urlencode('?sort=total&page=2'))->assertOk()->assertInertia(fn ($page) => $page->component('Transactions/Show')
        ->where('order.order', 'ORD-1')
        ->where('order.memberCode', 'CUS-000001')
        ->where('order.status', 'partly_refunded')
        ->where('order.serviceCharge', 160)
        ->where('order.tax', 240)
        ->where('order.net', 4400)
        ->where('lines.1', fn ($line) => $line['item_id'] === 'ITM-2' && $line['refundedQty'] === 1 && $line['refunded'] === 600)
        ->where('lines.0.refunded', 0)
        ->where('refunds.0.counted', 600)
        ->where('points.earned', 44)
        ->where('points.tier', 'BRONZE')
        ->where('points.earnRate', 1000000)
        ->where('points.entries', fn ($entries) => collect($entries)->pluck('kind')->all() === ['earn', 'order_change'])
        ->where('member.orders', 2)
        ->where('member.position', 2)
        ->where('member.spent', 7400)
        ->where('member.average', 3700)
        ->where('member.tier', 'BRONZE')
        ->where('others.total', 1)
        ->where('others.rows.0.order', 'EARLIER')
        ->where('tiers.BRONZE', 'Bronze')
        ->where('back', ['href' => '/transactions?sort=total&page=2', 'label' => 'list'])
        ->where('can.viewMembers', true));

    $this->get("/transactions/{$order->id}?from=member")->assertInertia(fn ($page) => $page->where('back', ['href' => "/members/{$member->id}", 'label' => 'member']));
    $this->get("/transactions/{$order->id}?back=".urlencode('https://evil.example'))->assertInertia(fn ($page) => $page->where('back.href', '/transactions'));
});

test('the Member\'s other orders sort by any column, either way, from page one, the newest first unless asked', function () {
    signInToTenant($this->tenant, ['support']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    foreach (range(1, 12) as $n) {
        deliver(paid($member, 100 * (13 - $n), [
            'pos_order_id' => sprintf('ORD-%02d', $n),
            'outlet_id' => $n % 2 === 0 ? 'OUT-A' : 'OUT-B',
            'business_date' => sprintf('2026-10-%02d', $n),
            'completed_at' => sprintf('2026-10-%02dT04:00:00Z', $n),
        ]));
    }
    $order = CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-12')->sole());
    $others = fn (string $query = ''): array => $this->get("/transactions/{$order->id}{$query}")->assertOk()->inertiaProps('others');

    $newest = $others();
    $byTotal = $others('?others_sort=-total');
    $byTotalSecond = $others('?others_sort=-total&others=2');

    expect($newest['sort'])->toBe('-date')
        ->and(array_column($newest['rows'], 'order'))->toBe(array_map(fn (int $n): string => sprintf('ORD-%02d', $n), range(11, 2, -1)))
        ->and($byTotal['sort'])->toBe('-total')
        ->and(array_column($byTotal['rows'], 'order'))->toBe(array_map(fn (int $n): string => sprintf('ORD-%02d', $n), range(1, 10)))
        ->and(array_column($byTotalSecond['rows'], 'order'))->toBe(['ORD-11'])
        // Ties sort newest first.
        ->and(array_column($others('?others_sort=outlet')['rows'], 'order'))->toBe(['ORD-10', 'ORD-08', 'ORD-06', 'ORD-04', 'ORD-02', 'ORD-11', 'ORD-09', 'ORD-07', 'ORD-05', 'ORD-03'])
        ->and($others('?others_sort=runningTotal')['sort'])->toBe('-date');
});

test('each Other Orders column sorts either way', function (string $sort) {
    signInToTenant($this->tenant, ['support']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($member, 1000, ['pos_order_id' => 'ORD-A', 'business_date' => '2026-10-01', 'completed_at' => '2026-10-01T04:00:00Z']));
    deliver(paid($member, 2000, ['pos_order_id' => 'ORD-B', 'business_date' => '2026-10-02', 'completed_at' => '2026-10-02T04:00:00Z', 'outlet_id' => 'OUT-2', 'order_type' => 'takeaway']));
    deliver(paid($member, 3000, ['pos_order_id' => 'ORD-C', 'business_date' => '2026-10-03', 'completed_at' => '2026-10-03T04:00:00Z']));
    $order = CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-C')->sole());

    $others = $this->get("/transactions/{$order->id}?others_sort={$sort}")->assertOk()->inertiaProps('others');

    expect($others['sort'])->toBe($sort)->and($others['rows'])->toHaveCount(2);
})->with(fn (): array => collect(OrderRecord::OTHERS_SORTS)->flatMap(fn (string $column): array => [$column, "-{$column}"])->all());

test('the Member card says how long since their last order and their usual gap, for Status\'s tip', function () {
    signInToTenant($this->tenant, ['support']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    foreach (['2026-10-01', '2026-10-08', '2026-10-15', '2026-10-22'] as $n => $day) {
        deliver(paid($member, 1000, ['pos_order_id' => "ORD-{$n}", 'business_date' => $day, 'completed_at' => "{$day}T04:00:00Z"]));
    }
    $order = CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-3')->sole());

    // Today is 2 November: 11 days since 22 October, with a usual gap of 7 days.
    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page
        ->where('member.quietDays', 11)
        ->where('member.usualGap', 7)
        ->where('asOf', '2026-11-02'));
});

test('the heading line names the Member only to staff who may see personal data (v1.1)', function () {
    $member = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aisyah', 'last_name' => 'Rahman']);
    $order = sale(['member_id' => $member->id]);
    $guest = sale(['pos_order_id' => 'GUEST']);

    signInToTenant($this->tenant, ['support']);
    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page->where('memberName', 'Aisyah Rahman'));
    $this->get("/transactions/{$guest->id}")->assertInertia(fn ($page) => $page->where('memberName', null));

    signInToTenant($this->tenant, ['analyst']);
    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page->where('memberName', null)->where('can.viewMembers', false));
});

test('an order that used a Campaign\'s Voucher is credited to its Broadcast, unless it was voided', function () {
    $user = signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    $voucher = makeVoucher(['name' => 'RM5 off lunch']);
    $issue = issueVoucher($voucher, $member);
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'voucher_id' => $voucher->id, 'created_by' => $user->id]));
    $segment = lapsingSegment();
    CurrentTenant::run(3, fn () => $campaign->broadcasts()->create([
        'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => now(),
        'status' => BroadcastStatus::Sent, 'scheduled_by' => $user->id, 'recipients' => 1, 'sent_at' => now(), 'offer_issue_id' => $issue['issue_id'],
    ]));
    $held = CurrentTenant::run(3, fn () => app(VoucherHolds::class)->hold($member->id, $voucher->id, 'ORD-1', new Order('OUT-12', null, 3000)));
    deliver(paid($member, 2500, ['reservations' => [$held->id], 'totals' => ['gross' => 3000, 'voucher_discount' => 500, 'collected' => 2500, 'currency' => 'MYR']]));
    $order = CurrentTenant::run(3, fn () => PosOrder::query()->sole());

    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page
        ->where('vouchers.used.0.voucher', 'RM5 off lunch')
        ->where('vouchers.used.0.discount', 500)
        ->where('vouchers.used.0.returned', false)
        ->where('vouchers.credited.kind', 'campaign')
        ->where('vouchers.credited.name', 'Win back')
        ->where('vouchers.credited.href', "/campaigns/{$campaign->id}"));

    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page
        ->where('order.status', 'voided')
        ->where('vouchers.used.0.returned', true)
        ->where('vouchers.credited', null));
});

test('an anonymised Member\'s orders keep their Member ID and say so, with no Member card and no other orders', function () {
    signInToTenant($this->tenant, ['admin']);
    $member = Member::factory()->create(['tenant_id' => 3]);
    $order = sale(['member_id' => $member->id]);
    CurrentTenant::run(3, fn () => app(AnonymiseMember::class)->handle($member, null, User::factory()->for($this->tenant)->create()));

    transactions()->assertInertia(fn ($page) => $page->where('list.rows.0.memberCode', 'CUS-000001')->where('list.rows.0.memberId', $member->id));
    $this->get("/transactions/{$order->id}")->assertInertia(fn ($page) => $page
        ->where('order.memberCode', 'CUS-000001')
        ->where('member', ['id' => $member->id, 'anonymised' => true])
        ->where('others', null));
});

test('another Tenant\'s order is not found', function () {
    signInToTenant($this->tenant, ['analyst']);
    $theirs = PosOrder::factory()->create(['tenant_id' => 4]);

    $this->get("/transactions/{$theirs->id}")->assertNotFound();
});

test('staff without a CDP role cannot open it', function () {
    signInWithRoles(User::factory()->for($this->tenant)->create(), ['not-a-cdp-role']);

    $this->get('/transactions')->assertForbidden();
});

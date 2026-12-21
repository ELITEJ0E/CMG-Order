<?php

use App\Domain\Staff\Role;
use App\Models\Item;
use App\Models\Order;
use App\Pipeline\PipelineCursor;
use App\Sync\ChangeFeed;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeCdp;
use Tests\Support\PipelineContract;

/*
 * The pipeline API (B13): what the data pipeline reads of a Tenant, signed in as `data-pipeline`. Orders are written
 * through sync as a device sends them, and read after a cursor over the outlet's changes; every document served is
 * held to its schema in resources/contracts/pipeline and checked for personal data. Figures are worked by hand:
 * wedges are RM11.80 and aglio olio RM24.70, a takeaway pays 6 % SST, a dine-in 10 % service charge and then SST.
 */

/** Keycloak's keys and these Organizations: Hungry House with the POS and the CDP, Space Burger with the POS only. */
function pipelineKeycloak(): void
{
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp']),
        FakeOrganizations::organization(2, 'Space Burger', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['cdp']),
    ]);
}

beforeEach(function () {
    pipelineKeycloak();
    $this->cdp = fakeCdp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides'], ['code' => 'PASTA', 'name' => 'Pasta']],
        'items' => [
            ['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180],
            ['code' => 'PAS-001', 'category' => 'PASTA', 'name' => 'Aglio Olio', 'price' => 2470],
        ],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->where('code', 'SID-003')->sole());
    $this->aglio = CurrentTenant::run(3, fn () => Item::query()->where('code', 'PAS-001')->sole());
});

/** The data pipeline's service token, as Keycloak issues `data-pipeline` by the client credentials grant. */
function pipelineToken(string $client = 'data-pipeline', string $audience = 'pos-api'): string
{
    return backOfficeToken($audience, $client);
}

/**
 * A request of the data pipeline for the Tenant, with its token unless the headers say otherwise.
 *
 * @param  array<string, int|string>  $query
 * @param  array<string, string>|null  $headers
 */
function pipelineGet(string $uri, int $tenantId = 3, array $query = [], ?array $headers = null): TestResponse
{
    $headers ??= ['Authorization' => 'Bearer '.pipelineToken(), 'Genie-Tenant-Id' => (string) $tenantId];

    return test()->getJson('/api/pipeline/v1/'.$uri.($query === [] ? '' : '?'.http_build_query($query)), $headers);
}

/**
 * A page of the resource, answered 200 and held to the contract: `{<resource>: [...], cursor, has_more}`.
 *
 * @param  array<string, int|string>  $query
 * @return array<string, mixed>
 */
function pipelinePage(string $resource, string $uri, array $query = [], int $tenantId = 3): array
{
    $page = pipelineGet($uri, $tenantId, $query)->assertOk()->json();
    PipelineContract::assertPage($resource, $page);

    return $page;
}

/**
 * A page of the test outlet's orders (or `refunds`) after the cursor.
 *
 * @return array{orders?: list<array<string, mixed>>, refunds?: list<array<string, mixed>>, cursor: string, has_more: bool}
 */
function outletPage(string $resource = 'orders', ?string $cursor = null, ?int $limit = null): array
{
    return pipelinePage($resource, 'outlets/'.test()->outlet->id.'/'.$resource, array_filter(['cursor' => $cursor, 'limit' => $limit], fn ($value) => $value !== null));
}

/**
 * A takeaway of `$quantity` wedges paid by card and completed, `$more` card payments taken after the first: the
 * commands from the sequence on, with the order's, its line's and its payments' IDs.
 *
 * @param  list<int>  $more
 * @return array{order: string, line: string, payments: list<string>, bill: array<string, int>, commands: list<array<string, mixed>>, next: int}
 */
function pipelineSale(int $sequence, int $quantity = 1, int $number = 421, array $more = []): array
{
    $orderId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity);
    $bill = takeawayBill(1180 * $quantity);
    $commands = openWith($sequence, $orderId, [$line], $number);
    $next = $sequence + 2;
    foreach ([$bill['total'], ...$more] as $amount) {
        $commands[] = paymentTaken($next++, $orderId, 'card', $amount);
    }
    $commands[] = envelope($next++, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]);

    return [
        'order' => $orderId,
        'line' => $line['line_id'],
        'payments' => array_map(fn (array $command) => $command['payload']['payment_id'], array_values(array_filter($commands, fn (array $command) => $command['type'] === 'PaymentTaken'))),
        'bill' => $bill,
        'commands' => $commands,
        'next' => $next,
    ];
}

/** Sends the commands from the test device, each accepted. */
function sentAccepted(array $commands, ?string $token = null): void
{
    sendCommands($token ?? test()->token, $commands)->assertOk()->assertJsonPath('results.*.status', array_fill(0, count($commands), 'accepted'));
}

test('sold and voided orders are served; open, held and cancelled ones are not, and a held one comes once completed', function () {
    $table = floorTable($this->outlet, 'T3');
    $sale = pipelineSale(1, 2, number: 1);
    $dineIn = (string) Str::uuid7();
    $dineInBill = dineInBill(2470);
    [$voided, $cancelled, $held, $open] = [(string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7()];
    sentAccepted([
        ...$sale['commands'],
        ...dineInWith(5, $dineIn, $table->id, [soldLine($this->aglio)], number: 2),
        paymentTaken(7, $dineIn, 'cash', $dineInBill['total'], 0, 5000),
        envelope(8, 'OrderCompleted', ['order_id' => $dineIn, 'bill' => $dineInBill, 'receipt_token' => receiptToken()]),
        ...openWith(9, $voided, [soldLine($this->wedges)], 3),
        envelope(11, 'OrderVoided', ['order_id' => $voided, 'reason' => 'Customer left'], approval: ['staff_id' => $this->farid->id, 'permission' => 'void_unpaid_order']),
        ...openWith(12, $cancelled, [soldLine($this->wedges)], 4),
        envelope(14, 'OrderCancelled', ['order_id' => $cancelled, 'reason' => 'Customer changed mind']),
        ...openWith(15, $held, [soldLine($this->wedges)], 5),
        envelope(17, 'OrderHeld', ['order_id' => $held]),
        ...openWith(18, $open, [soldLine($this->wedges)], 6),
    ]);

    $page = outletPage();
    [$takeaway, $dine, $void] = $page['orders'];
    $stored = CurrentTenant::run(3, fn () => Order::query()->findOrFail($sale['order']));
    expect(array_column($page['orders'], 'pos_order_id'))->toBe([$sale['order'], $dineIn, $voided])
        ->and($page['has_more'])->toBeFalse()
        ->and($takeaway)->toMatchArray([
            'order_version' => $stored->revision,
            'outlet_id' => $this->outlet->id,
            'business_date' => '2026-12-10',
            'completed_at' => $stored->document['closed_at'],
            'voided_at' => null,
            'placed_at' => $stored->document['opened_at'],
            'channel' => 'pos',
            'order_type' => 'takeaway',
            'totals' => ['gross' => 2360, 'promotion_discount' => 0, 'service_charge' => 0, 'tax' => 142, 'collected' => 2502, 'currency' => 'MYR'],
            'payments' => [['method' => 'card', 'provider' => null, 'amount' => 2502]],
        ])
        ->and($takeaway['lines'])->toBe([[
            'line_id' => $sale['commands'][1]['payload']['lines'][0]['line_id'],
            'item_id' => $this->wedges->id,
            'category_id' => $this->wedges->category_id,
            'qty' => 2,
            'unit_price' => 1180,
            'promotion_discount' => 0,
            'net' => 2360,
        ]])
        // RM24.70, 247 service charge, and 6 % of 2717 = 163.02 → 163: RM28.80, no rounding.
        ->and([$dine['order_type'], $dine['totals']['service_charge'], $dine['totals']['tax'], $dine['totals']['collected']])->toBe(['dine_in', 247, 163, 2880])
        ->and($void)->toMatchArray(['completed_at' => null, 'payments' => []])
        ->and($void['voided_at'])->toBeString()
        ->and($void['totals']['collected'])->toBe(0)
        ->and($void['lines'])->toHaveCount(1);

    sentAccepted([
        envelope(20, 'OrderResumed', ['order_id' => $held]),
        paymentTaken(21, $held, 'card', 1251),
        envelope(22, 'OrderCompleted', ['order_id' => $held, 'bill' => takeawayBill(1180), 'receipt_token' => receiptToken()]),
    ]);

    $next = outletPage(cursor: $page['cursor']);
    expect(array_column($next['orders'], 'pos_order_id'))->toBe([$held]);

    $empty = outletPage(cursor: $next['cursor']);
    expect($empty)->toBe(['orders' => [], 'cursor' => $next['cursor'], 'has_more' => false]);
});

test('a refund of lines is one refund document filed under its own day, and its order is served again at a later version', function () {
    $sale = pipelineSale(1, 3);
    sentAccepted([...$sale['commands'], envelope($sale['next'], 'DrawerCounted', ['drawer_session_id' => $this->drawerId, 'counted' => 20000, 'reason' => null], $this->farid->id)]);
    terminal('POST', 'business-days/2026-12-10/close', $this->token, ['staff_id' => $this->farid->id], ['Idempotency-Key' => (string) Str::uuid7()])->assertCreated();
    $first = outletPage();
    $refundId = (string) Str::uuid7();

    // The next day, 1 of the 3 wedges back: RM11.80 and 212 × 1/3 = 70.67 → 71 of the SST, RM12.51 to the card.
    $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00:00', 'Asia/Kuala_Lumpur'));
    pipelineKeycloak();
    openBusinessDay($this->outlet, $this->aisyah, '2026-12-11');
    openCashDrawer($this->device, $this->aisyah, 10000, '2026-12-11');
    sentAccepted([envelope($sale['next'] + 1, 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => $refundId,
        'lines' => [['line_id' => $sale['line'], 'quantity' => 1]],
        'bill' => ['gross' => 1180, 'discount' => 0, 'net' => 1180, 'service_charge' => 0, 'tax' => 71, 'total' => 1251],
        'payments' => [['payment_id' => $sale['payments'][0], 'tender' => 'card', 'amount' => 1251, 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
        'business_date' => '2026-12-11',
    ], $this->farid->id)]);

    $refunds = outletPage('refunds');
    $stored = CurrentTenant::run(3, fn () => Order::query()->findOrFail($sale['order']));
    expect($refunds['refunds'])->toBe([[
        'pos_order_id' => $sale['order'],
        'refund_id' => $refundId,
        'outlet_id' => $this->outlet->id,
        'business_date' => '2026-12-11',
        'refunded_at' => $stored->document['refunds'][0]['refunded_at'],
        'lines' => [['line_id' => $sale['line'], 'qty' => 1, 'amount' => 1251]],
        'refund_total' => 1251,
        'net' => 1180,
        'payments' => [['method' => 'card', 'amount' => 1251]],
    ]]);

    $again = outletPage(cursor: $first['cursor']);
    [$order] = $again['orders'];
    expect(array_column($again['orders'], 'pos_order_id'))->toBe([$sale['order']])
        ->and($order['order_version'])->toBeGreaterThan($first['orders'][0]['order_version'])
        ->and($order['business_date'])->toBe('2026-12-10')
        ->and($order['totals'])->toBe($first['orders'][0]['totals'])
        ->and(outletPage('refunds', $refunds['cursor'])['refunds'])->toBe([]);
});

test('a payment paid back after the sale is no refund here: the order is served again, holding less', function () {
    $sale = pipelineSale(1, 3, more: [1000]);
    sentAccepted($sale['commands']);
    $first = outletPage();

    sentAccepted([envelope($sale['next'], 'PaymentRefunded', ['order_id' => $sale['order'], 'refund_id' => (string) Str::uuid7(), 'payment_id' => $sale['payments'][1], 'tender' => 'card', 'amount' => 1000, 'rounding' => 0, 'reason' => 'Paid in error'], $this->farid->id)]);

    [$order] = outletPage(cursor: $first['cursor'])['orders'];
    expect(array_column($first['orders'][0]['payments'], 'amount'))->toBe([3752, 1000])
        ->and(array_column($order['payments'], 'amount'))->toBe([3752])
        ->and($order['totals']['collected'])->toBe(3752)
        ->and(outletPage('refunds')['refunds'])->toBe([]);
});

test('a payment\'s provider is served as its name as sold, not its code (B4b)', function () {
    $orderId = (string) Str::uuid7();
    $bill = takeawayBill(1180);

    sentAccepted([
        ...openWith(1, $orderId, [soldLine($this->wedges)]),
        paymentTaken(3, $orderId, 'card', $bill['total'], more: ['provider' => 'visa', 'provider_name' => 'Visa', 'approval_code' => '482913']),
        envelope(4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ]);

    expect(outletPage()['orders'][0]['payments'])->toBe([['method' => 'card', 'provider' => 'Visa', 'amount' => 1251]]);
});

test('a member linked after the sale serves it again, with nothing of the member in it', function () {
    $captured = pipelineSale(1, number: 1);
    array_splice($captured['commands'], 2, 0, [memberCaptured(3, $captured['order'], '+60123456789', firstName: 'Aina', email: 'aina@example.com')]);
    $captured['commands'] = array_map(fn (array $command, int $index) => ['sequence' => $index + 1] + $command, $captured['commands'], array_keys($captured['commands']));
    $sale = pipelineSale(6, number: 2);
    sentAccepted([...$captured['commands'], ...$sale['commands']]);
    $first = outletPage();

    sentAccepted([memberLinked($sale['next'], $sale['order'])]);
    $response = pipelineGet('outlets/'.$this->outlet->id.'/orders')->assertOk();
    $again = outletPage(cursor: $first['cursor']);

    expect(array_column($again['orders'], 'pos_order_id'))->toBe([$sale['order']])
        ->and($again['orders'][0]['order_version'])->toBeGreaterThan($first['orders'][1]['order_version'])
        ->and($response->getContent())->not->toContain(FakeCdp::MEMBER_ID)
        ->not->toContain('60123456789')
        ->not->toContain('Aina')
        ->not->toContain('aina@example.com')
        ->not->toContain($this->aisyah->id)
        ->not->toContain('"member');
});

test('a merged-away order is never served; the order it went to is, once sold, with both tables\' lines', function () {
    $counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [, $token2] = pairedDevice($counter2, ['name' => 'Counter 2 tablet']);
    [$t3, $t4] = [floorTable($this->outlet, 'T3'), floorTable($this->outlet, 'T4')];
    [$t3Order, $t4Order] = [(string) Str::uuid7(), (string) Str::uuid7()];
    [$wedges, $aglio] = [soldLine($this->wedges), soldLine($this->aglio)];
    sentAccepted(dineInWith(1, $t3Order, $t3->id, [$wedges], number: 1));
    sentAccepted(dineInWith(1, $t4Order, $t4->id, [$aglio], guests: 2, number: 1), $token2);
    $bill = dineInBill(3650);

    sentAccepted([envelope(3, 'OrdersMerged', ['order_id' => $t4Order, 'source_order_id' => $t3Order, 'bill' => $bill])]);
    expect(outletPage()['orders'])->toBe([]);

    sentAccepted([
        paymentTaken(4, $t4Order, 'card', $bill['total']),
        envelope(5, 'OrderCompleted', ['order_id' => $t4Order, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ]);

    [$order] = outletPage()['orders'];
    expect(outletPage()['orders'])->toHaveCount(1)
        ->and($order['pos_order_id'])->toBe($t4Order)
        ->and(array_column($order['lines'], 'line_id'))->toBe([$aglio['line_id'], $wedges['line_id']])
        ->and($order['totals']['collected'])->toBe($bill['total']);
});

test('limit pages through every order once, and an empty page keeps the cursor', function () {
    $sales = [pipelineSale(1, number: 1), pipelineSale(5, number: 2), pipelineSale(9, number: 3)];
    sentAccepted(array_merge(...array_column($sales, 'commands')));

    $read = [];
    $cursor = null;
    $pages = 0;
    do {
        $page = outletPage(cursor: $cursor, limit: 1);
        array_push($read, ...array_column($page['orders'], 'pos_order_id'));
        $cursor = $page['cursor'];
        $pages++;
    } while ($page['has_more']);

    expect($read)->toBe(array_column($sales, 'order'))
        ->and($pages)->toBe(3)
        ->and(outletPage(cursor: $cursor))->toBe(['orders' => [], 'cursor' => $cursor, 'has_more' => false])
        ->and(outletPage(cursor: $cursor, limit: 500)['orders'])->toBe([]);
});

test('an outlet with nothing to read answers its start, which reads it from the beginning', function () {
    $empty = outletPage();
    sentAccepted(pipelineSale(1)['commands']);

    expect($empty['orders'])->toBe([])
        ->and(outletPage(cursor: $empty['cursor'])['orders'])->toHaveCount(1)
        ->and(outletPage('refunds')['refunds'])->toBe([]);
});

test('a cursor not given by this read is invalid_cursor', function (Closure $cursor, string $resource) {
    assertProblem(pipelineGet('outlets/'.$this->outlet->id.'/'.$resource, query: ['cursor' => $cursor()]), 422, 'invalid_cursor');
})->with([
    'garbage' => [fn () => 'not-a-cursor', 'orders'],
    'a refunds cursor on orders' => [fn () => PipelineCursor::afterChange('refunds', test()->outlet->id, 0)->encode(), 'orders'],
    'an orders cursor on refunds' => [fn () => PipelineCursor::afterChange('orders', test()->outlet->id, 0)->encode(), 'refunds'],
    'another outlet\'s' => [fn () => PipelineCursor::afterChange('orders', outlet(attributes: ['code' => 'SNW', 'name' => 'Sunway Pyramid'])->id, 0)->encode(), 'orders'],
    'a list\'s' => [fn () => PipelineCursor::afterId('items', test()->wedges->id)->encode(), 'orders'],
    'a negative change' => [fn () => rtrim(strtr(base64_encode('v1:orders:'.test()->outlet->id.':-1'), '+/', '-_'), '='), 'orders'],
]);

test('a list cursor not given by that list is invalid_cursor', function () {
    assertProblem(pipelineGet('items', query: ['cursor' => PipelineCursor::afterId('categories', $this->wedges->category_id)->encode()]), 422, 'invalid_cursor');
    assertProblem(pipelineGet('outlets', query: ['cursor' => PipelineCursor::afterId('outlets', 'NOT-A-UUID')->encode()]), 422, 'invalid_cursor');
});

test('a cursor past the outlet\'s last change is cursor_ahead, as after a restore', function () {
    sentAccepted(pipelineSale(1)['commands']);
    $head = app(ChangeFeed::class)->head($this->outlet->id);

    outletPage(cursor: PipelineCursor::afterChange('orders', $this->outlet->id, $head)->encode());
    assertProblem(pipelineGet('outlets/'.$this->outlet->id.'/orders', query: ['cursor' => PipelineCursor::afterChange('orders', $this->outlet->id, $head + 1)->encode()]), 409, 'cursor_ahead');
    assertProblem(pipelineGet('outlets/'.$this->outlet->id.'/refunds', query: ['cursor' => PipelineCursor::afterChange('refunds', $this->outlet->id, $head + 1)->encode()]), 409, 'cursor_ahead');
});

test('a limit outside 1 to 500 is validation_failed', function (string $limit) {
    assertProblem(pipelineGet('outlets/'.$this->outlet->id.'/orders', query: ['limit' => $limit]), 422, 'validation_failed');
    assertProblem(pipelineGet('items', query: ['limit' => $limit]), 422, 'validation_failed');
})->with(['0', '501', 'ten']);

test('another Tenant\'s outlet, or none, is not_found', function (Closure $outletId, string $resource) {
    assertProblem(pipelineGet('outlets/'.$outletId().'/'.$resource), 404, 'not_found');
})->with([
    'Space Burger\'s orders' => [fn () => outlet(2, ['code' => 'SB1', 'name' => 'Space Burger KLCC'])->id, 'orders'],
    'Space Burger\'s refunds' => [fn () => outlet(2, ['code' => 'SB1', 'name' => 'Space Burger KLCC'])->id, 'refunds'],
    'no outlet' => [fn () => (string) Str::uuid7(), 'orders'],
]);

test('another Tenant reads only its own outlets and menu', function () {
    sentAccepted(pipelineSale(1)['commands']);
    $spaceBurger = outlet(2, ['code' => 'SB1', 'name' => 'Space Burger KLCC']);

    expect(array_column(pipelinePage('outlets', 'outlets', tenantId: 2)['outlets'], 'outlet_id'))->toBe([$spaceBurger->id])
        ->and(pipelinePage('categories', 'categories', tenantId: 2)['categories'])->toBe([])
        ->and(pipelinePage('items', 'items', tenantId: 2)['items'])->toBe([])
        ->and(pipelinePage('orders', 'outlets/'.$spaceBurger->id.'/orders', tenantId: 2)['orders'])->toBe([]);
});

test('outlets, categories and items are listed whole, active or not, paged by ID', function () {
    $sunway = outlet(attributes: ['code' => 'SNW', 'name' => 'Sunway Pyramid', 'active' => false]);
    CurrentTenant::run(3, fn () => $this->aglio->forceFill(['active' => false])->save());

    $outlets = collect(pipelinePage('outlets', 'outlets')['outlets'])->keyBy('code');
    expect($outlets->keys()->all())->toBe(collect(['MVM' => $this->outlet->id, 'SNW' => $sunway->id])->sort()->keys()->all())
        ->and($outlets['MVM'])->toBe([
            'outlet_id' => $this->outlet->id,
            'code' => 'MVM',
            'name' => 'Mid Valley Megamall',
            'address' => null,
            'city' => null,
            'state' => null,
            'postcode' => null,
            'country' => null,
            'phone' => null,
            'timezone' => 'Asia/Kuala_Lumpur',
            'opened_on' => '2026-12-10',
            'closed_on' => null,
            'active' => true,
        ])
        ->and([$outlets['SNW']['opened_on'], $outlets['SNW']['active']])->toBe([null, false]);

    $items = [];
    $cursor = null;
    do {
        $page = pipelinePage('items', 'items', array_filter(['cursor' => $cursor, 'limit' => 1]));
        array_push($items, ...$page['items']);
        $cursor = $page['cursor'];
    } while ($page['has_more']);
    $byCode = collect($items)->keyBy('code');

    expect(array_column($items, 'item_id'))->toBe(collect([$this->wedges->id, $this->aglio->id])->sort()->values()->all())
        ->and($byCode['SID-003'])->toMatchArray(['name' => 'Cheesy Potato Wedges', 'category_id' => $this->wedges->category_id, 'price' => 1180, 'combo' => false, 'active' => true])
        ->and($byCode['PAS-001']['active'])->toBeFalse()
        ->and(array_column(pipelinePage('categories', 'categories')['categories'], 'code'))->toEqualCanonicalizing(['SIDES', 'PASTA'])
        ->and(pipelinePage('items', 'items', ['cursor' => $cursor]))->toBe(['items' => [], 'cursor' => $cursor, 'has_more' => false]);
});

test('only the data pipeline\'s token opens the API', function (Closure $headers) {
    assertProblem(pipelineGet('outlets', headers: $headers()), 401, 'invalid_token');
})->with([
    'no token' => [fn () => ['Genie-Tenant-Id' => '3']],
    'the Back Office\'s' => [fn () => ['Authorization' => 'Bearer '.pipelineToken('backoffice'), 'Genie-Tenant-Id' => '3']],
    'for another audience' => [fn () => ['Authorization' => 'Bearer '.pipelineToken(audience: 'cdp-api'), 'Genie-Tenant-Id' => '3']],
]);

test('the data pipeline\'s token does not open the admin API', function () {
    assertProblem(adminGet('tenant', ['Authorization' => 'Bearer '.pipelineToken(), 'Genie-Tenant-Id' => '3']), 401, 'invalid_token');
});

test('a request names a Tenant with the POS', function () {
    assertProblem(pipelineGet('outlets', headers: ['Authorization' => 'Bearer '.pipelineToken()]), 400, 'invalid_request');
    assertProblem(pipelineGet('outlets', 4), 403, 'pos_not_entitled');
});

test('the rate limit counts per Tenant', function () {
    config(['pos.pipeline_api.requests_per_minute' => 1]);

    pipelineGet('outlets')->assertOk();
    assertProblem(pipelineGet('outlets'), 429, 'too_many_requests')->assertHeader('Retry-After');
    pipelineGet('outlets', 2)->assertOk();
});

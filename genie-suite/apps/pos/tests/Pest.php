<?php

use App\Catalog\CatalogImport;
use App\Console\PosDemo;
use App\Devices\DeviceToken;
use App\Domain\BusinessDay\BusinessDay;
use App\Domain\BusinessDay\BusinessDayStatus;
use App\Domain\Drawer\DrawerSession;
use App\Domain\Drawer\DrawerStatus;
use App\Domain\Drawer\Movement;
use App\Domain\Drawer\MovementKind;
use App\Domain\Money\Money;
use App\Domain\Split\SplitCalculator;
use App\Domain\Staff\Pin;
use App\Domain\Staff\Role;
use App\Domain\Table\TableShape;
use App\Einvoice\ConsolidateSupplier;
use App\Einvoice\DeliverEinvoices;
use App\Models\Counter;
use App\Models\Device;
use App\Models\EinvoiceOutboxRow;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\TaxInvoice;
use App\Sync\BusinessDayStore;
use App\Sync\DrawerStore;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\RefreshPosDatabase;
use Tests\Support\FakeCdp;
use Tests\Support\FakeMyInvois;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshPosDatabase::class)
    ->in('Feature');

/*
| The admin API (B3a)
*/

/**
 * Let the Back Office call the admin API: Keycloak publishes its signing keys, and holds these Organizations for the
 * Tenant directory. By default Tenant 3, Hungry House, has the POS, and Tenant 2, Space Burger, has only the CDP.
 *
 * @param  list<array<string, mixed>>|null  $organizations  from FakeOrganizations::organization()
 */
function fakeBackOffice(?array $organizations = null): FakeKeycloak
{
    FakeOrganizations::install($organizations ?? [
        FakeOrganizations::organization(3, 'Hungry House', ['dashboard', 'cdp', 'mobile_app', 'pos']),
        FakeOrganizations::organization(2, 'Space Burger', ['cdp']),
    ]);

    // The discovery document and the keys are cached after the first request, so they are queued once per test.
    return FakeKeycloak::install(app())->discovery()->jwks();
}

/**
 * A Back Office service token, as Keycloak issues `backoffice` by the client credentials grant.
 *
 * @param  array<string, mixed>  $overrides  claims to replace; a null value removes the claim
 */
function backOfficeToken(string $audience = 'pos-api', string $client = 'backoffice', array $overrides = []): string
{
    return FakeKeycloak::serviceToken(audience: $audience, client: $client, overrides: $overrides);
}

/**
 * The headers of a Back Office request for the Tenant.
 *
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function adminHeaders(int $tenantId = 3, array $headers = []): array
{
    return ['Authorization' => 'Bearer '.backOfficeToken(), 'Genie-Tenant-Id' => (string) $tenantId, ...$headers];
}

/**
 * @param  array<string, string>  $headers
 */
function adminGet(string $uri, array $headers): TestResponse
{
    return test()->getJson('/api/admin/v1/'.$uri, $headers);
}

/**
 * A Back Office request to the admin API. A POST gets a new Idempotency-Key unless the headers give one (a null
 * value sends none).
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, string|null>  $headers
 */
function admin(string $method, string $uri, array $data = [], int $tenantId = 3, array $headers = []): TestResponse
{
    if ($method === 'POST') {
        $headers += ['Idempotency-Key' => (string) Str::uuid7()];
    }

    return test()->json($method, '/api/admin/v1/'.$uri, $data, array_filter(adminHeaders($tenantId, $headers), fn (?string $value) => $value !== null));
}

/*
| The terminal API (B3b)
*/

/**
 * A device's request to the terminal API, with its token when given.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, string>  $headers
 */
function terminal(string $method, string $uri, ?string $token, array $data = [], array $headers = []): TestResponse
{
    return test()->json($method, '/api/terminal/v1/'.$uri, $data, $token === null ? $headers : ['Authorization' => 'Bearer '.$token, ...$headers]);
}

/**
 * Pair a device with the code, as a tablet does.
 *
 * @param  array<string, mixed>  $about
 */
function pair(string $code, ?string $idempotencyKey = null, array $about = []): TestResponse
{
    return test()->postJson('/api/terminal/v1/devices/pair', [
        'code' => $code,
        'name' => 'Counter 1 tablet',
        'platform' => 'android',
        'app_version' => '1.0.0',
        ...$about,
    ], ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid7()]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function outlet(int $tenantId = 3, array $attributes = []): Outlet
{
    return CurrentTenant::run($tenantId, fn () => Outlet::query()->forceCreate([
        'code' => 'MVM',
        'name' => 'Mid Valley Megamall',
        ...$attributes,
    ])->refresh());
}

/**
 * @param  array<string, mixed>  $attributes
 */
function counter(Outlet $outlet, array $attributes = []): Counter
{
    return CurrentTenant::run($outlet->tenant_id, fn () => $outlet->counters()->forceCreate([
        'name' => 'Counter 1',
        'number' => 1,
        ...$attributes,
    ])->refresh());
}

/**
 * A staff member of the outlets' Tenant who works at them, with the PIN.
 *
 * @param  Outlet|list<Outlet>  $outlets
 * @param  array<string, mixed>  $attributes
 */
function staffMember(Outlet|array $outlets, array $attributes = [], string $pin = '482915'): Staff
{
    $outlets = is_array($outlets) ? $outlets : [$outlets];

    return CurrentTenant::run($outlets[0]->tenant_id, function () use ($outlets, $attributes, $pin): Staff {
        $staff = new Staff;
        $staff->forceFill(['code' => 'HH-0142', 'name' => 'Aisyah Rahman', 'short_name' => 'Aisyah R.', 'role' => Role::Cashier, ...$attributes]);
        $staff->setPin(Pin::fromString($pin));
        $staff->save();
        $staff->assignOutlets(array_map(fn (Outlet $outlet) => $outlet->id, $outlets));

        return $staff->refresh();
    });
}

/**
 * A device paired to the counter, and its token.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: Device, 1: string}
 */
function pairedDevice(Counter $counter, array $attributes = []): array
{
    $token = DeviceToken::generate();

    $device = CurrentTenant::run($counter->tenant_id, fn () => Device::query()->forceCreate([
        'outlet_id' => $counter->outlet_id,
        'counter_id' => $counter->id,
        'name' => 'Counter 1 tablet',
        'platform' => 'android',
        'app_version' => '1.0.0',
        'token_hash' => DeviceToken::hash($token),
        'paired_at' => now(),
        ...$attributes,
    ])->refresh());

    return [$device, $token];
}

/**
 * Asserts the response is a problem document with the status and code, and the request ID it was given.
 */
function assertProblem(TestResponse $response, int $status, string $code): TestResponse
{
    return $response->assertStatus($status)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'about:blank',
            'status' => $status,
            'code' => $code,
            'request_id' => $response->headers->get('Genie-Request-Id'),
        ])
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'code', 'request_id']);
}

/*
| The catalogue (B4)
*/

/**
 * The Hungry House catalogue file pos:demo imports (database/seeders/catalogs), decoded.
 *
 * @return array<string, mixed>
 */
function hungryHouse(): array
{
    return PosDemo::catalog(PosDemo::CATALOG);
}

/**
 * Imports a catalogue document into the Tenant, as POST /catalog/import does, and answers what it did.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, array{created: list<string>, updated: list<string>, unchanged: list<string>, missing: list<string>}>
 */
function importCatalog(array $document, int $tenantId = 3): array
{
    return CurrentTenant::run($tenantId, fn () => app(CatalogImport::class)->import($document));
}

/*
| Sync (B5): commands as a device sends them, and the change feed
*/

/** The commands that name their business day (B7), and the drawer's and clock's that do too. */
const DATED_COMMANDS = ['OrderOpened', 'OrderCompleted', 'OrderCancelled', 'OrderVoided', 'OrderRefunded', 'PaymentTaken', 'PaymentRefunded', 'BusinessDayOpened', 'DrawerOpened', 'StaffClockedIn'];

/** Today in Kuala Lumpur, the test outlets' zone: the business day a command is filed under unless it names another. */
function businessToday(): string
{
    return now()->setTimezone('Asia/Kuala_Lumpur')->toDateString();
}

/**
 * A command as a device sends it, by Aisyah unless another staff member is given. A dated command is filed under
 * today's business day unless its payload names one.
 */
function envelope(int $sequence, string $type, array $payload, ?string $staffId = null, ?string $commandId = null, ?array $approval = null): array
{
    return [
        'command_id' => $commandId ?? (string) Str::uuid7(),
        'sequence' => $sequence,
        'type' => $type,
        'occurred_at' => now()->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i:s.vP'),
        'staff_id' => $staffId ?? test()->aisyah->id,
        'approval' => $approval,
        'payload' => in_array($type, DATED_COMMANDS, true) ? [...$payload, 'business_date' => $payload['business_date'] ?? businessToday()] : $payload,
    ];
}

/** A line of the item as sold, at its catalogue price unless another is given. */
function soldLine(Item $item, int $quantity = 1, ?int $price = null, array $options = []): array
{
    return [
        'line_id' => (string) Str::uuid7(),
        'item_id' => $item->id,
        'item_code' => $item->code,
        'category_id' => $item->category_id,
        'name' => $item->name,
        'item_price' => $price ?? $item->price,
        'quantity' => $quantity,
        'options' => $options,
        'note' => '',
        'takeaway' => false,
    ];
}

/** A takeaway bill of the gross: no service charge, 6 % SST half-up. */
function takeawayBill(int $gross): array
{
    $tax = intdiv($gross * 600 + 5000, 10000);

    return ['gross' => $gross, 'discount' => 0, 'net' => $gross, 'service_charge' => 0, 'tax' => $tax, 'total' => $gross + $tax];
}

/** OrderOpened and a LinesAdded of the lines, from the sequence on; with a session, the tablet's practice order, which the server refuses (B15r). */
function openWith(int $sequence, string $orderId, array $lines, int $number = 421, ?array $bill = null, ?string $trainingSessionId = null): array
{
    $gross = array_sum(array_map(fn (array $line) => $line['item_price'] * $line['quantity'], $lines));
    $training = $trainingSessionId === null ? [] : ['training_session_id' => $trainingSessionId];

    return [
        envelope($sequence, 'OrderOpened', ['order_id' => $orderId, 'type' => 'takeaway', 'number' => $number, ...$training]),
        envelope($sequence + 1, 'LinesAdded', ['order_id' => $orderId, 'lines' => $lines, 'bill' => $bill ?? takeawayBill($gross)]),
    ];
}

/*
| Tables and dine-in (B9)
*/

/**
 * A dine-in bill: 10 % service charge on the dine-in part of the gross (`$takeawayGross` of it is takeaway), then
 * 6 % SST on the net and the service charge, each half-up, as BillCalculator works them with the default settings.
 */
function dineInBill(int $gross, int $takeawayGross = 0): array
{
    $serviceCharge = intdiv(($gross - $takeawayGross) * 1000 + 5000, 10000);
    $tax = intdiv(($gross + $serviceCharge) * 600 + 5000, 10000);

    return ['gross' => $gross, 'discount' => 0, 'net' => $gross, 'service_charge' => $serviceCharge, 'tax' => $tax, 'total' => $gross + $serviceCharge + $tax];
}

/**
 * OrderOpened at the table with its guests and a LinesAdded of the lines, from the sequence on; with a session, the
 * tablet's practice order, which the server refuses (B15r).
 */
function dineInWith(int $sequence, string $orderId, string $tableId, array $lines, int $guests = 4, ?array $bill = null, int $number = 421, ?string $trainingSessionId = null): array
{
    $gross = array_sum(array_map(fn (array $line) => $line['item_price'] * $line['quantity'], $lines));
    $training = $trainingSessionId === null ? [] : ['training_session_id' => $trainingSessionId];

    return [
        envelope($sequence, 'OrderOpened', ['order_id' => $orderId, 'type' => 'dine_in', 'number' => $number, 'table_id' => $tableId, 'guests' => $guests, ...$training]),
        envelope($sequence + 1, 'LinesAdded', ['order_id' => $orderId, 'lines' => $lines, 'bill' => $bill ?? dineInBill($gross)]),
    ];
}

/** A table on the outlet's floor, in its first area (Main Hall, made when it has none). */
function floorTable(Outlet $outlet, string $name = 'T3', int $seats = 4, array $attributes = []): Table
{
    return CurrentTenant::run($outlet->tenant_id, function () use ($outlet, $name, $seats, $attributes): Table {
        $area = $outlet->areas()->orderBy('sort')->first() ?? $outlet->areas()->forceCreate(['name' => 'Main Hall']);
        $count = $outlet->tables()->count();

        return $outlet->tables()->forceCreate([
            'area_id' => $area->id,
            'name' => $name,
            'seats' => $seats,
            'shape' => TableShape::forSeats($seats),
            'x' => 48 + 192 * ($count % 6),
            'y' => 48 + 216 * intdiv($count, 6),
            'sort' => $count,
            ...$attributes,
        ])->refresh();
    });
}

/*
| The kitchen (B12a)
*/

/** RoundSent: the order's lines to the kitchen as a new round (its ID made here unless given). */
function roundSent(int $sequence, string $orderId, array $lineIds, ?string $roundId = null): array
{
    return envelope($sequence, 'RoundSent', ['order_id' => $orderId, 'round_id' => $roundId ?? (string) Str::uuid7(), 'line_ids' => $lineIds]);
}

/** RoundStatusSet: a round moved on the Queue (`preparing`, `ready`, `collected`). */
function roundStatusSet(int $sequence, string $orderId, string $roundId, string $status): array
{
    return envelope($sequence, 'RoundStatusSet', ['order_id' => $orderId, 'round_id' => $roundId, 'status' => $status]);
}

/** A new receipt token, as a device makes one: 128 random bits as 32 lowercase hex characters. */
function receiptToken(): string
{
    return bin2hex(random_bytes(16));
}

/** PaymentTaken: cash with its 5-sen rounding and the cash received, or another tender exactly. */
function paymentTaken(int $sequence, string $orderId, string $tender, int $amount, int $rounding = 0, ?int $received = null, array $more = []): array
{
    return envelope($sequence, 'PaymentTaken', [
        'order_id' => $orderId,
        'payment_id' => (string) Str::uuid7(),
        'tender' => $tender,
        'amount' => $amount,
        'rounding' => $rounding,
        'received' => $received,
        'offline' => false,
        'reason' => null,
        'provider' => null,
        'approval_code' => null,
        'trace_number' => null,
        'reference' => null,
        'part_id' => null,
        'receipt_token' => null,
        ...$more,
    ]);
}

/*
| Split bills (B10)
*/

/**
 * SplitSet of the parts (`equalParts`, or checks with their lines and bill), by Aisyah.
 *
 * @param  list<array{part_id: string, amount: int, lines: list<array<string, mixed>>, bill: array<string, int>|null}>  $parts
 */
function splitSet(int $sequence, string $orderId, string $mode, array $parts, ?string $splitId = null): array
{
    return envelope($sequence, 'SplitSet', [
        'order_id' => $orderId,
        'split_id' => $splitId ?? (string) Str::uuid7(),
        'mode' => $mode,
        'parts' => $parts,
    ]);
}

/**
 * The total split equally into the parts, as SplitCalculator::equally works it (the last takes the sen left), each
 * with a new part ID.
 *
 * @return list<array{part_id: string, amount: int, lines: list<never>, bill: null}>
 */
function equalParts(int $total, int $count): array
{
    return array_map(fn (Money $amount) => [
        'part_id' => (string) Str::uuid7(),
        'amount' => $amount->sen,
        'lines' => [],
        'bill' => null,
    ], SplitCalculator::equally(Money::sen($total), $count));
}

/** ReceiptRequested: the order's own receipt, or with `$paymentId` that payment's. */
function receiptRequested(int $sequence, string $orderId, string $kind, ?string $paymentId = null, ?string $email = null): array
{
    return envelope($sequence, 'ReceiptRequested', ['order_id' => $orderId, 'kind' => $kind, 'email' => $email, 'payment_id' => $paymentId]);
}

/** MemberLinked: the CDP's member on the order. */
function memberLinked(int $sequence, string $orderId, string $memberId = FakeCdp::MEMBER_ID): array
{
    return envelope($sequence, 'MemberLinked', ['order_id' => $orderId, 'member_id' => $memberId]);
}

/** MemberCaptured: the customer's number and consent taken on the order, the CDP out of reach. */
function memberCaptured(int $sequence, string $orderId, string $phone = '+60123456789', array $consent = ['sms' => true, 'email' => true, 'whatsapp' => true], ?string $firstName = 'Aina', ?string $email = null): array
{
    return envelope($sequence, 'MemberCaptured', ['order_id' => $orderId, 'phone' => $phone, 'first_name' => $firstName, 'email' => $email, 'consent' => $consent]);
}

/*
| Tax invoices (B14a)
*/

/**
 * Hungry House's supplier, e-invoicing on, which the outlets sell as.
 *
 * @param  Outlet|list<Outlet>  $outlets
 * @param  array<string, mixed>  $attributes
 */
function supplier(Outlet|array $outlets, array $attributes = []): Supplier
{
    $outlets = is_array($outlets) ? $outlets : [$outlets];
    $tenantId = $attributes['tenant_id'] ?? ($outlets === [] ? 3 : $outlets[0]->tenant_id);
    unset($attributes['tenant_id']);

    return CurrentTenant::run($tenantId, function () use ($outlets, $attributes): Supplier {
        $supplier = Supplier::query()->forceCreate([
            'name' => 'Hungry House Sdn. Bhd.',
            'tin' => 'C21638015020',
            'id_type' => 'BRN',
            'id_value' => '201901234567',
            'sst_no' => 'W10-1808-32000123',
            'tourism_tax_no' => null,
            'msic_code' => '56101',
            'business_activity' => 'Restaurants',
            'address' => ['line1' => 'Lot F-123, First Floor', 'line2' => 'Mid Valley Megamall', 'line3' => null, 'postcode' => '59200', 'city' => 'Kuala Lumpur', 'state_code' => '14', 'country_code' => 'MYS'],
            'phone' => '+60322823456',
            'email' => 'accounts@hungryhouse.test',
            'einvoicing' => true,
            'einvoicing_from' => '2026-01-01',
            ...$attributes,
        ]);
        foreach ($outlets as $outlet) {
            $outlet->forceFill(['supplier_id' => $supplier->id])->save();
        }

        return $supplier->refresh();
    });
}

/**
 * A company buying, as the till takes it for `TaxInvoiceRequested`.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function buyer(array $overrides = []): array
{
    return [
        'name' => 'Syarikat Maju Jaya Sdn. Bhd.',
        'tin' => 'C2584563200',
        'id_type' => 'BRN',
        'id_value' => '201801012345',
        'sst_no' => null,
        'email' => 'finance@majujaya.test',
        'phone' => '+60123456789',
        'address' => ['line1' => 'No. 8, Jalan Bukit Bintang', 'line2' => null, 'line3' => null, 'postcode' => '55100', 'city' => 'Kuala Lumpur', 'state_code' => '14', 'country_code' => 'MYS'],
        ...$overrides,
    ];
}

/** TaxInvoiceRequested: the buyer's full tax invoice for the order, by Aisyah unless another is given. */
function taxInvoiceRequested(int $sequence, string $orderId, ?array $buyer = null, ?string $invoiceId = null, ?array $approval = null, ?string $staffId = null): array
{
    return envelope($sequence, 'TaxInvoiceRequested', ['order_id' => $orderId, 'tax_invoice_id' => $invoiceId ?? (string) Str::uuid7(), 'buyer' => $buyer ?? buyer()], $staffId, approval: $approval);
}

/** LHDN's MyInvois faked (Tests\Support\FakeMyInvois), no request reaching anything else. */
function fakeMyInvois(): FakeMyInvois
{
    Http::preventStrayRequests();

    return FakeMyInvois::install();
}

/*
| Taking e-invoices to LHDN (B14a) and the supplier's own books (B14c). These read the test's `wedges` (an Item),
| `device`, `token` and `farid` (an outlet manager); deliverEinvoices and consolidate its `supplier`. Each sends from
| the device's next sequence (nextSequence).
*/

/**
 * Sells `$quantity` wedges by card with a manager's tax invoice request, from the device's next sequence on.
 *
 * @return array{order: string, line: string, payment: string, invoice: string}
 */
function invoicedSale(int $quantity = 2, ?array $buyer = null): array
{
    $orderId = (string) Str::uuid7();
    $invoiceId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity);
    $bill = takeawayBill(1180 * $quantity);
    $sequence = nextSequence();
    $payment = paymentTaken($sequence + 3, $orderId, 'card', $bill['total']);
    sendCommands(test()->token, [
        ...openWith($sequence, $orderId, [$line], 400 + $sequence),
        taxInvoiceRequested($sequence + 2, $orderId, $buyer, $invoiceId, staffId: test()->farid->id),
        $payment,
        envelope($sequence + 4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 5, 'accepted'));

    return ['order' => $orderId, 'line' => $line['line_id'], 'payment' => $payment['payload']['payment_id'], 'invoice' => $invoiceId];
}

function refundWedge(array $sale): void
{
    sendCommands(test()->token, [envelope(nextSequence(), 'OrderRefunded', [
        'order_id' => $sale['order'],
        'refund_id' => (string) Str::uuid7(),
        'lines' => [['line_id' => $sale['line'], 'quantity' => 1]],
        'bill' => takeawayBill(1180),
        'payments' => [['payment_id' => $sale['payment'], 'tender' => 'card', 'amount' => takeawayBill(1180)['total'], 'rounding' => 0]],
        'reason' => 'Order prepared wrongly',
        'business_date' => null,
    ], test()->farid->id)])->assertOk()->assertJsonPath('results.0.status', 'accepted');
}

function invoice(string $id): TaxInvoice
{
    return TaxInvoice::query()->withoutGlobalScopes()->findOrFail($id);
}

/** @return list<EinvoiceOutboxRow> */
function einvoiceRows(?string $invoiceId = null): array
{
    return EinvoiceOutboxRow::query()->withoutGlobalScopes()
        ->when($invoiceId !== null, fn ($query) => $query->where('tax_invoice_id', $invoiceId))
        ->orderBy('id')->get()->all();
}

function deliverEinvoices(): void
{
    DeliverEinvoices::dispatchSync(test()->supplier->id);
}

/**
 * A takeaway of `$quantity` wedges (at `$price` each, the catalogue's unless given) sold by card and completed under
 * receipt `$number`, on the business day of `$date` at the device's outlet: travelled to (noon, Malaysia) unless today
 * already is that day, and the day opened unless it is; `$late`, sent now instead, filed under that day, as by a tablet
 * offline since. With a buyer, a manager's tax invoice request before the payment. The device (the test's `device` and
 * `token` unless given) sends from its next sequence.
 *
 * @return array{order: string, line: string, payment: string, invoice: string|null, total: int}
 */
function saleOn(string $date, int $number, int $quantity = 1, ?int $price = null, ?array $buyer = null, ?Device $device = null, ?string $token = null, bool $late = false): array
{
    $device ??= test()->device;
    $token ??= test()->token;
    if (! $late && businessToday() !== $date) {
        test()->travelTo(CarbonImmutable::parse("{$date} 12:00:00", 'Asia/Kuala_Lumpur'));
    }
    $outlet = Outlet::query()->withoutGlobalScopes()->findOrFail(Counter::query()->withoutGlobalScopes()->whereKey($device->counter_id)->value('outlet_id'));
    if (! $late && ! DB::table('business_days')->where('outlet_id', $outlet->id)->where('business_date', $date)->exists()) {
        openBusinessDay($outlet, test()->farid, $date);
    }
    $sequence = nextSequence($device);
    $orderId = (string) Str::uuid7();
    $line = soldLine(test()->wedges, $quantity, $price);
    $bill = takeawayBill(($price ?? test()->wedges->price) * $quantity);
    $invoiceId = $buyer === null ? null : (string) Str::uuid7();
    $commands = openWith($sequence, $orderId, [$line], $number);
    if ($buyer !== null) {
        $commands[] = taxInvoiceRequested($sequence + count($commands), $orderId, $buyer, $invoiceId, staffId: test()->farid->id);
    }
    $commands[] = $payment = paymentTaken($sequence + count($commands), $orderId, 'card', $bill['total']);
    $commands[] = envelope($sequence + count($commands), 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]);
    $commands = array_map(fn (array $command) => in_array($command['type'], DATED_COMMANDS, true) ? [...$command, 'payload' => [...$command['payload'], 'business_date' => $date]] : $command, $commands);
    sendCommands($token, $commands)->assertOk()->assertJsonPath('results.*.status', array_fill(0, count($commands), 'accepted'));

    return ['order' => $orderId, 'line' => $line['line_id'], 'payment' => $payment['payload']['payment_id'], 'invoice' => $invoiceId, 'total' => $bill['total']];
}

/** The device's next sequence number: one past the last the server took (the test's `device` unless given). */
function nextSequence(?Device $device = null): int
{
    return (int) Device::query()->withoutGlobalScopes()->whereKey(($device ?? test()->device)->id)->value('last_sequence') + 1;
}

/** Closes the device's outlet's business day of the date, as the close screen does. */
function closeBusinessDay(string $token, string $date, string $staffId, array $more = [], ?string $idempotencyKey = null): TestResponse
{
    return terminal('POST', "business-days/{$date}/close", $token, ['staff_id' => $staffId, ...$more], ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid7()]);
}

/** The supplier's hourly run of its books (B14c), now: the test's supplier unless another is given. */
function consolidate(?string $supplierId = null, ?string $month = null, bool $force = false): void
{
    ConsolidateSupplier::dispatchSync($supplierId ?? test()->supplier->id, $month, $force);
}

/** The CDP's POS API faked (Tests\Support\FakeCdp), no request reaching anything else. */
function fakeCdp(): FakeCdp
{
    Http::preventStrayRequests();

    return FakeCdp::install();
}

/**
 * The outlet's business day, open since the morning: as if a device had opened it before the test (no feed change).
 */
function openBusinessDay(Outlet $outlet, Staff $by, ?string $date = null): BusinessDay
{
    $date ??= businessToday();
    $day = new BusinessDay(
        id: BusinessDay::idFor($outlet->id, $date),
        outletId: $outlet->id,
        businessDate: $date,
        status: BusinessDayStatus::Open,
        openedBy: $by->id,
        openedAt: now()->subHours(2)->toDateTimeImmutable(),
        closedBy: null,
        closedAt: null,
        flags: [],
        changedAt: now()->subHours(2)->toDateTimeImmutable(),
        revision: 1,
    );
    CurrentTenant::run($outlet->tenant_id, fn () => app(BusinessDayStore::class)->save($day, $outlet->tenant_id));

    return $day;
}

/**
 * The device's counter's cash drawer, open with the float: as if the device had opened it before the test (no feed
 * change). Its ID.
 */
function openCashDrawer(Device $device, Staff $by, int $float = 20000, ?string $date = null): string
{
    $at = now()->subHours(2)->toDateTimeImmutable();
    $drawer = new DrawerSession(
        id: (string) Str::uuid7(),
        outletId: $device->outlet_id,
        counterId: $device->counter_id,
        deviceId: $device->id,
        businessDate: $date ?? businessToday(),
        status: DrawerStatus::Open,
        openingFloat: Money::sen($float),
        floatsAdded: Money::zero(),
        cashSales: Money::zero(),
        cashRefunds: Money::zero(),
        pickups: Money::zero(),
        counted: null,
        variance: null,
        varianceReason: null,
        movements: [new Movement((string) Str::uuid7(), MovementKind::OpeningFloat, Money::sen($float), null, $by->id, null, $at)],
        flags: [],
        openedBy: $by->id,
        openedAt: $at,
        countedBy: null,
        countedAt: null,
        changedAt: $at,
        revision: 1,
    );
    CurrentTenant::run($device->tenant_id, fn () => app(DrawerStore::class)->save($drawer, null, $device->tenant_id, 0));

    return $drawer->id;
}

/*
| Training mode (B15)
*/

/**
 * TrainingStarted of a new session (or the one given), by Aisyah unless the envelope is changed: with a manager's
 * approval when given (`['staff_id' => ..., 'permission' => 'start_training_mode']`).
 */
function trainingStarted(int $sequence, ?string $sessionId = null, ?array $approval = null): array
{
    return envelope($sequence, 'TrainingStarted', ['training_session_id' => $sessionId ?? (string) Str::uuid7()], approval: $approval);
}

function trainingEnded(int $sequence, string $sessionId): array
{
    return envelope($sequence, 'TrainingEnded', ['training_session_id' => $sessionId]);
}

function sendCommands(string $token, array $commands): TestResponse
{
    return terminal('POST', 'sync/commands', $token, ['commands' => $commands]);
}

function readChanges(string $token, ?string $cursor = null, ?int $limit = null): TestResponse
{
    return terminal('GET', 'sync/changes?'.http_build_query(array_filter(['cursor' => $cursor, 'limit' => $limit])), $token);
}

/** @return list<string> */
function statuses(TestResponse $response): array
{
    return $response->json('results.*.status');
}

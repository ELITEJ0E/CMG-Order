<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\Feature\Concerns\SignsMemberTokens;
use Tests\TestCase;

class OrderReportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    /** What the CDP answers to /events; a test may change it. */
    private string $eventStatus = 'accepted';

    /** The menu items' IDs, by name. */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cdp.url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
            'orders.dummy_payment' => true,
        ]);

        $business = Business::query()->forceCreate([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Hungry House',
            'slug' => 'hungry-house',
            'tenant_id' => 3,
        ]);
        foreach (['OUT-1', 'OUT-12'] as $id) {
            $this->store($business, $id);
        }
        $this->items = $this->menu($business);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/.well-known/jwks.json' => fn () => $this->jwks(),
            self::CDP.'/api/v1/consumer/events' => fn () => Http::response(['results' => [array_filter([
                'index' => 0, 'event_id' => 'e', 'status' => $this->eventStatus, 'code' => $this->eventStatus === 'rejected' ? 'schema_invalid' : null,
            ], static fn ($v) => $v !== null)]], 202),
        ]);
    }

    /** @return array<string, mixed> */
    private function order(array $overrides = []): array
    {
        return $overrides + [
            'order_id' => self::ORDER,
            'store' => 'OUT-12',
            'service_type' => 'dine_in',
            'payment' => 'tng_ewallet',
            'lines' => [
                ['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 2, 'price' => 12.5],
                ['item_id' => $this->items['Teh Tarik'], 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2],
            ],
            'charges' => [['label' => 'SST', 'amount' => 1.75], ['label' => 'Service Charge', 'amount' => 2.92]],
        ];
    }

    /** @return array<string, mixed> */
    private function reported(): array
    {
        $sent = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/events'))->values();
        $this->assertCount(1, $sent);

        return $sent[0][0]['events'][0];
    }

    public function test_a_signed_in_customers_order_is_reported_completed_for_their_member(): void
    {
        $this->withToken($this->memberToken())->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()
            ->assertExactJson(['data' => [
                'order_id' => self::ORDER, 'number' => 1, 'status' => 'paid', 'member' => true, 'paid' => true, 'reported' => true,
                'totals' => ['subtotal' => 2920, 'points_discount' => 0, 'service_charge' => 292, 'tax' => 175, 'total' => 3387],
                'points' => null,
            ]]);

        $event = $this->reported();
        $this->assertSame(['OrderCompleted', 1, '3', 'genie-mini-program'], [$event['event_type'], $event['event_version'], $event['tenant_id'], $event['producer']]);
        $this->assertSame(['member_id' => self::MEMBER], $event['data']['member']);
        $this->assertSame([self::ORDER, 'OUT-12', 'mini_program', 'dine_in', false], [
            $event['data']['pos_order_id'], $event['data']['outlet_id'], $event['data']['channel'], $event['data']['order_type'], $event['data']['captured_offline'],
        ]);
        $this->assertSame([
            ['line_id' => '1', 'item_id' => (string) $this->items['Nasi Lemak'], 'qty' => 2, 'unit_price' => 1250, 'net' => 2500],
            ['line_id' => '2', 'item_id' => (string) $this->items['Teh Tarik'], 'qty' => 1, 'unit_price' => 420, 'net' => 420],
        ], $event['data']['lines']);
        // 29.20 + 2.92 service (10%) + 1.75 SST (6%) = 33.87 paid
        $this->assertSame(['gross' => 2920, 'service_charge' => 292, 'tax' => 175, 'collected' => 3387, 'currency' => 'MYR'], $event['data']['totals']);
        $this->assertSame([['method' => 'ewallet', 'provider' => "Touch 'n Go eWallet", 'amount' => 3387]], $event['data']['payments']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/events')
            && $r->hasHeader('Authorization', 'Bearer svc-token')
            && $r->hasHeader('Genie-Tenant-Id', '3')
            && ! $r->hasHeader('Genie-Device-Id'));
    }

    public function test_the_same_order_placed_again_is_not_reported_again(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())->assertCreated();
        $this->travel(5)->minutes();
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())->assertOk()->assertJsonPath('data.reported', true);

        $this->reported(); // once
    }

    public function test_the_report_is_of_the_stored_order_whatever_the_browser_says_it_costs(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order([
            'lines' => [
                ['item_id' => $this->items['Kopi'], 'title' => 'Kopi', 'qty' => 2, 'price' => 0.01, 'options' => ['Large', 'Extra shot']],
            ],
            'charges' => [],
        ]))->assertCreated();

        $event = $this->reported();
        // Kopi 5.00 + Large 1.50 + Extra shot 2.00 = 8.50, twice
        $this->assertSame([['line_id' => '1', 'item_id' => (string) $this->items['Kopi'], 'qty' => 2, 'unit_price' => 850, 'net' => 1700]], $event['data']['lines']);
        $this->assertSame(['gross' => 1700, 'service_charge' => 170, 'tax' => 102, 'collected' => 1972, 'currency' => 'MYR'], $event['data']['totals']);
    }

    public function test_a_guest_orders_as_a_walk_in(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()->assertJsonPath('data.member', false)->assertJsonPath('data.reported', true);
        $this->assertNull($this->reported()['data']['member']);
    }

    /** @return array<string, array{0: \Closure(self): string}> */
    public static function notThisTenantsMemberToken(): array
    {
        return [
            'not a token' => [fn (self $t) => 'forged'],
            'expired' => [fn (self $t) => $t->memberToken(['iat' => time() - 7200, 'exp' => time() - 3600])],
            'for the mobile app' => [fn (self $t) => $t->memberToken(['aud' => 'genie-mobile-app'])],
            'another Tenant\'s' => [fn (self $t) => $t->memberToken(['tenant_id' => 4])],
            'not signed by the CDP' => [fn (self $t) => $t->memberToken(kid: 'not-the-cdp')],
            'a key forged under the CDP\'s kid' => [fn (self $t) => JWT::encode(['aud' => 'genie-mini-program', 'sub' => self::MEMBER, 'tenant_id' => 3, 'exp' => time() + 60], self::key('not-the-cdp'), 'ES256', 'cdp-1')],
        ];
    }

    #[DataProvider('notThisTenantsMemberToken')]
    public function test_a_token_that_is_not_this_tenants_member_token_orders_as_a_walk_in(\Closure $token): void
    {
        $this->withToken($token($this))->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()->assertJsonPath('data.member', false);
        $this->assertNull($this->reported()['data']['member']);
    }

    public function test_a_token_signed_with_a_newly_rotated_key_is_checked_against_the_keys_fetched_again(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())->assertCreated(); // keys not fetched for a guest
        $this->withToken($this->memberToken())->postJson('/api/v1/businesses/hungry-house/orders', $this->order(['order_id' => '6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d']))
            ->assertJsonPath('data.member', true); // the keys are now kept

        $this->published = ['cdp-2', 'cdp-1'];
        $this->withToken($this->memberToken(kid: 'cdp-2'))->postJson('/api/v1/businesses/hungry-house/orders', $this->order(['order_id' => '7b2c3d4e-5f6a-4b7c-9d8e-0f1a2b3c4d5e']))
            ->assertJsonPath('data.member', true);
    }

    public function test_an_order_with_nothing_to_pay_is_reported_with_no_payment(): void
    {
        config(['orders.dummy_payment' => false]);

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order([
            'payment' => 'none',
            'lines' => [['item_id' => $this->items['Air Kosong'], 'title' => 'Air Kosong', 'qty' => 1, 'price' => 0]],
            'charges' => [],
        ]))->assertCreated()->assertJsonPath('data.paid', true)->assertJsonPath('data.reported', true);

        $event = $this->reported();
        $this->assertSame(0, $event['data']['totals']['collected']);
        $this->assertSame([], $event['data']['payments']);
    }

    public function test_an_order_paid_at_the_counter_is_not_reported_as_nothing_records_its_payment(): void
    {
        $this->withToken($this->memberToken())->postJson('/api/v1/businesses/hungry-house/orders', $this->order(['payment' => 'pay_at_counter']))
            ->assertCreated()
            ->assertJsonPath('data.member', true)->assertJsonPath('data.paid', false)->assertJsonPath('data.reported', false);

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/events'));
    }

    public function test_without_the_dummy_payment_an_order_paid_online_is_not_paid(): void
    {
        config(['orders.dummy_payment' => false]);

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()->assertJsonPath('data.paid', false)->assertJsonPath('data.reported', false);

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/events'));
    }

    public function test_a_discount_the_browser_sends_takes_nothing_off(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order(['discount' => 33.87]))->assertCreated();

        $this->assertSame(3387, $this->reported()['data']['totals']['collected']);
    }

    public function test_a_line_must_name_an_item_of_this_business(): void
    {
        $other = Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => 'Other', 'slug' => 'other']);
        $theirs = $this->menu($other)['Teh Tarik'];

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order([
            'lines' => [
                ['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 1, 'price' => 12.5],
                ['item_id' => $theirs, 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2],
                ['title' => 'Kopi', 'qty' => 1, 'price' => 3],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['lines.2.item_id']);

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order([
            'lines' => [['item_id' => $theirs, 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['lines.0.item_id']);

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/events'));
    }

    public function test_an_order_the_cdp_refuses_is_still_placed_and_logged(): void
    {
        $this->eventStatus = 'rejected';

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()->assertJsonPath('data.reported', false);
    }

    public function test_a_business_not_on_the_cdp_reports_nothing(): void
    {
        Business::query()->update(['tenant_id' => null]);

        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertCreated()->assertJsonPath('data.reported', false);
        Http::assertNothingSent();
    }

    public function test_an_order_needs_its_id_and_lines(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', ['order_id' => 'nope', 'lines' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['order_id', 'lines']);
    }
}

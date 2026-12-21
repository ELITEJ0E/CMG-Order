<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\Feature\Concerns\SignsMemberTokens;
use Tests\TestCase;

class PointsQuoteTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const URL = '/api/v1/businesses/hungry-house/orders/quote';

    /** The CDP's answer to /loyalty/programme: 200, another status, 'down', 'html' or 'raw' ($raw); a test may change it. */
    private int|string $programme = 200;

    /** The body answered when $programme is 'raw'. */
    private mixed $raw = null;

    /** The programme's `points_to_cash`; a test may change it. */
    private ?array $pointsToCash = ['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100];

    /** The CDP's answer to the Member's standing: 200 or another status; a test may change it. */
    private int $standingStatus = 200;

    /** The Member's points available; a test may change it. */
    private int $available = 2400;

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
            self::CDP.'/api/v1/consumer/loyalty/programme' => fn (Request $r) => match ($this->programme) {
                'down' => (Http::failedConnection())($r),
                'html' => Http::response('<html>Bad gateway</html>', 200, ['Content-Type' => 'text/html']),
                'raw' => Http::response($this->raw),
                // D0's answer: not wrapped in `data`; `points_to_cash` always there, null when not spent here.
                200 => Http::response([
                    'status' => 'active', 'version' => 1, 'earn' => ['points_per_ringgit' => 1, 'channels' => ['pos', 'mini_program', 'app']],
                    'tiers' => [], 'tier_counting' => [], 'points_name' => ['one' => 'point', 'many' => 'points'], 'expiry' => ['months' => 12],
                    'points_to_cash' => $this->pointsToCash,
                ], 200, ['ETag' => '"programme-1"', 'Cache-Control' => 'private']),
                default => Http::response(['code' => $this->programme === 404 ? 'not_found' : 'internal'], $this->programme),
            },
            self::CDP.'/api/v1/consumer/members/*' => fn () => $this->standingStatus === 200
                ? Http::response([
                    'member_id' => self::MEMBER, 'first_name' => 'Aina', 'tier' => null,
                    'points_balance' => $this->available + 100, 'points_held' => 100, 'points_available' => $this->available,
                    'points_expiring' => [], 'points_name' => ['one' => 'Bee', 'many' => 'Bees'], 'next_tier' => null,
                ])
                : Http::response(['code' => $this->standingStatus === 404 ? 'member_not_found' : 'internal'], $this->standingStatus),
        ]);
    }

    /**
     * 2 × Nasi Lemak + Teh Tarik at OUT-12 (SST 6 %, service 10 %): 29.20.
     *
     * @return array<string, mixed>
     */
    private function cart(array $overrides = []): array
    {
        return $overrides + [
            'store' => 'OUT-12',
            'service_type' => 'dine_in',
            'lines' => [
                ['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 2, 'price' => 12.5],
                ['item_id' => $this->items['Teh Tarik'], 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function only(string $item): array
    {
        return $this->cart(['lines' => [['item_id' => $this->items[$item], 'qty' => 1]]]);
    }

    private function quote(array $cart = [], bool $member = true): TestResponse
    {
        $request = $member ? $this->withToken($this->memberToken()) : $this;

        return $request->postJson(self::URL, $cart === [] ? $this->cart() : $cart)->assertOk();
    }

    private function calls(string $path): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), $path))->count();
    }

    /** @return array{totals: array<string, int>, charges: list<array<string, mixed>>} */
    private static function bill(int $discount, int $service, int $sst, int $total, int $subtotal = 2920): array
    {
        return [
            'totals' => ['subtotal' => $subtotal, 'points_discount' => $discount, 'service_charge' => $service, 'tax' => $sst, 'total' => $total],
            'charges' => [['label' => 'SST', 'rate' => 6, 'amount' => $sst], ['label' => 'Service Charge', 'rate' => 10, 'amount' => $service]],
        ];
    }

    public function test_a_guest_gets_the_servers_bill_and_no_points_without_asking_the_cdp(): void
    {
        $this->quote(member: false)->assertExactJson(['data' => self::bill(0, 292, 175, 3387) + ['points' => null]]);

        Http::assertNothingSent();
    }

    public function test_a_member_with_2400_points_is_offered_them_all_before_tax(): void
    {
        $this->quote()->assertExactJson(['data' => self::bill(0, 292, 175, 3387) + ['points' => [
            'available' => 2400,
            'unit' => ['points' => 100, 'value' => 100, 'min_units' => 1],
            // 29.20 − 24.00 = 5.20; service 0.52, SST 0.31 on it.
            'offer' => ['points' => 2400, 'discount' => 2400, 'counter' => false] + self::bill(2400, 52, 31, 603),
            'reason' => null,
        ]]]);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === self::CDP.'/api/v1/consumer/loyalty/programme'
            && $r->hasHeader('Authorization', 'Bearer svc-token')
            && $r->hasHeader('Genie-Tenant-Id', '3'));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === self::CDP.'/api/v1/consumer/members/'.self::MEMBER.'/standing');
    }

    public function test_the_offer_leaves_at_least_the_online_minimum_to_pay(): void
    {
        $this->available = 5000;

        // 29 units would leave 0.20 + 0.02 + 0.01 = 0.23, under RM1.00: 28 units.
        $this->quote()
            ->assertJsonPath('data.points.offer.points', 2800)
            ->assertJsonPath('data.points.offer.discount', 2800)
            ->assertJsonPath('data.points.offer.totals', self::bill(2800, 12, 7, 139)['totals']);
    }

    public function test_points_that_pay_the_whole_order_may_go_with_the_counter(): void
    {
        $this->available = 600;

        $this->quote($this->only('Kopi'))->assertJsonPath('data.points.offer', ['points' => 500, 'discount' => 500, 'counter' => true]
            + self::bill(500, 0, 0, 0, 500));
    }

    public function test_points_pay_at_most_the_tenants_share(): void
    {
        $this->available = 5000;
        $this->pointsToCash['max_share'] = 50;

        $this->quote()
            ->assertJsonPath('data.points.offer.points', 1400)
            ->assertJsonPath('data.points.offer.totals', self::bill(1400, 152, 91, 1763)['totals']);
    }

    public function test_the_units_follow_the_tenants_rate(): void
    {
        $this->available = 2450;
        $this->pointsToCash = ['points_per_unit' => 50, 'unit_value' => 25, 'min_units' => 1, 'max_share' => 100];

        // 49 units of 50 points, 0.25 each: 12.25 off.
        $this->quote()
            ->assertJsonPath('data.points.unit', ['points' => 50, 'value' => 25, 'min_units' => 1])
            ->assertJsonPath('data.points.offer.points', 2450)
            ->assertJsonPath('data.points.offer.discount', 1225);
    }

    public function test_fewer_points_than_the_least_spent_is_no_offer(): void
    {
        $this->available = 300;
        $this->pointsToCash['min_units'] = 5;

        $this->quote()
            ->assertJsonPath('data.points.available', 300)
            ->assertJsonPath('data.points.offer', null)
            ->assertJsonPath('data.points.reason', 'not_enough_points')
            ->assertJsonPath('data.totals.total', 3387);
    }

    public function test_an_order_smaller_than_the_least_spent_is_no_offer(): void
    {
        $this->pointsToCash['min_units'] = 5;

        // Teh Tarik, 4.20: 4 units at most.
        $this->quote($this->only('Teh Tarik'))
            ->assertJsonPath('data.points.offer', null)->assertJsonPath('data.points.reason', 'order_too_small');
    }

    public function test_an_order_that_would_leave_too_little_to_pay_online_is_no_offer(): void
    {
        $this->available = 5000;

        // Teh Tarik, 4.20: 4 units leave 0.20 + charges; 3 units 1.20 + charges.
        $this->quote($this->only('Teh Tarik'))->assertJsonPath('data.points.offer.points', 300);

        config(['orders.min_online_payment' => 500]);
        $this->quote($this->only('Teh Tarik'))
            ->assertJsonPath('data.points.offer', null)->assertJsonPath('data.points.reason', 'order_too_small');
    }

    public function test_an_order_with_nothing_to_pay_is_no_offer(): void
    {
        $this->quote($this->only('Air Kosong'))
            ->assertJsonPath('data.totals.total', 0)
            ->assertJsonPath('data.points.offer', null)
            ->assertJsonPath('data.points.reason', 'nothing_to_pay');
    }

    public function test_without_the_dummy_payment_points_only_pay_the_whole_order(): void
    {
        config(['orders.dummy_payment' => false]);
        $this->available = 5000;

        $this->quote()
            ->assertJsonPath('data.points.offer', null)->assertJsonPath('data.points.reason', 'whole_order_only')
            ->assertJsonPath('data.totals.total', 3387);

        $this->available = 600;
        $this->quote($this->only('Kopi'))
            ->assertJsonPath('data.points.offer.points', 500)
            ->assertJsonPath('data.points.offer.totals.total', 0)
            ->assertJsonPath('data.points.offer.counter', true);

        $this->available = 300;
        $this->quote($this->only('Kopi'))->assertJsonPath('data.points.reason', 'whole_order_only');
    }

    public function test_a_tenant_whose_points_are_not_spent_here_has_no_points(): void
    {
        $this->pointsToCash = null;

        $this->quote()->assertExactJson(['data' => self::bill(0, 292, 175, 3387) + ['points' => null]]);
        $this->assertSame(0, $this->calls('/standing'));
    }

    /** @return array<string, array{int|string}> */
    public static function programmeFailures(): array
    {
        return [
            'the CDP failing' => [500],
            'a CDP without the read' => [404],
            'the CDP unreachable' => ['down'],
            'not JSON' => ['html'],
        ];
    }

    #[DataProvider('programmeFailures')]
    public function test_the_programme_read_failing_is_no_points_kept_a_minute_and_logged(int|string $programme): void
    {
        $this->programme = $programme;
        Log::spy();

        $this->quote()->assertJsonPath('data.points', null)->assertJsonPath('data.totals.total', 3387);
        $this->quote()->assertJsonPath('data.points', null);

        $this->assertSame(1, $this->calls('/loyalty/programme'));
        $this->assertSame(0, $this->calls('/standing'));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'CDP points terms unavailable'
            && $context['tenant'] === '3'
            && $context['status'] === (is_int($programme) ? $programme : ($programme === 'html' ? 200 : null)));

        // A minute later the CDP is asked again.
        $this->programme = 200;
        $this->travel(61)->seconds();
        $this->quote()->assertJsonPath('data.points.offer.points', 2400);
        $this->assertSame(2, $this->calls('/loyalty/programme'));
    }

    /** @return array<string, array{mixed}> */
    public static function malformedTerms(): array
    {
        return [
            'not an object' => ['yes'],
            'a figure missing' => [['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1]],
            'a figure not an integer' => [['points_per_unit' => '100', 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100]],
            'a zero rate' => [['points_per_unit' => 0, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100]],
            'a share over 100' => [['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 150]],
        ];
    }

    #[DataProvider('malformedTerms')]
    public function test_malformed_terms_are_no_points_and_logged(mixed $terms): void
    {
        $this->programme = 'raw';
        $this->raw = ['status' => 'active', 'points_to_cash' => $terms];
        Log::spy();

        $this->quote()->assertJsonPath('data.points', null);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => $message === 'CDP points terms unavailable');
    }

    public function test_an_answer_without_points_to_cash_is_a_failure(): void
    {
        $this->programme = 'raw';
        $this->raw = ['status' => 'active', 'version' => 1];
        Log::spy();

        $this->quote()->assertJsonPath('data.points', null);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => $message === 'CDP points terms unavailable');
    }

    public function test_the_terms_are_read_once_in_five_minutes_per_tenant(): void
    {
        $this->quote()->assertJsonPath('data.points.unit.points', 100);
        $this->pointsToCash['points_per_unit'] = 200;

        $this->travel(299)->seconds();
        $this->quote()->assertJsonPath('data.points.unit.points', 100);
        $this->assertSame(1, $this->calls('/loyalty/programme'));
        // The points available are read on every quote.
        $this->assertSame(2, $this->calls('/standing'));

        $this->travel(2)->seconds();
        $this->quote()->assertJsonPath('data.points.unit.points', 200)->assertJsonPath('data.points.offer.points', 2400);
        $this->assertSame(2, $this->calls('/loyalty/programme'));
    }

    public function test_none_on_the_cdp_is_kept_five_minutes_too(): void
    {
        $this->pointsToCash = null;
        Log::spy();

        $this->quote()->assertJsonPath('data.points', null);
        $this->travel(61)->seconds();
        $this->quote()->assertJsonPath('data.points', null);

        $this->assertSame(1, $this->calls('/loyalty/programme'));
        Log::shouldNotHaveReceived('warning');
    }

    /** @return array<string, array{int}> */
    public static function standingFailures(): array
    {
        return ['the Member gone' => [404], 'the CDP failing' => [500]];
    }

    #[DataProvider('standingFailures')]
    public function test_the_members_points_unreadable_is_no_points(int $status): void
    {
        $this->standingStatus = $status;

        $this->quote()->assertExactJson(['data' => self::bill(0, 292, 175, 3387) + ['points' => null]]);
    }

    public function test_a_token_that_is_not_this_tenants_valid_member_token_is_no_points(): void
    {
        foreach ([['exp' => time() - 60], ['tenant_id' => 4], ['aud' => 'genie-app']] as $claims) {
            $this->withToken($this->memberToken($claims))->postJson(self::URL, $this->cart())
                ->assertOk()->assertJsonPath('data.points', null)->assertJsonPath('data.totals.total', 3387);
        }

        $this->assertSame(0, $this->calls('/loyalty/programme'));
        $this->assertSame(0, $this->calls('/standing'));
    }

    public function test_a_business_not_on_the_cdp_has_no_points_and_asks_nothing(): void
    {
        Business::query()->where('slug', 'hungry-house')->update(['tenant_id' => null]);

        $this->quote()->assertJsonPath('data.points', null)->assertJsonPath('data.totals.total', 3387);

        Http::assertNothingSent();
    }

    public function test_nothing_is_held_or_stored(): void
    {
        $this->available = 5000;

        $this->quote()->assertJsonPath('data.points.offer.points', 2800);

        Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET' && ! str_contains($r->url(), 'keycloak'));
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_the_cart_is_priced_from_the_menu_with_its_options(): void
    {
        $this->available = 0;

        // Kopi 5.00 + Large 1.50 + Extra shot 2.00 = 8.50; the browser's price is ignored.
        $this->quote($this->cart(['lines' => [['item_id' => $this->items['Kopi'], 'title' => 'Kopi', 'qty' => 2, 'price' => 1, 'options' => ['Large', 'Extra shot']]]]))
            ->assertJsonPath('data.totals', self::bill(0, 170, 102, 1972, 1700)['totals'])
            ->assertJsonPath('data.points.reason', 'not_enough_points');
    }

    public function test_an_unknown_option_or_item_is_refused_on_its_line(): void
    {
        $this->withToken($this->memberToken())->postJson(self::URL, $this->cart(['lines' => [
            ['item_id' => $this->items['Kopi'], 'qty' => 1, 'options' => ['Whipped cream']],
            ['item_id' => 999999, 'qty' => 1],
        ]]))->assertUnprocessable()->assertJsonValidationErrors(['lines.0.options', 'lines.1.item_id']);

        $this->postJson(self::URL, ['lines' => []])->assertUnprocessable()->assertJsonValidationErrors(['lines']);
    }

    public function test_a_store_not_taking_orders_is_refused(): void
    {
        $this->postJson(self::URL, $this->cart(['store' => 'OUT-99']))->assertUnprocessable()->assertJsonValidationErrors(['store']);
    }

    public function test_an_unknown_business_is_not_found(): void
    {
        $this->postJson('/api/v1/businesses/nobody/orders/quote', $this->cart())->assertNotFound();
    }
}

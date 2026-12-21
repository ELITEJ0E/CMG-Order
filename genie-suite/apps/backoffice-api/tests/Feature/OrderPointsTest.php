<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Cdp\PointsHoldStatus;
use App\Models\Business;
use App\Models\Order;
use App\Models\PointsHold;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\Feature\Concerns\SignsMemberTokens;
use Tests\TestCase;

class OrderPointsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    private const RESERVATION = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';

    private const RESERVATIONS = self::CDP.'/api/v1/consumer/points/reservations';

    /** The CDP's answer to a hold: 201 (a reservation of the points asked, at 100 points = RM1.00), 'down', or [status, code, extensions]. */
    private int|string|array $hold = 201;

    /** Answers the CDP gives to holds before $hold, in turn, as $hold takes them. */
    private array $holdsFirst = [];

    /** The CDP's answer to a release: 200, another status, 'down', or 'spent' (409 reservation_spent). */
    private int|string $release = 200;

    /** Runs as the CDP holds the points; a test may set it. */
    private ?\Closure $whileHolding = null;

    /** The menu items' IDs, by name. */
    private array $items = [];

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();

        config([
            'cdp.url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
            'orders.dummy_payment' => true,
            'orders.points_hold_minutes' => 30,
        ]);

        $this->business = Business::query()->forceCreate([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Hungry House',
            'slug' => 'hungry-house',
            'tenant_id' => 3,
        ]);
        foreach (['OUT-1', 'OUT-12'] as $id) {
            $this->store($this->business, $id);
        }
        $this->items = $this->menu($this->business);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/.well-known/jwks.json' => fn () => $this->jwks(),
            self::CDP.'/api/v1/consumer/events' => Http::response(['results' => [['index' => 0, 'event_id' => 'e', 'status' => 'accepted']]], 202),
            self::RESERVATIONS.'*' => fn (Request $r) => $r->method() === 'DELETE' ? $this->releaseAnswer($r) : $this->holdAnswer($r),
        ]);
    }

    private function holdAnswer(Request $request): mixed
    {
        if ($this->whileHolding !== null) {
            ($this->whileHolding)();
        }
        $hold = $this->holdsFirst !== [] ? array_shift($this->holdsFirst) : $this->hold;
        if ($hold === 'down') {
            return (Http::failedConnection())($request);
        }
        if (is_array($hold)) {
            [$status, $code, $extensions] = $hold + [2 => []];

            return Http::response(['type' => 'about:blank', 'title' => 'Refused', 'status' => $status, 'detail' => 'Refused.', 'code' => $code] + $extensions, $status);
        }

        // The CDP's PointsReservationResource, not wrapped in `data`.
        return Http::response([
            'reservation_id' => self::RESERVATION, 'member_id' => $request['member_id'], 'order_id' => strtolower($request['order_id']),
            'points' => $request['points'], 'discount' => intdiv($request['points'], 100) * 100, 'currency' => 'MYR',
            'status' => 'held', 'held_until' => $request['hold_until'],
        ], 201);
    }

    private function releaseAnswer(Request $request): mixed
    {
        return match ($this->release) {
            'down' => (Http::failedConnection())($request),
            'spent' => Http::response(['code' => 'reservation_spent', 'status' => 409], 409),
            200 => Http::response(['reservation_id' => self::RESERVATION, 'status' => 'released']),
            404 => Http::response(['code' => 'reservation_not_found', 'status' => 404], 404),
            default => Http::response(['code' => 'internal'], $this->release),
        };
    }

    /**
     * 2 × Nasi Lemak + Teh Tarik at OUT-12 (SST 6 %, service 10 %): 29.20, paid online.
     *
     * @return array<string, mixed>
     */
    private function order(array $overrides = []): array
    {
        return $overrides + [
            'order_id' => self::ORDER,
            'store' => 'OUT-12',
            'service_type' => 'dine_in',
            'payment' => 'tng_ewallet',
            'points' => 2400,
            'lines' => [
                ['item_id' => $this->items['Nasi Lemak'], 'title' => 'Nasi Lemak', 'qty' => 2, 'price' => 12.5],
                ['item_id' => $this->items['Teh Tarik'], 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2],
            ],
            'charges' => [['label' => 'SST', 'amount' => 0.31], ['label' => 'Service Charge', 'amount' => 0.52]],
        ];
    }

    private function place(array $order, ?string $token = null): TestResponse
    {
        return $this->withToken($token ?? $this->memberToken())->postJson('/api/v1/businesses/hungry-house/orders', $order);
    }

    /** The cache lock one request at a time holds to place the order with points. */
    private function placing(string $orderId = self::ORDER): string
    {
        return 'orders:placing:'.$this->business->id.':'.$orderId;
    }

    /** @return list<Request> */
    private function sent(string $method): array
    {
        return Http::recorded(fn (Request $r) => str_starts_with($r->url(), self::RESERVATIONS) && $r->method() === $method)
            ->map(fn (array $pair) => $pair[0])->values()->all();
    }

    /** @return array<string, mixed> */
    private function reported(): array
    {
        $sent = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/events'))->values();
        $this->assertCount(1, $sent);

        return $sent[0][0]['events'][0];
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Order::withTrashed()->count());
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/events'));
    }

    public function test_points_held_online_come_off_before_tax_and_are_spent_on_the_report(): void
    {
        $this->place($this->order())
            ->assertCreated()
            ->assertExactJson(['data' => [
                'order_id' => self::ORDER, 'number' => 1, 'status' => 'paid', 'member' => true, 'paid' => true, 'reported' => true,
                // 29.20 − 24.00 = 5.20: service 10% 0.52, SST 6% 0.31 → 6.03
                'totals' => ['subtotal' => 2920, 'points_discount' => 2400, 'service_charge' => 52, 'tax' => 31, 'total' => 603],
                'points' => ['used' => 2400, 'discount' => 2400],
            ]]);

        $holds = $this->sent('POST');
        $this->assertCount(1, $holds);
        $this->assertSame([
            'member_id' => self::MEMBER, 'order_id' => self::ORDER, 'outlet_id' => 'OUT-12', 'amount_due' => 2920, 'points' => 2400,
            'hold_until' => CarbonImmutable::now()->addMinutes(30)->toIso8601ZuluString(),
        ], $holds[0]->data());
        $this->assertTrue($holds[0]->hasHeader('Authorization', 'Bearer svc-token'));
        $this->assertTrue($holds[0]->hasHeader('Genie-Tenant-Id', '3'));
        $this->assertNotSame('', $holds[0]->header('Idempotency-Key')[0] ?? '');

        $order = Order::query()->sole();
        $this->assertSame(['paid', 2400, 2400, 52, 31, 603], [$order->status->value, $order->points_used, $order->points_discount, $order->service_charge, $order->tax, $order->total]);

        $hold = PointsHold::query()->sole();
        $this->assertSame(
            [$this->business->id, $order->id, self::ORDER, '3', self::MEMBER, self::RESERVATION, 2400, 2400, 2920, PointsHoldStatus::Spent],
            [$hold->business_id, $hold->order_id, $hold->order_uuid, $hold->tenant_id, $hold->member_id, $hold->reservation_id, $hold->points, $hold->discount, $hold->amount_due, $hold->status],
        );
        $this->assertTrue(CarbonImmutable::now()->addMinutes(30)->equalTo($hold->held_until));

        $event = $this->reported();
        $this->assertSame([self::RESERVATION], $event['data']['reservations']);
        $this->assertSame(['gross' => 2920, 'service_charge' => 52, 'tax' => 31, 'collected' => 603, 'currency' => 'MYR'], $event['data']['totals']);
        $this->assertSame(603, $event['data']['payments'][0]['amount']);
        $this->assertSame([], $this->sent('DELETE'));
    }

    public function test_points_that_pay_the_whole_order_are_spent_with_no_payment_even_without_the_dummy(): void
    {
        config(['orders.dummy_payment' => false]);

        $this->place($this->order([
            'payment' => 'none',
            'points' => 500,
            'lines' => [['item_id' => $this->items['Kopi'], 'title' => 'Kopi', 'qty' => 1, 'price' => 5]],
            'charges' => [],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.paid', true)
            ->assertJsonPath('data.totals', ['subtotal' => 500, 'points_discount' => 500, 'service_charge' => 0, 'tax' => 0, 'total' => 0])
            ->assertJsonPath('data.points', ['used' => 500, 'discount' => 500]);

        $event = $this->reported();
        $this->assertSame(0, $event['data']['totals']['collected']);
        $this->assertSame([], $event['data']['payments']);
        $this->assertSame([self::RESERVATION], $event['data']['reservations']);
        $this->assertSame(PointsHoldStatus::Spent, PointsHold::query()->sole()->status);
    }

    public function test_points_are_refused_at_the_counter_before_any_call(): void
    {
        $this->place($this->order(['payment' => 'pay_at_counter']))
            ->assertStatus(409)
            ->assertExactJson(['problem' => 'points_not_at_counter', 'message' => 'Points can\'t be used when paying at the counter yet.']);

        $this->assertSame([], $this->sent('POST'));
        $this->assertNothingStored();
        $this->assertSame(0, PointsHold::query()->count());
    }

    public function test_without_the_dummy_points_that_leave_something_to_pay_online_are_released_and_refused(): void
    {
        config(['orders.dummy_payment' => false]);

        $this->place($this->order())
            ->assertStatus(409)
            ->assertExactJson(['problem' => 'points_whole_order_only', 'message' => 'Points can only pay for a whole order for now.']);

        $this->assertCount(1, $this->sent('POST'));
        $releases = $this->sent('DELETE');
        $this->assertCount(1, $releases);
        $this->assertSame(self::RESERVATIONS.'/'.self::RESERVATION, $releases[0]->url());
        $this->assertTrue($releases[0]->hasHeader('Genie-Tenant-Id', '3'));
        $this->assertNothingStored();

        $hold = PointsHold::query()->sole();
        $this->assertSame([null, self::ORDER, PointsHoldStatus::Released, 'refused', 1], [$hold->order_id, $hold->order_uuid, $hold->status, $hold->release_reason, $hold->attempts]);
        $this->assertNotNull($hold->released_at);
        $this->assertNull($hold->next_attempt_at);
    }

    public function test_points_with_nothing_to_pay_by_that_leave_something_to_pay_are_released_and_refused(): void
    {
        $this->place($this->order(['payment' => 'none']))
            ->assertStatus(409)
            ->assertExactJson(['problem' => 'points_changed', 'message' => 'Your order changed. Check the points and try again.']);

        $this->assertCount(1, $this->sent('DELETE'));
        $this->assertNothingStored();
        $this->assertSame(PointsHoldStatus::Released, PointsHold::query()->sole()->status);
    }

    /** @return array<string, array{0: int|string|array, 1: int, 2: array<string, mixed>}> */
    public static function holdRefusals(): array
    {
        $signedOut = ['problem' => 'signed_out', 'message' => 'Please sign in again to use your points.'];
        $off = ['problem' => 'points_off', 'message' => 'Points can\'t be used for money off here right now.'];
        $changed = ['problem' => 'points_changed', 'message' => 'Your order changed. Check the points and try again.'];
        $unavailable = ['problem' => 'points_unavailable', 'message' => 'We couldn\'t use your points just now. Try again, or pay without points.'];

        return [
            'no such Member' => [[404, 'member_not_found'], 401, $signedOut],
            'no programme' => [[409, 'loyalty_not_enabled'], 409, $off],
            'points-to-cash off' => [[409, 'points_to_cash_off'], 409, $off],
            'not on mini program orders' => [[409, 'points_to_cash_not_here'], 409, $off],
            'fewer points now' => [[409, 'insufficient_points', ['points_available' => 1000]], 409,
                ['problem' => 'points_changed', 'message' => 'You have fewer points now. Check your order and try again.', 'points_available' => 1000]],
            'over the share' => [[422, 'discount_exceeds_share', ['max_share' => 50, 'max_discount' => 1460, 'max_points' => 1400]], 409, $changed + ['max_points' => 1400]],
            'over the amount due' => [[422, 'discount_exceeds_amount_due'], 409, $changed],
            'below the minimum' => [[422, 'points_below_minimum'], 409, $changed],
            'not whole units' => [[422, 'points_not_whole_units'], 409, $changed],
            'a race on the order' => [[409, 'points_already_reserved'], 503, $unavailable],
            'the same key running' => [[409, 'request_in_progress'], 503, $unavailable],
            'the order completed' => [[409, 'order_completed'], 503, $unavailable],
            'invalid' => [[400, 'invalid_request', ['errors' => ['points' => ['The points field is required.']]]], 503, $unavailable],
            'rate limited' => [[429, 'too_many_requests'], 503, $unavailable],
            'failing' => [[500, 'internal'], 503, $unavailable],
            'down' => ['down', 503, $unavailable],
        ];
    }

    #[DataProvider('holdRefusals')]
    public function test_a_hold_the_cdp_refuses_refuses_the_order(int|string|array $hold, int $status, array $answer): void
    {
        $this->hold = $hold;

        $this->place($this->order())->assertStatus($status)->assertExactJson($answer);

        // No answer, or the CDP failing, is asked once more.
        $unanswered = $hold === 'down' || (is_array($hold) && $hold[0] >= 500);
        $this->assertCount($unanswered ? 2 : 1, $this->sent('POST'));
        $this->assertSame([], $this->sent('DELETE'));
        $this->assertNothingStored();
        $this->assertSame(0, PointsHold::query()->count());
    }

    /** @return array<string, array{0: string|array}> */
    public static function holdsUnanswered(): array
    {
        return [
            'no answer in time' => ['down'],
            'the CDP failing' => [[500, 'internal']],
        ];
    }

    #[DataProvider('holdsUnanswered')]
    public function test_a_hold_not_answered_is_asked_again_with_the_same_key_and_the_order_keeps_it(string|array $first): void
    {
        // The CDP may have held the points before the answer was lost: the same key and body get that hold's answer again.
        $this->holdsFirst = [$first];

        $this->place($this->order())->assertCreated()->assertJsonPath('data.points', ['used' => 2400, 'discount' => 2400]);

        [$try, $retry] = $this->sent('POST');
        $this->assertSame($try->header('Idempotency-Key'), $retry->header('Idempotency-Key'));
        $this->assertSame($try->body(), $retry->body());
        $this->assertSame([self::RESERVATION, PointsHoldStatus::Spent], [PointsHold::query()->sole()->reservation_id, PointsHold::query()->sole()->status]);
        $this->assertSame([], $this->sent('DELETE'));
    }

    public function test_each_hold_has_its_own_key_which_only_its_retry_reuses(): void
    {
        $this->hold = 'down';

        $this->place($this->order())->assertStatus(503);
        $this->place($this->order())->assertStatus(503);

        // The customer trying again is a new hold, with a new hold_until.
        $keys = array_map(fn (Request $r) => $r->header('Idempotency-Key')[0], $this->sent('POST'));
        $this->assertCount(4, $keys);
        $this->assertSame([$keys[0], $keys[2]], [$keys[1], $keys[3]]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_a_hold_the_cdp_fails_is_logged_with_its_code(): void
    {
        Log::spy();
        $this->hold = [409, 'points_already_reserved'];

        $this->place($this->order())->assertStatus(503);

        Log::shouldHaveReceived('warning')->once()->with('The CDP did not hold points for an order', ['order_id' => self::ORDER, 'status' => 409, 'problem' => 'points_already_reserved']);
    }

    public function test_a_hold_answered_in_a_shape_not_expected_refuses_the_order(): void
    {
        $this->hold = [201, null, ['reservation_id' => self::RESERVATION, 'points' => 2400]]; // no discount

        $this->place($this->order())->assertStatus(503)->assertJsonPath('problem', 'points_unavailable');

        $this->assertNothingStored();
    }

    public function test_points_need_a_signed_in_member_of_the_tenant(): void
    {
        $this->postJson('/api/v1/businesses/hungry-house/orders', $this->order())
            ->assertStatus(401)->assertJsonPath('problem', 'signed_out');
        $this->place($this->order(), $this->memberToken(['tenant_id' => 4]))
            ->assertStatus(401)->assertJsonPath('problem', 'signed_out');

        $this->assertSame([], $this->sent('POST'));
        $this->assertNothingStored();
    }

    public function test_points_on_a_business_not_on_the_cdp_are_refused(): void
    {
        Business::query()->update(['tenant_id' => null]);

        $this->place($this->order())->assertStatus(409)->assertJsonPath('problem', 'points_off');

        Http::assertNothingSent();
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_same_order_placed_again_is_the_stored_order_with_nothing_held_again(): void
    {
        $first = $this->place($this->order())->assertCreated()->json('data');
        $this->place($this->order(['points' => 1200]))->assertOk()->assertExactJson(['data' => $first]);

        $this->assertCount(1, $this->sent('POST'));
        $this->assertSame(1, PointsHold::query()->count());
    }

    public function test_an_upper_case_order_id_is_held_stored_and_reported_lower_case(): void
    {
        $this->place($this->order(['order_id' => strtoupper(self::ORDER)]))
            ->assertCreated()->assertJsonPath('data.order_id', self::ORDER);

        $this->assertSame(self::ORDER, $this->sent('POST')[0]['order_id']);
        $this->assertSame(self::ORDER, Order::query()->sole()->uuid);
        $this->assertSame(self::ORDER, PointsHold::query()->sole()->order_uuid);
        $this->assertSame(self::ORDER, $this->reported()['data']['pos_order_id']);

        $this->place($this->order())->assertOk()->assertJsonPath('data.number', 1);
    }

    public function test_an_order_with_points_is_placed_by_one_request_at_a_time(): void
    {
        $this->whileHolding = fn () => $this->assertFalse(Cache::lock($this->placing())->get(), 'Another request could place the order while its points are held.');

        $this->place($this->order())->assertCreated();

        $this->assertTrue(Cache::lock($this->placing())->get(), 'The order is still locked once placed.');
    }

    public function test_a_retry_while_the_first_request_places_the_order_waits_and_answers_the_order_it_stored(): void
    {
        // The first request has held the points; it stores the order while this one waits, then lets go.
        $first = Cache::lock($this->placing(), 120);
        $first->get();
        Sleep::fake();
        Sleep::whenFakingSleep(function () use ($first): void {
            Order::query()->forceCreate([
                'business_id' => $this->business->id, 'store_id' => $this->business->stores()->value('id'), 'uuid' => self::ORDER, 'number' => 1,
                'status' => 'paid', 'subtotal' => 2920, 'points_used' => 2400, 'points_discount' => 2400, 'service_charge' => 52, 'tax' => 31, 'total' => 603,
                'placed_at' => now(), 'paid_at' => now(),
            ]);
            $first->release();
        });

        $this->place($this->order())->assertOk()
            ->assertJsonPath('data.points', ['used' => 2400, 'discount' => 2400])->assertJsonPath('data.totals.total', 603);

        // The first request's hold stands: this one held and released nothing.
        $this->assertSame([], $this->sent('POST'));
        $this->assertSame([], $this->sent('DELETE'));
        $this->assertSame(1, Order::query()->count());
    }

    public function test_a_retry_waiting_longer_than_placing_takes_is_refused_with_nothing_held(): void
    {
        Cache::lock($this->placing(), 3600)->get();
        Sleep::fake(syncWithCarbon: true);

        $this->place($this->order())->assertStatus(503)->assertJsonPath('problem', 'points_unavailable');

        $this->assertSame([], $this->sent('POST'));
        $this->assertNothingStored();
    }

    public function test_an_order_without_points_is_not_locked(): void
    {
        Cache::lock($this->placing(), 3600)->get();

        $this->place($this->order(['points' => null]))->assertCreated();
    }

    public function test_an_order_stored_first_by_another_request_is_the_answer_and_this_hold_is_released(): void
    {
        // Another request stores the order while the CDP holds this one's points (one that outlasted the lock).
        $this->whileHolding = fn () => Order::query()->forceCreate([
            'business_id' => $this->business->id, 'store_id' => $this->business->stores()->value('id'), 'uuid' => self::ORDER, 'number' => 1,
            'status' => 'placed', 'subtotal' => 2920, 'service_charge' => 292, 'tax' => 175, 'total' => 3387, 'placed_at' => now(),
        ]);

        $this->place($this->order())->assertOk()->assertJsonPath('data.points', null)->assertJsonPath('data.totals.total', 3387);

        $this->assertCount(1, $this->sent('DELETE'));
        $hold = PointsHold::query()->sole();
        $this->assertSame([null, PointsHoldStatus::Released, 'lost_race'], [$hold->order_id, $hold->status, $hold->release_reason]);
    }

    public function test_points_held_for_an_order_that_fails_to_be_stored_are_released(): void
    {
        Order::created(fn () => throw new RuntimeException('The database failed.'));

        $this->place($this->order())->assertServerError();

        $this->assertCount(1, $this->sent('DELETE'));
        $this->assertNothingStored();
        $hold = PointsHold::query()->sole();
        $this->assertSame([null, PointsHoldStatus::Released, 'not_stored'], [$hold->order_id, $hold->status, $hold->release_reason]);
    }

    /** @return array<string, array{0: int|string, 1: PointsHoldStatus}> */
    public static function releaseAnswers(): array
    {
        return [
            'released' => [200, PointsHoldStatus::Released],
            'no such hold' => [404, PointsHoldStatus::Released],
            'spent already' => ['spent', PointsHoldStatus::Spent],
            'failing' => [500, PointsHoldStatus::Releasing],
            'down' => ['down', PointsHoldStatus::Releasing],
        ];
    }

    #[DataProvider('releaseAnswers')]
    public function test_a_release_is_tried_once_and_kept_until_the_cdp_answers(int|string $release, PointsHoldStatus $status): void
    {
        Log::spy();
        config(['orders.dummy_payment' => false]);
        $this->release = $release;

        $this->place($this->order())->assertStatus(409)->assertJsonPath('problem', 'points_whole_order_only');

        $hold = PointsHold::query()->sole();
        $this->assertSame([$status, 1], [$hold->status, $hold->attempts]);
        if ($status === PointsHoldStatus::Releasing) {
            $this->assertTrue(CarbonImmutable::now()->addMinute()->equalTo($hold->next_attempt_at));
            $this->assertSame(['status' => $release === 'down' ? null : 500, 'code' => $release === 'down' ? null : 'internal'], $hold->last_error);
            Log::shouldHaveReceived('warning')->with('The CDP did not release points; they will be released again', \Mockery::any());
        } else {
            $this->assertNull($hold->next_attempt_at);
        }
        if ($status === PointsHoldStatus::Spent) {
            Log::shouldHaveReceived('error')->once()->with('The CDP had spent points being released', ['reservation_id' => self::RESERVATION, 'order_id' => self::ORDER]);
        }
    }

    public function test_an_order_without_points_holds_nothing(): void
    {
        $this->place($this->order(['points' => null]))
            ->assertCreated()->assertJsonPath('data.points', null)->assertJsonPath('data.totals.points_discount', 0);

        $this->assertSame([], $this->sent('POST'));
        $this->assertSame(0, Order::query()->sole()->points_used);
        $this->assertArrayNotHasKey('reservations', $this->reported()['data']);
    }
}

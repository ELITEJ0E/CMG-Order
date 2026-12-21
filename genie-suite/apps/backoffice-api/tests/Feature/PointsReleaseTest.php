<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Cdp\PointsHoldStatus;
use App\Cdp\PointsReleases;
use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Models\PointsHold;
use App\Models\User;
use App\Orders\MarkOrderPaid;
use App\Orders\OrderNotPayable;
use App\Orders\OrderPoints;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\TestCase;

/**
 * Releasing points held on orders: cdp:release-points (App\Cdp\PointsReleases)
 * and OrderPoints::release(), and an order cancelled in the portal (slice E2).
 * No path in slice D leaves an order unpaid with its points held, so the holds
 * are made here as rows on a `placed` order.
 */
class PointsReleaseTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    private const RESERVATION = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';

    private const RESERVATIONS = self::CDP.'/api/v1/consumer/points/reservations';

    /** The CDP's answer to a release: 200, 404, another status, 'down', or 'spent' (409 reservation_spent). */
    private int|string $release = 200;

    private Business $business;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();

        config([
            'cdp.url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
        ]);

        $this->business = Business::query()->forceCreate([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Hungry House',
            'slug' => 'hungry-house',
            'tenant_id' => 3,
        ]);
        $store = $this->store($this->business, 'OUT-12');
        // 29.20 less 24.00 of points, online, not paid yet (slice C's gateway).
        $this->order = Order::query()->forceCreate([
            'business_id' => $this->business->id, 'store_id' => $store->id, 'uuid' => self::ORDER, 'number' => 1,
            'service_type' => 'dine_in', 'payment_channel' => 'tng_ewallet', 'member_id' => self::MEMBER, 'status' => 'placed',
            'subtotal' => 2920, 'points_used' => 2400, 'points_discount' => 2400, 'service_charge' => 52, 'tax' => 31, 'total' => 603,
            'placed_at' => now(),
        ]);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/api/v1/consumer/events' => Http::response(['results' => [['index' => 0, 'event_id' => 'e', 'status' => 'accepted']]], 202),
            self::RESERVATIONS.'/*' => fn (Request $r) => $this->releaseAnswer($r),
        ]);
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

    /** A hold of 2,400 points on the order, until 30 minutes from now: `releasing` and due unless told otherwise. */
    private function hold(array $overrides = []): PointsHold
    {
        return PointsHold::query()->create($overrides + [
            'business_id' => $this->business->id,
            'order_id' => $this->order->id,
            'order_uuid' => self::ORDER,
            'tenant_id' => '3',
            'member_id' => self::MEMBER,
            'reservation_id' => self::RESERVATION,
            'points' => 2400,
            'discount' => 2400,
            'amount_due' => 2920,
            'held_until' => CarbonImmutable::now()->addMinutes(30),
            'status' => PointsHoldStatus::Releasing,
            'release_reason' => 'payment_failed',
            'next_attempt_at' => CarbonImmutable::now(),
        ]);
    }

    /** @return list<Request> */
    private function deletes(): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'DELETE')->map(fn (array $pair) => $pair[0])->values()->all();
    }

    private function paid(Order $order): void
    {
        $order->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
    }

    /** @return array<string, array{0: int|string, 1: PointsHoldStatus, 2: string}> */
    public static function releaseAnswers(): array
    {
        return [
            'released' => [200, PointsHoldStatus::Released, '1 released, 0 expired, 0 spent already, 0 still releasing.'],
            'no such hold' => [404, PointsHoldStatus::Released, '1 released, 0 expired, 0 spent already, 0 still releasing.'],
            'spent already' => ['spent', PointsHoldStatus::Spent, '0 released, 0 expired, 1 spent already, 0 still releasing.'],
        ];
    }

    #[DataProvider('releaseAnswers')]
    public function test_a_due_release_is_sent_and_kept_as_the_cdp_answers(int|string $release, PointsHoldStatus $status, string $output): void
    {
        Log::spy();
        $this->release = $release;
        $hold = $this->hold();

        $this->artisan('cdp:release-points')->expectsOutput($output)->assertSuccessful();

        $deletes = $this->deletes();
        $this->assertCount(1, $deletes);
        $this->assertSame(self::RESERVATIONS.'/'.self::RESERVATION, $deletes[0]->url());
        $this->assertTrue($deletes[0]->hasHeader('Authorization', 'Bearer svc-token'));
        $this->assertTrue($deletes[0]->hasHeader('Genie-Tenant-Id', '3'));

        $hold->refresh();
        $this->assertSame([$status, 1, null], [$hold->status, $hold->attempts, $hold->next_attempt_at]);
        if ($status === PointsHoldStatus::Released) {
            $this->assertTrue(CarbonImmutable::now()->equalTo($hold->released_at));
            $this->assertNull($hold->last_error);
        } else {
            $this->assertNull($hold->released_at);
            Log::shouldHaveReceived('error')->once()->with('The CDP had spent points being released', ['reservation_id' => self::RESERVATION, 'order_id' => self::ORDER]);
        }
    }

    /** @return array<string, array{0: int|string}> */
    public static function failures(): array
    {
        return ['down' => ['down'], 'failing' => [500]];
    }

    #[DataProvider('failures')]
    public function test_a_release_the_cdp_fails_is_tried_again_after_the_backoff_until_held_until(int|string $release): void
    {
        $this->release = $release;
        $start = CarbonImmutable::now();
        // First tried when it was given back (OrderPoints): due again in a minute.
        $hold = $this->hold(['held_until' => $start->addMinutes(10), 'attempts' => 1, 'next_attempt_at' => $start->addMinute()]);

        $this->artisan('cdp:release-points')->doesntExpectOutputToContain('released')->assertSuccessful();
        $this->assertSame([], $this->deletes());

        // Due after 1 minute, then 2, then 5 (8 minutes in, before held_until).
        foreach ([[1, 2, 2], [2, 3, 5], [5, 4, 15]] as $step => [$wait, $attempts, $next]) {
            $this->travel($wait)->minutes();
            $this->artisan('cdp:release-points')->expectsOutput('0 released, 0 expired, 0 spent already, 1 still releasing.')->assertSuccessful();

            $this->assertCount($step + 1, $this->deletes());
            $hold->refresh();
            $this->assertSame([PointsHoldStatus::Releasing, $attempts], [$hold->status, $hold->attempts]);
            $this->assertTrue(CarbonImmutable::now()->addMinutes($next)->equalTo($hold->next_attempt_at));
            $this->assertSame(['status' => $release === 'down' ? null : 500, 'code' => $release === 'down' ? null : 'internal'], $hold->last_error);
        }

        // Due 23 minutes in, past held_until: the CDP has freed them.
        $this->release = 200;
        $this->travel(15)->minutes();
        $this->artisan('cdp:release-points')->expectsOutput('0 released, 1 expired, 0 spent already, 0 still releasing.')->assertSuccessful();

        $this->assertCount(3, $this->deletes());
        $hold->refresh();
        $this->assertSame([PointsHoldStatus::Expired, 4, null, null], [$hold->status, $hold->attempts, $hold->next_attempt_at, $hold->released_at]);

        $this->travel(1)->hours();
        $this->artisan('cdp:release-points')->doesntExpectOutputToContain('released')->assertSuccessful();
        $this->assertCount(3, $this->deletes());
    }

    public function test_held_points_of_an_unpaid_order_expire_once_held_until_passes_with_no_call(): void
    {
        $paidOrder = $this->order->replicate()->fill(['uuid' => '6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d', 'number' => 2]);
        $paidOrder->save();
        $this->paid($paidOrder);

        $held = ['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null];
        $lapsed = $this->hold($held + ['held_until' => CarbonImmutable::now()]);
        $notStored = $this->hold($held + ['order_id' => null, 'reservation_id' => '1b2c3d4e-5f6a-4b7c-8d9e-0f1a2b3c4d5e', 'held_until' => CarbonImmutable::now()->subMinute()]);
        $onPaidOrder = $this->hold($held + ['order_id' => $paidOrder->id, 'reservation_id' => '2c3d4e5f-6a7b-4c8d-9e0f-1a2b3c4d5e6f', 'held_until' => CarbonImmutable::now()->subMinute()]);
        $notYet = $this->hold($held + ['order_id' => null, 'reservation_id' => '3d4e5f6a-7b8c-4d9e-8f1a-2b3c4d5e6f7a', 'held_until' => CarbonImmutable::now()->addSecond()]);

        $this->artisan('cdp:release-points')->expectsOutput('0 released, 2 expired, 0 spent already, 0 still releasing.')->assertSuccessful();

        $this->assertSame([], $this->deletes());
        $this->assertSame(PointsHoldStatus::Expired, $lapsed->refresh()->status);
        $this->assertSame(PointsHoldStatus::Expired, $notStored->refresh()->status);
        $this->assertSame(PointsHoldStatus::Held, $onPaidOrder->refresh()->status);
        $this->assertSame(PointsHoldStatus::Held, $notYet->refresh()->status);
    }

    public function test_releasing_an_unpaid_order_gives_back_its_held_points(): void
    {
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null]);

        DB::transaction(fn () => app(OrderPoints::class)->release($this->order, 'cancelled'));

        $this->assertCount(1, $this->deletes());
        $hold->refresh();
        $this->assertSame([PointsHoldStatus::Released, 'cancelled', 1], [$hold->status, $hold->release_reason, $hold->attempts]);
        $this->assertTrue(CarbonImmutable::now()->equalTo($hold->released_at));
    }

    public function test_a_release_whose_first_try_fails_is_left_to_the_command(): void
    {
        $this->release = 'down';
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null]);

        DB::transaction(fn () => app(OrderPoints::class)->release($this->order, 'payment_failed'));

        $hold->refresh();
        $this->assertSame([PointsHoldStatus::Releasing, 'payment_failed', 1], [$hold->status, $hold->release_reason, $hold->attempts]);
        $this->assertTrue(CarbonImmutable::now()->addMinute()->equalTo($hold->next_attempt_at));

        $this->release = 200;
        $this->travel(1)->minutes();
        $this->artisan('cdp:release-points')->expectsOutput('1 released, 0 expired, 0 spent already, 0 still releasing.')->assertSuccessful();

        $this->assertCount(2, $this->deletes());
        $this->assertSame([PointsHoldStatus::Released, 2], [$hold->refresh()->status, $hold->attempts]);
    }

    public function test_releasing_a_paid_order_leaves_its_spent_points_alone(): void
    {
        $this->paid($this->order);
        $hold = $this->hold(['status' => PointsHoldStatus::Spent, 'release_reason' => null, 'next_attempt_at' => null]);

        DB::transaction(fn () => app(OrderPoints::class)->release($this->order, 'cancelled'));

        $this->assertSame([], $this->deletes());
        $this->assertSame([PointsHoldStatus::Spent, null], [$hold->refresh()->status, $hold->release_reason]);
    }

    /** @return array<string, array{0: PointsHoldStatus}> */
    public static function givenBack(): array
    {
        return [
            'releasing' => [PointsHoldStatus::Releasing],
            'released' => [PointsHoldStatus::Released],
            'expired' => [PointsHoldStatus::Expired],
        ];
    }

    #[DataProvider('givenBack')]
    public function test_an_order_paid_after_its_points_were_given_back_still_spends_them(PointsHoldStatus $status): void
    {
        $hold = $this->hold(['status' => $status]);

        DB::transaction(fn () => app(MarkOrderPaid::class)->handle($this->order->fresh()));

        $this->assertSame([PointsHoldStatus::Spent, null], [$hold->refresh()->status, $hold->next_attempt_at]);
        $sent = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/events'))->values();
        $this->assertCount(1, $sent);
        $this->assertSame([self::RESERVATION], $sent[0][0]['events'][0]['data']['reservations']);

        // Spent is final: nothing releases it after, not even a first try still to run.
        $this->travel(1)->minutes();
        $this->artisan('cdp:release-points')->doesntExpectOutputToContain('released')->assertSuccessful();
        $this->assertSame(PointsHoldStatus::Spent, app(PointsReleases::class)->release($hold));
        $this->assertSame([], $this->deletes());
    }

    public function test_the_held_points_of_an_order_cancelled_in_the_portal_are_given_back_in_the_next_run(): void
    {
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null]);
        $this->order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        $this->artisan('cdp:release-points')
            ->expectsOutput('1 hold of cancelled orders to give back.')
            ->expectsOutput('1 released, 0 expired, 0 spent already, 0 still releasing.')
            ->assertSuccessful();

        $this->assertCount(1, $this->deletes());
        $this->assertSame(self::RESERVATIONS.'/'.self::RESERVATION, $this->deletes()[0]->url());
        $hold->refresh();
        $this->assertSame([PointsHoldStatus::Released, 'cancelled', 1], [$hold->status, $hold->release_reason, $hold->attempts]);

        $this->artisan('cdp:release-points')->doesntExpectOutputToContain('cancelled')->assertSuccessful();
        $this->assertCount(1, $this->deletes());
    }

    public function test_held_points_of_a_placed_order_are_left_until_held_until(): void
    {
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null]);

        $this->artisan('cdp:release-points')->doesntExpectOutputToContain('released')->assertSuccessful();

        $this->assertSame([], $this->deletes());
        $this->assertSame([PointsHoldStatus::Held, null, 0], [$hold->refresh()->status, $hold->release_reason, $hold->attempts]);
    }

    public function test_held_points_of_a_cancelled_order_past_held_until_expire_with_no_call(): void
    {
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null, 'held_until' => now()->subMinute()]);
        $this->order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        $this->artisan('cdp:release-points')->expectsOutput('0 released, 1 expired, 0 spent already, 0 still releasing.')->assertSuccessful();

        $this->assertSame([], $this->deletes());
        $this->assertSame(PointsHoldStatus::Expired, $hold->refresh()->status);
    }

    public function test_a_cancelled_order_cannot_be_paid(): void
    {
        $hold = $this->hold(['status' => PointsHoldStatus::Held, 'release_reason' => null, 'next_attempt_at' => null]);
        $this->order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        try {
            DB::transaction(fn () => app(MarkOrderPaid::class)->handle($this->order->fresh()));
            $this->fail('A cancelled order was paid.');
        } catch (OrderNotPayable $e) {
            $this->assertSame([self::ORDER, OrderStatus::Cancelled], [$e->orderUuid, $e->status]);
        }

        $order = $this->order->fresh();
        $this->assertSame([OrderStatus::Cancelled, null], [$order->status, $order->paid_at]);
        $this->assertSame(0, CdpEvent::query()->count());
        $this->assertSame([], Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/events'))->all());
        $this->assertSame(PointsHoldStatus::Held, $hold->refresh()->status);
    }

    public function test_cdp_release_points_runs_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('* * * * *  php artisan cdp:release-points')->assertSuccessful();
    }
}

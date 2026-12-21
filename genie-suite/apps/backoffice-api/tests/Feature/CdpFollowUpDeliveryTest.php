<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Models\User;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\TestCase;

/**
 * An order's follow-up events (OrderVoided, OrderRefunded), which the portal
 * records in `cdp_events`: `cdp:deliver` sends one only once the CDP has the
 * order's OrderCompleted, so the CDP never gets a void or a refund for an order
 * it doesn't have yet.
 */
class CdpFollowUpDeliveryTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    private const WAITING = "0 sent, 0 rejected, 0 still pending, 1 waiting for their order's completion.";

    /** How the fake CDP answers /events: 'up', 'down' (no connection) or an HTTP status. */
    private string|int $cdp = 'up';

    /** The fake CDP's result for each event, by order ID; `accepted` when not named. */
    private array $results = [];

    /** Each POST /events the fake CDP got: its Tenant and its events. */
    private array $posts = [];

    /** The menu items' IDs, by name. */
    private array $items = [];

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
        ]);

        $business = Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => 'Hungry House', 'slug' => 'hungry-house', 'tenant_id' => 3]);
        $this->store($business, 'OUT-1');
        $this->items = $this->menu($business);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/api/v1/consumer/events' => fn (Request $r) => $this->events($r),
        ]);
    }

    /** The fake CDP's /events. */
    private function events(Request $request): mixed
    {
        if ($this->cdp === 'down') {
            return (Http::failedConnection())($request);
        }
        $this->posts[] = ['tenant' => $request->header('Genie-Tenant-Id')[0], 'events' => $request['events']];
        if ($this->cdp !== 'up') {
            return Http::response(['code' => 'unavailable'], $this->cdp);
        }

        $results = [];
        foreach ($request['events'] as $i => $event) {
            $status = $this->results[$event['data']['pos_order_id']] ?? 'accepted';
            $results[] = ['index' => $i, 'event_id' => $event['event_id'], 'status' => $status]
                + ($status === 'rejected' ? ['code' => 'schema_invalid', 'errors' => []] : []);
        }

        return Http::response(['results' => $results], 202);
    }

    /** A paid order (the dummy payment), its OrderCompleted recorded and tried as it is placed. */
    private function place(): TestResponse
    {
        return $this->postJson('/api/v1/businesses/hungry-house/orders', [
            'order_id' => self::ORDER,
            'payment' => 'tng_ewallet',
            'lines' => [['item_id' => $this->items['Teh Tarik'], 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2]],
        ]);
    }

    private function completion(): CdpEvent
    {
        return CdpEvent::query()->where('event_type', 'OrderCompleted')->sole();
    }

    /** The order's OrderVoided, recorded as the portal records it (App\Orders\VoidOrder there): due now, to its completion's Tenant. */
    private function void(): CdpEvent
    {
        $order = Order::query()->where('uuid', self::ORDER)->sole();
        $tenant = $this->completion()->tenant_id;
        $payload = PosEvents::voided($tenant, $order->uuid, PosEvents::VOID_VERSION, now());

        return CdpEvent::query()->create([
            'event_id' => $payload['event_id'],
            'order_id' => $order->id,
            'tenant_id' => $tenant,
            'event_type' => $payload['event_type'],
            'payload' => $payload,
            'status' => CdpEventStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => now(),
        ]);
    }

    /** One of the order's OrderRefunded (by amount), recorded as the portal records it (App\Orders\RefundOrder there). */
    private function refund(string $refundUuid, int $version, int $amount): CdpEvent
    {
        $order = Order::query()->where('uuid', self::ORDER)->sole();
        $tenant = $this->completion()->tenant_id;
        $payload = PosEvents::refunded($tenant, $order->uuid, $refundUuid, $version, [], $amount, now());

        return CdpEvent::query()->create([
            'event_id' => $payload['event_id'],
            'order_id' => $order->id,
            'tenant_id' => $tenant,
            'event_type' => $payload['event_type'],
            'payload' => $payload,
            'status' => CdpEventStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => now(),
        ]);
    }

    /** @return list<string> the event types the CDP got, each POST's in a list */
    private function postedTypes(): array
    {
        return array_map(fn (array $post) => array_column($post['events'], 'event_type'), $this->posts);
    }

    public function test_a_void_whose_completion_the_cdp_has_is_sent_as_recorded(): void
    {
        $this->place()->assertCreated()->assertJsonPath('data.reported', true);
        $void = $this->void();

        $this->artisan('cdp:deliver')->expectsOutput('1 sent, 0 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['OrderCompleted'], ['OrderVoided']], $this->postedTypes());
        $this->assertSame('3', $this->posts[1]['tenant']);
        $this->assertSame([
            'event_id' => PosEvents::voidedId(self::ORDER),
            'event_type' => 'OrderVoided',
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => now()->toIso8601String(),
            'producer' => 'genie-mini-program',
            'data' => ['pos_order_id' => self::ORDER, 'order_version' => 2],
        ], $this->posts[1]['events'][0]);
        $void->refresh();
        $this->assertSame([CdpEventStatus::Sent, 1], [$void->status, $void->attempts]);
    }

    public function test_a_void_waits_while_its_completion_is_pending_and_goes_right_after_it(): void
    {
        $this->cdp = 'down';
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);
        // The CDP was down a while: the completion is due again in 30 minutes.
        $this->completion()->forceFill(['next_attempt_at' => now()->addMinutes(30)])->save();
        $void = $this->void();

        $this->cdp = 'up';
        $this->artisan('cdp:deliver')->expectsOutput(self::WAITING)->assertSuccessful();
        $this->assertSame([], $this->posts);
        $void->refresh();
        $this->assertSame([CdpEventStatus::Pending, 0, null], [$void->status, $void->attempts, $void->last_error]);
        $this->assertTrue(now()->equalTo($void->next_attempt_at));

        $this->travel(30)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('2 sent, 0 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['OrderCompleted'], ['OrderVoided']], $this->postedTypes());
        $this->assertSame([CdpEventStatus::Sent, CdpEventStatus::Sent], [$this->completion()->status, $void->refresh()->status]);
        $this->artisan('cdp:deliver')->doesntExpectOutputToContain('sent')->assertSuccessful();
    }

    public function test_a_void_waits_while_its_completion_is_rejected_and_all_sends_the_completion_first(): void
    {
        $this->results[self::ORDER] = 'rejected';
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);
        $this->assertSame(CdpEventStatus::Rejected, $this->completion()->status);
        $void = $this->void();

        $this->artisan('cdp:deliver')->expectsOutput(self::WAITING)->assertSuccessful();
        $this->travel(2)->hours();
        $this->artisan('cdp:deliver')->expectsOutput(self::WAITING)->assertSuccessful();
        $this->assertCount(1, $this->posts);
        $this->assertSame([CdpEventStatus::Pending, 0], [$void->refresh()->status, $void->attempts]);

        unset($this->results[self::ORDER]); // fixed
        $this->artisan('cdp:deliver --all')->expectsOutput('2 sent, 0 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['OrderCompleted'], ['OrderCompleted'], ['OrderVoided']], $this->postedTypes());
        $this->assertSame([CdpEventStatus::Sent, CdpEventStatus::Sent], [$this->completion()->status, $void->refresh()->status]);
    }

    public function test_a_completion_and_its_void_due_in_one_run_go_completion_first(): void
    {
        $this->cdp = 'down';
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);
        $void = $this->void();

        $this->cdp = 'up';
        $this->travel(1)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('2 sent, 0 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['OrderCompleted'], ['OrderVoided']], $this->postedTypes());
        $this->assertSame(CdpEventStatus::Sent, $void->refresh()->status);
    }

    public function test_a_void_the_cdp_cannot_take_is_tried_again_after_the_backoff(): void
    {
        $this->place()->assertCreated()->assertJsonPath('data.reported', true);
        $void = $this->void();

        $this->cdp = 503;
        $this->artisan('cdp:deliver')->expectsOutput('0 sent, 0 rejected, 1 still pending.')->assertSuccessful();
        $void->refresh();
        $this->assertSame([CdpEventStatus::Pending, 1], [$void->status, $void->attempts]);
        $this->assertTrue(now()->addMinute()->equalTo($void->next_attempt_at));

        $this->cdp = 'up';
        $this->travel(1)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('1 sent, 0 rejected, 0 still pending.')->assertSuccessful();
        $this->assertSame(CdpEventStatus::Sent, $void->refresh()->status);
    }

    public function test_two_refunds_and_their_completion_due_in_one_run_go_completion_first(): void
    {
        $this->cdp = 'down';
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);
        $first = $this->refund('0b7c8d9e-1f2a-4b3c-8d4e-5f6a7b8c9d0e', 2, 200);
        $second = $this->refund('1c8d9e0f-2a3b-4c4d-9e5f-6a7b8c9d0e1f', 3, 245);

        $this->cdp = 'up';
        $this->travel(1)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('3 sent, 0 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['OrderCompleted'], ['OrderRefunded', 'OrderRefunded']], $this->postedTypes());
        $this->assertSame([PosEvents::refundedId(self::ORDER, '0b7c8d9e-1f2a-4b3c-8d4e-5f6a7b8c9d0e'), PosEvents::refundedId(self::ORDER, '1c8d9e0f-2a3b-4c4d-9e5f-6a7b8c9d0e1f')],
            array_column($this->posts[1]['events'], 'event_id'));
        $this->assertSame([2, 3], array_column(array_column($this->posts[1]['events'], 'data'), 'order_version'));
        $this->assertSame([CdpEventStatus::Sent, CdpEventStatus::Sent, CdpEventStatus::Sent],
            [$this->completion()->status, $first->refresh()->status, $second->refresh()->status]);
    }
}

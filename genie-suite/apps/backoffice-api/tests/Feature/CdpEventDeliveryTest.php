<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\User;
use Genie\Shared\Enums\CdpEventStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\SeedsMenus;
use Tests\Feature\Concerns\SignsMemberTokens;
use Tests\TestCase;

/**
 * A paid order's OrderCompleted goes through `cdp_events`: recorded with the
 * order, tried once it is stored, and sent again by `cdp:deliver` until the CDP
 * answers for it.
 */
class CdpEventDeliveryTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMenus;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    /** How the fake CDP answers /events: 'up', 'down' (no connection), 'broken' (an exception) or an HTTP status. */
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

        foreach (['hungry-house' => 3, 'other-house' => 7] as $slug => $tenant) {
            $business = Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => $slug, 'slug' => $slug, 'tenant_id' => $tenant]);
            $this->store($business, $slug === 'hungry-house' ? 'OUT-1' : 'OTHER-1');
            $this->items[$slug] = $this->menu($business);
        }

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/.well-known/jwks.json' => fn () => $this->jwks(),
            self::CDP.'/api/v1/consumer/events' => fn (Request $r) => $this->events($r),
        ]);
    }

    /** The fake CDP's /events. */
    private function events(Request $request): mixed
    {
        if ($this->cdp === 'down') {
            return (Http::failedConnection())($request);
        }
        if ($this->cdp === 'broken') {
            throw new \RuntimeException('Something unforeseen');
        }
        $this->posts[] = ['tenant' => $request->header('Genie-Tenant-Id')[0], 'events' => $request['events']];
        if ($this->cdp !== 'up') {
            return Http::response(['code' => 'unavailable'], $this->cdp);
        }

        $results = [];
        foreach ($request['events'] as $i => $event) {
            $status = $this->results[$event['data']['pos_order_id']] ?? 'accepted';
            $results[] = ['index' => $i, 'event_id' => $event['event_id'], 'status' => $status] + ($status === 'rejected'
                ? ['code' => 'schema_invalid', 'errors' => ['/data/totals' => ['The required properties (collected) are missing']]]
                : []);
        }

        return Http::response(['results' => $results], 202);
    }

    private function place(string $orderId = self::ORDER, string $business = 'hungry-house', array $overrides = []): TestResponse
    {
        return $this->postJson("/api/v1/businesses/{$business}/orders", $overrides + [
            'order_id' => $orderId,
            'payment' => 'tng_ewallet',
            'lines' => [['item_id' => $this->items[$business]['Teh Tarik'], 'title' => 'Teh Tarik', 'qty' => 1, 'price' => 4.2]],
        ]);
    }

    private function row(string $orderId = self::ORDER): CdpEvent
    {
        return CdpEvent::query()->whereRelation('order', 'uuid', $orderId)->sole();
    }

    /** @return list<string> the event IDs the CDP got, in order */
    private function sentEventIds(): array
    {
        return array_merge(...array_map(fn (array $post) => array_column($post['events'], 'event_id'), $this->posts ?: [['events' => []]]));
    }

    public function test_a_paid_order_is_recorded_and_sent_as_it_is_placed(): void
    {
        $this->withToken($this->memberToken())->place()->assertCreated()->assertJsonPath('data.reported', true);

        $row = $this->row();
        $this->assertSame(CdpEventStatus::Sent, $row->status);
        $this->assertSame(['OrderCompleted', '3', 1], [$row->event_type, $row->tenant_id, $row->attempts]);
        $this->assertNotNull($row->sent_at);
        $this->assertNull($row->next_attempt_at);
        $this->assertSame($row->payload, $this->posts[0]['events'][0]);
        $this->assertSame([$row->event_id], $this->sentEventIds());
        $this->assertSame(['member_id' => self::MEMBER], $row->payload['data']['member']);
    }

    public function test_while_the_cdp_is_down_the_event_waits_and_cdp_deliver_sends_it_later_once(): void
    {
        $this->cdp = 'down';
        $this->place()->assertCreated()->assertJsonPath('data.paid', true)->assertJsonPath('data.reported', false);

        $row = $this->row();
        $this->assertSame([CdpEventStatus::Pending, 1, ['status' => null, 'code' => null]], [$row->status, $row->attempts, $row->last_error]);
        $this->assertTrue($row->next_attempt_at->equalTo(now()->addMinute()));
        $payload = $row->payload;

        $this->cdp = 'up';
        $this->artisan('cdp:deliver')->assertSuccessful(); // not due yet
        $this->assertSame([], $this->posts);

        $this->travel(1)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('1 sent, 0 rejected, 0 still pending.')->assertSuccessful();
        $this->artisan('cdp:deliver')->assertSuccessful(); // nothing left
        $this->travel(2)->hours();
        $this->artisan('cdp:deliver')->assertSuccessful();

        $row->refresh();
        $this->assertSame([CdpEventStatus::Sent, 2, null], [$row->status, $row->attempts, $row->last_error]);
        $this->assertCount(1, $this->posts);
        $this->assertSame($payload, $this->posts[0]['events'][0]);

        // Placed again, the order answers as reported; nothing more is sent.
        $this->place()->assertOk()->assertJsonPath('data.reported', true);
        $this->assertCount(1, $this->posts);
    }

    public function test_an_event_the_cdp_cannot_take_is_tried_again_after_1_2_5_15_30_60_minutes_then_hourly(): void
    {
        $this->cdp = 503;
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);
        $this->assertSame(['status' => 503, 'code' => 'unavailable'], $this->row()->last_error);

        foreach ([1, 2, 5, 15, 30, 60, 60] as $attempt => $minutes) {
            $this->travel($minutes - 1)->minutes();
            $this->artisan('cdp:deliver');
            $this->assertCount($attempt + 1, $this->posts, "not due {$minutes} minutes after try ".($attempt + 1));
            $this->travel(1)->minutes();
            $this->artisan('cdp:deliver')->expectsOutput('0 sent, 0 rejected, 1 still pending.');
            $this->assertCount($attempt + 2, $this->posts, "due {$minutes} minutes after try ".($attempt + 1));
        }

        $row = $this->row();
        $this->assertSame([CdpEventStatus::Pending, 8], [$row->status, $row->attempts]);
        $this->assertSame([$row->event_id], array_unique($this->sentEventIds()));
    }

    public function test_a_rejected_event_is_not_tried_again_unless_all_are_asked_for(): void
    {
        $this->results[self::ORDER] = 'rejected';
        $this->place()->assertCreated()->assertJsonPath('data.reported', false);

        $row = $this->row();
        $this->assertSame(CdpEventStatus::Rejected, $row->status);
        $this->assertSame(['code' => 'schema_invalid', 'errors' => ['/data/totals' => ['The required properties (collected) are missing']]], $row->last_error);
        $this->assertNull($row->next_attempt_at);

        $this->travel(2)->hours();
        $this->artisan('cdp:deliver')->assertSuccessful();
        $this->assertCount(1, $this->posts);

        unset($this->results[self::ORDER]); // fixed
        $this->artisan('cdp:deliver --all')->expectsOutput('1 sent, 0 rejected, 0 still pending.')->assertSuccessful();
        $this->assertCount(2, $this->posts);
        $this->assertSame(CdpEventStatus::Sent, $row->refresh()->status);
        $this->place()->assertOk()->assertJsonPath('data.reported', true);
    }

    public function test_a_duplicate_is_sent(): void
    {
        $this->results[self::ORDER] = 'duplicate';

        $this->place()->assertCreated()->assertJsonPath('data.reported', true);
        $this->assertSame(CdpEventStatus::Sent, $this->row()->status);
    }

    public function test_the_due_events_go_in_one_batch_per_tenant_and_each_takes_its_own_answer(): void
    {
        $this->cdp = 'down';
        $orders = ['6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d', '7b2c3d4e-5f6a-4b7c-9d8e-0f1a2b3c4d5e', '8c3d4e5f-6a7b-4c8d-8e9f-1a2b3c4d5e6f'];
        $this->place($orders[0])->assertCreated();
        $this->place($orders[1])->assertCreated();
        $this->place($orders[2], 'other-house')->assertCreated();

        $this->cdp = 'up';
        $this->results = [$orders[1] => 'rejected', $orders[2] => 'duplicate'];
        $this->travel(1)->minutes();
        $this->artisan('cdp:deliver')->expectsOutput('2 sent, 1 rejected, 0 still pending.')->assertSuccessful();

        $this->assertSame([['3', [$orders[0], $orders[1]]], ['7', [$orders[2]]]], array_map(
            fn (array $post) => [$post['tenant'], array_column(array_column($post['events'], 'data'), 'pos_order_id')],
            $this->posts,
        ));
        $this->assertSame([CdpEventStatus::Sent, CdpEventStatus::Rejected, CdpEventStatus::Sent], array_map(fn (string $id) => $this->row($id)->status, $orders));
        $this->assertSame('7', $this->row($orders[2])->tenant_id);
    }

    public function test_an_order_is_placed_even_when_sending_its_event_fails_unexpectedly(): void
    {
        $this->cdp = 'broken';

        $this->place()->assertCreated()->assertJsonPath('data.paid', true)->assertJsonPath('data.reported', false);
        $this->assertSame([CdpEventStatus::Pending, 1], [$this->row()->status, $this->row()->attempts]);
    }

    public function test_a_business_not_on_the_cdp_records_no_event(): void
    {
        Business::query()->update(['tenant_id' => null]);

        $this->place()->assertCreated()->assertJsonPath('data.paid', true)->assertJsonPath('data.reported', false);
        $this->assertSame(0, CdpEvent::query()->count());
        $this->assertSame([], $this->posts);
    }

    public function test_an_order_not_paid_records_no_event(): void
    {
        $this->place(overrides: ['payment' => 'pay_at_counter'])->assertCreated()->assertJsonPath('data.paid', false);
        config(['orders.dummy_payment' => false]);
        $this->place('6a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d')->assertCreated()->assertJsonPath('data.paid', false)->assertJsonPath('data.reported', false);

        $this->assertSame(0, CdpEvent::query()->count());
        $this->travel(1)->hours();
        $this->artisan('cdp:deliver')->assertSuccessful();
        $this->assertSame([], $this->posts);
    }

    public function test_cdp_deliver_runs_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('* * * * *  php artisan cdp:deliver')->assertSuccessful();
    }
}

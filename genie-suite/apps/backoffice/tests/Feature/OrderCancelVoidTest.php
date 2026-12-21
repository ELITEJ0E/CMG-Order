<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesOrders;
use Tests\Concerns\UsesApiSchema;
use Tests\TestCase;

/**
 * Staff cancel a placed (unpaid) order, or void a paid one, from its page. The
 * portal writes the order and, for a reported order's void, its OrderVoided row
 * in `cdp_events` for the API to send; it never calls the API or the CDP.
 */
class OrderCancelVoidTest extends TestCase
{
    use MakesOrders, UsesApiSchema;

    private User $owner;

    private Business $business;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        // 14:00 on 2 Dec in Malaysia.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 06:00:00', 'UTC'));

        $this->owner = User::factory()->create(['name' => 'Aisyah']);
        $this->business = $this->business($this->owner, ['name' => 'Hungry House']);
        $this->store = $this->store($this->business, 'OUT-1', ['name' => 'Bangsar']);
    }

    private function show(Order $order): TestResponse
    {
        return $this->actingAs($this->owner)->get(route('portal.orders.show', $order->number));
    }

    /** @param  array<string, mixed>  $form */
    private function cancel(Order $order, array $form = ['reason' => 'Customer left']): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('portal.orders.show', $order->number))
            ->post(route('portal.orders.cancel', $order->number), $form);
    }

    /** @param  array<string, mixed>  $form */
    private function void(Order $order, array $form = ['reason' => 'Entered twice', 'confirm' => '1']): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('portal.orders.show', $order->number))
            ->post(route('portal.orders.void', $order->number), $form);
    }

    /** @return array<string, mixed> what an action may change */
    private function closing(Order $order): array
    {
        return $order->fresh()->only(['status', 'cancelled_at', 'voided_at', 'closed_by', 'close_reason', 'paid_at']);
    }

    public function test_a_placed_order_is_cancelled_with_who_and_why_and_no_event(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        $this->cancel($order, ['reason' => '  Customer left  '])
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHas('status', "Order #{$order->number} cancelled.");

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertTrue(CarbonImmutable::now()->equalTo($order->cancelled_at));
        $this->assertSame([$this->owner->id, 'Customer left', null, null], [$order->closed_by, $order->close_reason, $order->voided_at, $order->paid_at]);
        $this->assertSame(0, CdpEvent::query()->count());

        $this->show($order)->assertOk()
            ->assertSee('Cancelled by Aisyah, 2 Dec 14:00:')
            ->assertSee('Customer left')
            ->assertSee('Not reported: it was cancelled unpaid.')
            ->assertDontSee('Cancel order')
            ->assertDontSee('Void order');
    }

    public function test_a_cancel_says_points_held_go_back_when_the_order_used_points(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed, 'points_used' => 2400]);
        $plain = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        $this->show($order)->assertOk()->assertSee('Cancel order')->assertSee('Points held on it go back to the Member.');
        $this->show($plain)->assertOk()->assertSee('Nothing was reported to the CDP.')->assertDontSee('Points held on it');
    }

    public function test_a_paid_order_is_not_cancelled(): void
    {
        $order = $this->order($this->business, $this->store);
        $before = $this->closing($order);

        $this->cancel($order)
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHasErrors(['order' => 'This order is now paid.']);
        $this->followingRedirects()->cancel($order)->assertOk()->assertSee('<div class="od-alert err" role="alert">This order is now paid.</div>', false);

        $this->assertEquals($before, $this->closing($order));
    }

    public function test_a_cancel_needs_a_reason(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        foreach ([[], ['reason' => ''], ['reason' => 'no'], ['reason' => str_repeat('x', 256)]] as $form) {
            $this->cancel($order, $form)->assertRedirect(route('portal.orders.show', $order->number))->assertSessionHasErrors('reason', null, 'cancel');
        }
        $this->assertSame(OrderStatus::Placed, $order->fresh()->status);
    }

    public function test_a_reported_order_is_voided_and_its_order_voided_recorded_for_its_completions_tenant(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order, CdpEventStatus::Sent);
        // Linked to another Tenant since: the void still goes where the completion went.
        $this->business->forceFill(['tenant_id' => 7])->save();

        $this->void($order)
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHas('status', "Order #{$order->number} voided.");

        $order->refresh();
        $this->assertSame(OrderStatus::Voided, $order->status);
        $this->assertTrue(CarbonImmutable::now()->equalTo($order->voided_at));
        $this->assertSame([$this->owner->id, 'Entered twice', null], [$order->closed_by, $order->close_reason, $order->cancelled_at]);

        $row = CdpEvent::query()->where('event_type', 'OrderVoided')->sole();
        $this->assertSame([PosEvents::voidedId($order->uuid), $order->id, '3', CdpEventStatus::Pending, 0],
            [$row->event_id, $row->order_id, $row->tenant_id, $row->status, $row->attempts]);
        $this->assertTrue(CarbonImmutable::now()->equalTo($row->next_attempt_at));
        $this->assertSame([
            'event_id' => PosEvents::voidedId($order->uuid),
            'event_type' => 'OrderVoided',
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => '2026-12-02T06:00:00+00:00',
            'producer' => 'genie-mini-program',
            'data' => ['pos_order_id' => $order->uuid, 'order_version' => 2],
        ], $row->payload);

        $this->show($order)->assertOk()
            ->assertSee('Voided by Aisyah, 2 Dec 14:00:')
            ->assertSee('Entered twice')
            ->assertSeeInOrder(['Completed', 'The CDP has it', 'Voided', 'Goes to the CDP within a minute.'])
            ->assertDontSee('Void order');
    }

    public function test_a_void_waits_for_a_completion_not_sent_yet(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order, CdpEventStatus::Pending);

        $this->void($order)->assertSessionHas('status');

        $this->assertSame(1, CdpEvent::query()->where('event_type', 'OrderVoided')->count());
        $this->show($order)->assertSee("Waits for the order's completion to reach the CDP.");
    }

    public function test_an_order_never_reported_is_voided_with_no_event(): void
    {
        $order = $this->order($this->business, $this->store);

        $this->void($order)->assertSessionHas('status', "Order #{$order->number} voided.");

        $this->assertSame(OrderStatus::Voided, $order->fresh()->status);
        $this->assertSame(0, CdpEvent::query()->count());
    }

    public function test_a_void_needs_a_reason_and_the_box_ticked(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        $before = $this->closing($order);

        $this->void($order, ['confirm' => '1'])->assertSessionHasErrors('reason', null, 'void');
        $this->void($order, ['reason' => 'Entered twice'])->assertSessionHasErrors(['confirm' => 'Tick the box to confirm.'], null, 'void');
        $this->void($order, ['reason' => 'Entered twice', 'confirm' => '0'])->assertSessionHasErrors('confirm', null, 'void');

        $this->assertEquals($before, $this->closing($order));
        $this->assertSame(1, CdpEvent::query()->count());
    }

    public function test_a_void_posted_twice_voids_once(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);

        $this->void($order)->assertSessionHas('status');
        $voidedAt = $order->fresh()->voided_at;
        $this->travel(5)->seconds();
        $this->void($order, ['reason' => 'Again', 'confirm' => '1'])
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHasErrors(['order' => 'This order is now voided.']);

        $this->assertSame(1, CdpEvent::query()->where('event_type', 'OrderVoided')->count());
        $order->refresh();
        $this->assertSame(['Entered twice', true], [$order->close_reason, $voidedAt->equalTo($order->voided_at)]);
    }

    public function test_a_void_recorded_already_is_taken_as_voided(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        // The unique event ID is the backstop: its OrderVoided is there, the order somehow still paid.
        $payload = PosEvents::voided('3', $order->uuid, PosEvents::VOID_VERSION, CarbonImmutable::now());
        CdpEvent::query()->forceCreate([
            'event_id' => $payload['event_id'], 'order_id' => $order->id, 'tenant_id' => '3', 'event_type' => 'OrderVoided',
            'payload' => $payload, 'status' => CdpEventStatus::Pending, 'attempts' => 0, 'next_attempt_at' => CarbonImmutable::now(),
        ]);
        $before = $this->closing($order);

        $this->void($order)->assertSessionHasErrors(['order' => 'This order is now voided.']);

        $this->assertEquals($before, $this->closing($order));
        $this->assertSame(2, CdpEvent::query()->count());
    }

    public function test_a_placed_order_is_not_voided(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        $this->void($order)->assertSessionHasErrors(['order' => 'This order is now placed.']);

        $this->assertSame(OrderStatus::Placed, $order->fresh()->status);
    }

    public function test_each_state_offers_its_actions(): void
    {
        $placed = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);
        $paid = $this->order($this->business, $this->store);
        $member = $this->order($this->business, $this->store, attributes: ['member_id' => 'mbr_01HZX']);
        $free = $this->order($this->business, $this->store, ['Teh Tarik' => 1], ['points_used' => 420, 'member_id' => 'mbr_01HZX']);
        $voided = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Voided, 'voided_at' => CarbonImmutable::now()]);
        $cancelled = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Cancelled, 'cancelled_at' => CarbonImmutable::now()]);

        $this->show($placed)->assertSee('Cancel order')->assertDontSee('Void order');

        $this->show($paid)->assertSee('Void order')->assertDontSee('Cancel order')
            ->assertSee("It was a guest's, so no Member's points change.", false)
            ->assertSee("Give the customer their RM 33.87 back yourself: Genie doesn't move the money.", false)
            ->assertSee('I have given RM 33.87 back to the customer');

        $this->show($member)->assertSee("Your customer's Member loses the points it earned and gets back the points it used.", false);

        $this->show($free)->assertSee('Void order')->assertDontSee('Cancel order')
            ->assertSee('I understand the Member gets back the 420 points it used and the order no longer counts')
            ->assertDontSee('back to the customer')
            ->assertDontSee('Give the customer their');

        foreach ([$voided, $cancelled] as $closed) {
            $this->show($closed)->assertOk()->assertDontSee('Cancel order')->assertDontSee('Void order')->assertSee('by a removed user');
        }
    }

    public function test_the_list_shows_and_filters_the_new_states(): void
    {
        $voided = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Voided]);
        $cancelled = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Cancelled]);
        $this->order($this->business, $this->store);

        $this->actingAs($this->owner)->get(route('portal.orders.index', ['status' => 'voided']))->assertOk()
            ->assertSee('>#'.$voided->number.'</a>', false)->assertDontSee('>#'.$cancelled->number.'</a>', false)
            ->assertSee('<option value="voided" selected>Voided</option>', false)
            ->assertSee('<span class="od-badge bad">Voided</span>', false);
        $this->actingAs($this->owner)->get(route('portal.orders.index', ['status' => 'cancelled']))->assertOk()
            ->assertSee('>#'.$cancelled->number.'</a>', false)->assertDontSee('>#'.$voided->number.'</a>', false)
            ->assertSee('<span class="od-badge muted">Cancelled</span>', false);
    }

    public function test_the_list_filters_come_back_with_the_order(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);
        $filters = ['status' => 'placed', 'store' => $this->store->id];

        $this->actingAs($this->owner)->get(route('portal.orders.show', ['number' => $order->number] + $filters))
            ->assertSee('action="'.e(route('portal.orders.cancel', ['number' => $order->number] + $filters)).'"', false);

        $this->actingAs($this->owner)->post(route('portal.orders.cancel', ['number' => $order->number] + $filters), ['reason' => 'Customer left'])
            ->assertRedirect(route('portal.orders.show', ['number' => $order->number] + $filters));
    }

    public function test_another_owners_order_is_not_found(): void
    {
        $other = $this->business($this->owner(), ['tenant_id' => 7]);
        $placed = $this->order($other, $this->store($other, 'ELSE-1'), attributes: ['status' => OrderStatus::Placed, 'number' => 50]);
        $paid = $this->order($other, $this->store($other, 'ELSE-2'), attributes: ['number' => 51]);

        $this->cancel($placed)->assertNotFound();
        $this->void($paid)->assertNotFound();

        $this->assertSame([OrderStatus::Placed, OrderStatus::Paid], [$placed->fresh()->status, $paid->fresh()->status]);
    }

    public function test_a_guest_is_sent_to_log_in(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        $this->post(route('portal.orders.cancel', $order->number), ['reason' => 'Customer left'])->assertRedirect(route('portal.login'));
        $this->post(route('portal.orders.void', $order->number), ['reason' => 'Customer left', 'confirm' => '1'])->assertRedirect(route('portal.login'));
        $this->assertSame(OrderStatus::Placed, $order->fresh()->status);
    }
}

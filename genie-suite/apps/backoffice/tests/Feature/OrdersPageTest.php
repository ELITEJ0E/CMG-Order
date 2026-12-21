<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Testing\TestResponse;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\MakesOrders;
use Tests\Concerns\UsesApiSchema;
use Tests\TestCase;

/**
 * Orders: the current business's mini program orders, filtered, and one order
 * with its lines, totals and where its CDP events stand. Read-only.
 */
class OrdersPageTest extends TestCase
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

        $this->owner = $this->owner();
        $this->business = $this->business($this->owner, ['name' => 'Hungry House']);
        $this->store = $this->store($this->business, 'OUT-1', ['name' => 'Bangsar']);
    }

    /** @param  array<string, string|int>  $query */
    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->owner)->get(route('portal.orders.index', $query));
    }

    /** A time on a Malaysia date, as stored (UTC). */
    private function at(string $malaysia): CarbonImmutable
    {
        return CarbonImmutable::parse($malaysia, 'Asia/Kuala_Lumpur')->utc();
    }

    public function test_the_nav_links_to_orders(): void
    {
        $this->list()->assertOk()->assertSee('href="'.route('portal.orders.index').'"', false);
    }

    public function test_the_list_shows_the_current_business_orders_newest_first(): void
    {
        $older = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-12-02 09:15')]);
        $newer = $this->order($this->business, $this->store, ['Teh Tarik' => 1], [
            'placed_at' => $this->at('2026-12-02 13:05'), 'service_type' => 'dine_in', 'table_number' => '12',
            'member_id' => 'mbr_01HZX', 'payment_channel' => 'tng_ewallet', 'status' => OrderStatus::Placed,
        ]);
        $free = $this->order($this->business, $this->store, ['Teh Tarik' => 1], ['placed_at' => $this->at('2026-12-02 11:00'), 'points_used' => 420]);

        $other = $this->business($this->owner(), ['name' => 'Elsewhere', 'tenant_id' => 7]);
        $this->order($other, $this->store($other, 'ELSE-1', ['name' => 'Elsewhere Outlet']));

        $this->list()->assertOk()
            ->assertSeeInOrder(['#'.$newer->number, '#'.$free->number, '#'.$older->number])
            ->assertSeeInOrder(['2 Dec, 13:05', 'Bangsar', 'Dine in', 'Table 12', 'Member', "Touch 'n Go eWallet", 'RM 4.87', 'Placed'])
            ->assertSeeInOrder(['2 Dec, 11:00', 'Pick up', 'Guest', 'Nothing to pay', 'RM 0.00', 'Paid'])
            ->assertSeeInOrder(['2 Dec, 09:15', 'Pick up', 'Guest', 'Credit / Debit card', 'RM 33.87', 'Paid'])
            ->assertSee(route('portal.orders.show', $newer->number))
            ->assertDontSee('Elsewhere Outlet');
    }

    public function test_the_dates_are_malaysia_dates(): void
    {
        $late = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-12-01 23:30')]);
        $early = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-12-02 00:30')]);

        $this->list(['from' => '2026-12-01', 'to' => '2026-12-01'])->assertOk()
            ->assertSee('#'.$late->number.'<', false)->assertDontSee('#'.$early->number.'<', false);
        $this->list(['from' => '2026-12-02', 'to' => '2026-12-02'])->assertOk()
            ->assertSee('#'.$early->number.'<', false)->assertDontSee('#'.$late->number.'<', false);
    }

    public function test_the_default_is_the_last_7_days_and_a_malformed_date_falls_back_to_it(): void
    {
        $in = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-11-26 00:00')]);
        $out = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-11-25 23:59')]);

        foreach ([[], ['from' => '2026-13-45'], ['from' => 'yesterday', 'to' => '2 Dec']] as $query) {
            $this->list($query)->assertOk()
                ->assertSee('value="2026-11-26"', false)->assertSee('value="2026-12-02"', false)
                ->assertSee('#'.$in->number.'<', false)->assertDontSee('#'.$out->number.'<', false);
        }
    }

    public function test_it_filters_by_status(): void
    {
        $paid = $this->order($this->business, $this->store);
        $placed = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);

        $this->list(['status' => 'paid'])->assertSee('#'.$paid->number.'<', false)->assertDontSee('#'.$placed->number.'<', false);
        $this->list(['status' => 'placed'])->assertSee('#'.$placed->number.'<', false)->assertDontSee('#'.$paid->number.'<', false);
        // Not a state: all of them.
        $this->list(['status' => 'lost'])->assertSee('#'.$paid->number.'<', false)->assertSee('#'.$placed->number.'<', false);
    }

    public function test_it_filters_by_store_removed_ones_included(): void
    {
        $removed = $this->store($this->business, 'OUT-2', ['name' => 'Cheras']);
        $here = $this->order($this->business, $this->store);
        $there = $this->order($this->business, $removed);
        $removed->delete();

        $this->list(['store' => $removed->id])->assertOk()
            ->assertSee('Cheras (removed)')
            ->assertSee('#'.$there->number.'<', false)->assertDontSee('#'.$here->number.'<', false);

        // Another business's store: ignored.
        $other = $this->business($this->owner(), ['tenant_id' => 7]);
        $this->list(['store' => $this->store($other, 'ELSE-1')->id])
            ->assertSee('#'.$there->number.'<', false)->assertSee('#'.$here->number.'<', false);
    }

    public function test_a_number_finds_the_one_order_whatever_the_dates(): void
    {
        $old = $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-10-01 12:00')]);
        $recent = $this->order($this->business, $this->store);

        $this->list(['number' => (string) $old->number, 'from' => '2026-12-01'])->assertOk()
            ->assertSee('#'.$old->number.'<', false)->assertDontSee('#'.$recent->number.'<', false);
        $this->list(['number' => '#'.$old->number])->assertSee('#'.$old->number.'<', false);
        $this->list(['number' => '99'])->assertOk()->assertSee('No order #99 here.');
    }

    public function test_no_orders_in_the_dates(): void
    {
        $this->list()->assertOk()
            ->assertSee('No orders in these dates.')
            ->assertSee('name="from"', false);
    }

    public function test_26_orders_make_two_pages_and_the_filters_stay_in_the_links(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $this->order($this->business, $this->store, attributes: ['placed_at' => $this->at('2026-12-02 08:00')->addMinutes($i)]);
        }

        $first = $this->list(['status' => 'paid', 'store' => $this->store->id, 'junk' => 'x'])->assertOk()
            ->assertSee('#26<', false)->assertSee('#2<', false)->assertDontSee('#1<', false);
        $next = route('portal.orders.index', ['from' => '2026-11-26', 'to' => '2026-12-02', 'status' => 'paid', 'store' => $this->store->id, 'page' => 2]);
        $first->assertSee('href="'.e($next).'" rel="next"', false);

        $this->actingAs($this->owner)->get($next)->assertOk()
            ->assertSee('#1<', false)->assertDontSee('#2<', false)->assertSee('rel="prev"', false);
    }

    public function test_the_order_page_shows_its_lines_and_totals(): void
    {
        $order = $this->order($this->business, $this->store, attributes: [
            'placed_at' => $this->at('2026-12-02 13:05'), 'member_id' => 'mbr_01HZX5K9Q2ABCDEFGH',
        ]);
        $order->lines()->first()->forceFill(['options' => ['Extra sambal', 'No egg']])->save();

        $this->actingAs($this->owner)->get(route('portal.orders.show', $order->number))->assertOk()
            ->assertSee('Order #'.$order->number)
            ->assertSee('Placed 2 Dec 2026, 13:05')
            ->assertSeeInOrder(['Bangsar', 'OUT-1', 'Pick up', 'Credit / Debit card', 'Member', 'mbr_01HZX5K9Q2ABCDEFGH', $order->uuid])
            ->assertSeeInOrder(['Nasi Lemak', 'Extra sambal, No egg', '2', 'RM 12.50', 'RM 25.00', 'Teh Tarik', '1', 'RM 4.20', 'RM 4.20'])
            ->assertSeeInOrder(['Subtotal', 'RM 29.20', 'Service charge', 'RM 2.92', 'SST', 'RM 1.75', 'Total', 'RM 33.87'])
            ->assertDontSee('Points discount');
    }

    public function test_the_order_page_shows_the_points_used(): void
    {
        $order = $this->order($this->business, $this->store, attributes: ['points_used' => 2400]);

        $this->actingAs($this->owner)->get(route('portal.orders.show', $order->number))->assertOk()
            ->assertSeeInOrder(['Subtotal', 'RM 29.20', 'Points discount', '2,400 points', '−RM 24.00', 'Service charge', 'RM 0.52', 'SST', 'RM 0.31', 'Total', 'RM 6.03']);
    }

    public function test_the_cdp_card_says_why_there_is_no_event(): void
    {
        $placed = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);
        $paid = $this->order($this->business, $this->store);

        $this->actingAs($this->owner)->get(route('portal.orders.show', $placed->number))->assertSee('Reported to the CDP once paid.');
        $this->actingAs($this->owner)->get(route('portal.orders.show', $paid->number))
            ->assertSee('Not reported: this business was not on the CDP when it was paid.');
    }

    public function test_the_cdp_card_shows_where_each_event_stands(): void
    {
        $sent = $this->order($this->business, $this->store);
        $this->completion($sent, CdpEventStatus::Sent, ['sent_at' => $this->at('2026-12-02 14:05')]);
        $this->show($sent)->assertSeeInOrder(['Completed', 'The CDP has it (2 Dec, 14:05).', 'Sent']);

        $pending = $this->order($this->business, $this->store);
        $this->completion($pending, CdpEventStatus::Pending, ['attempts' => 3, 'next_attempt_at' => $this->at('2026-12-02 14:20')]);
        $this->show($pending)->assertSeeInOrder(['Completed', 'Waiting to reach the CDP (tried 3 times, next at 2 Dec, 14:20).', 'Waiting']);

        $rejected = $this->order($this->business, $this->store);
        $this->completion($rejected, CdpEventStatus::Rejected, ['last_error' => ['code' => 'schema_invalid', 'errors' => []]]);
        $this->show($rejected)->assertSeeInOrder(['Completed', 'The CDP refused it: schema_invalid. Genie support must fix it.', 'Refused']);
    }

    public function test_a_follow_up_event_waits_for_the_completion(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order, CdpEventStatus::Pending, ['attempts' => 1]);
        $this->followUp($order, 'OrderVoided');

        $this->show($order)->assertSeeInOrder([
            'Completed', 'Waiting to reach the CDP (tried 1 time,',
            'Voided', "Waits for the order's completion to reach the CDP.",
        ]);

        // Once the completion is sent, it waits its own turn.
        $order->cdpEvents()->where('event_type', 'OrderCompleted')->update(['status' => 'sent', 'sent_at' => now()]);
        $this->show($order)->assertSeeInOrder(['Voided', 'Goes to the CDP within a minute.']);
    }

    public function test_another_business_order_is_not_found(): void
    {
        $other = $this->business($this->owner(), ['tenant_id' => 7]);
        $theirs = $this->order($other, $this->store($other, 'ELSE-1'));
        $this->order($this->business, $this->store);

        $this->actingAs($this->owner)->get(route('portal.orders.show', 2))->assertNotFound();
        $this->actingAs($this->owner)->get('/orders/'.$theirs->number.'x')->assertNotFound();
        $this->actingAs($this->owner)->get(route('portal.orders.show', 1))->assertOk();
    }

    public function test_the_order_page_links_back_to_the_list_with_its_filters(): void
    {
        $order = $this->order($this->business, $this->store);
        $query = ['from' => '2026-11-01', 'to' => '2026-12-02', 'status' => 'paid'];

        $this->list($query)->assertSee(e(route('portal.orders.show', ['number' => $order->number] + $query)), false);
        $this->actingAs($this->owner)->get(route('portal.orders.show', ['number' => $order->number] + $query))
            ->assertSee('href="'.e(route('portal.orders.index', $query)).'" class="od-back"', false);
    }

    public function test_a_guest_is_sent_to_log_in(): void
    {
        $order = $this->order($this->business, $this->store);

        $this->get(route('portal.orders.index'))->assertRedirect(route('portal.login'));
        $this->get(route('portal.orders.show', $order->number))->assertRedirect(route('portal.login'));
    }

    private function show(Order $order): TestResponse
    {
        return $this->actingAs($this->owner)->get(route('portal.orders.show', $order->number))->assertOk();
    }

    /** A void or refund row, as E2/E3 will record one. */
    private function followUp(Order $order, string $type): CdpEvent
    {
        $eventId = Uuid::uuid4()->toString();

        return CdpEvent::query()->forceCreate([
            'event_id' => $eventId, 'order_id' => $order->id, 'tenant_id' => '3', 'event_type' => $type,
            'payload' => ['event_id' => $eventId, 'event_type' => $type], 'status' => CdpEventStatus::Pending,
            'attempts' => 0, 'next_attempt_at' => now(),
        ]);
    }
}

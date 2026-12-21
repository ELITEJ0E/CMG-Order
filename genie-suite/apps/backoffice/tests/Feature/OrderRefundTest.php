<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Store;
use App\Models\User;
use App\Orders\OrderChanged;
use App\Orders\RefundOrder;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesOrders;
use Tests\Concerns\UsesApiSchema;
use Tests\TestCase;

/**
 * Staff record a refund of a paid order from its page, by items or by an amount:
 * money they gave back themselves. The portal writes the refund, its lines, the
 * order's `refunded` and, for a reported order, an OrderRefunded row in
 * `cdp_events` for the API to send.
 *
 * The cart is 2 × Nasi Lemak (12.50) + Teh Tarik (4.20): subtotal 2920, total
 * 3387. One Nasi Lemak's share is 1450, two 2900, the Teh Tarik 487.
 */
class OrderRefundTest extends TestCase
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

    /** @return array{0: int, 1: int} the order's Nasi Lemak and Teh Tarik line IDs */
    private function lineIds(Order $order): array
    {
        return $order->lines()->pluck('id')->all();
    }

    /**
     * Refund by items.
     *
     * @param  array<int, int>  $lines  order line ID => units
     * @param  array<string, mixed>  $form  what else to post, over the defaults
     */
    private function byItems(Order $order, array $lines, ?int $amount, array $form = []): TestResponse
    {
        return $this->refund($order, $form + [
            'mode' => 'items', 'lines' => $lines, 'items_amount' => $amount,
            'refund_id' => (string) Str::uuid(), 'reason' => 'Sold out', 'confirm' => '1',
        ]);
    }

    /**
     * Refund by an amount (RM).
     *
     * @param  array<string, mixed>  $form
     */
    private function byAmount(Order $order, ?string $rm, array $form = []): TestResponse
    {
        return $this->refund($order, $form + [
            'mode' => 'amount', 'amount' => $rm, 'refund_id' => (string) Str::uuid(), 'reason' => 'Cold food', 'confirm' => '1',
        ]);
    }

    /** @param  array<string, mixed>  $form */
    private function refund(Order $order, array $form): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('portal.orders.show', $order->number))
            ->post(route('portal.orders.refunds.store', $order->number), array_filter($form, fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> the order's latest OrderRefunded payload */
    private function lastEvent(): array
    {
        return CdpEvent::query()->where('event_type', 'OrderRefunded')->orderByDesc('id')->firstOrFail()->payload;
    }

    /** Nothing was recorded on the order (it has its completion only). */
    private function assertNothingRecorded(Order $order, int $refunded = 0, int $refunds = 0): void
    {
        $this->assertSame($refunds, OrderRefund::query()->count());
        $this->assertSame($refunded, $order->fresh()->refunded);
        $this->assertSame($refunds, CdpEvent::query()->where('event_type', 'OrderRefunded')->count());
    }

    public function test_one_nasi_lemak_then_everything_left_by_items(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        // Linked to another Tenant since: the refunds still go where the completion went.
        $this->business->forceFill(['tenant_id' => 7])->save();
        [$nasi, $teh] = $this->lineIds($order);
        $first = (string) Str::uuid();

        $this->byItems($order, [$nasi => 1, $teh => 0], 1450, ['refund_id' => $first, 'reason' => '  Sold out  '])
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', "Refund of RM 14.50 recorded on order #{$order->number}.");

        $order->refresh();
        $this->assertSame([OrderStatus::Paid, 1450, 'part_refunded', 1937], [$order->status, $order->refunded, $order->state(), $order->left()]);
        $refund = OrderRefund::query()->sole();
        $this->assertSame([$order->id, $first, 1450, 'Sold out', 'manual', $this->owner->id],
            [$refund->order_id, $refund->uuid, $refund->amount, $refund->reason, $refund->method, $refund->refunded_by]);
        $this->assertTrue(CarbonImmutable::now()->equalTo($refund->refunded_at));
        $this->assertSame([[$nasi, 1, 1450]], $refund->lines->map(fn ($l) => [$l->order_line_id, $l->qty, $l->amount])->all());

        $row = CdpEvent::query()->where('event_type', 'OrderRefunded')->sole();
        $this->assertSame([PosEvents::refundedId($order->uuid, $first), $order->id, '3', CdpEventStatus::Pending, 0],
            [$row->event_id, $row->order_id, $row->tenant_id, $row->status, $row->attempts]);
        $this->assertTrue(CarbonImmutable::now()->equalTo($row->next_attempt_at));
        $this->assertSame([
            'event_id' => PosEvents::refundedId($order->uuid, $first),
            'event_type' => 'OrderRefunded',
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => '2026-12-02T06:00:00+00:00',
            'producer' => 'genie-mini-program',
            'data' => [
                'pos_order_id' => $order->uuid,
                'order_version' => 2,
                'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1450]],
                'refund_total' => 1450,
            ],
        ], $row->payload);

        $this->show($order)->assertOk()
            ->assertSee('<span class="od-badge info">Part refunded</span>', false)
            ->assertSee('Left to refund: <strong>RM 19.37</strong>', false)
            ->assertSee('Record refund')
            ->assertDontSee('Void order');

        // "Refund everything left": the other Nasi Lemak and the Teh Tarik.
        $this->travel(10)->minutes();
        $this->byItems($order, [$nasi => 1, $teh => 1], 1937)->assertSessionHasNoErrors()
            ->assertSessionHas('status', "Refund of RM 19.37 recorded on order #{$order->number}.");

        $order->refresh();
        $this->assertSame([OrderStatus::Refunded, 3387, 'refunded', 0], [$order->status, $order->refunded, $order->state(), $order->left()]);
        $this->assertSame([
            'pos_order_id' => $order->uuid,
            'order_version' => 3,
            'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1450], ['line_id' => '2', 'qty' => 1, 'amount' => 487]],
            'refund_total' => 1937,
        ], $this->lastEvent()['data']);
        $this->assertSame('2026-12-02T06:10:00+00:00', $this->lastEvent()['occurred_at']);

        $this->show($order)->assertOk()
            ->assertSee('<span class="od-badge muted">Refunded</span>', false)
            ->assertDontSee('Record refund')
            ->assertDontSee('Void order')
            ->assertSeeInOrder(['Total', 'RM 33.87', 'Refunded', '−RM 33.87', 'Kept', 'RM 0.00'])
            ->assertSeeInOrder(['Refunds', 'RM 14.50', '2 Dec 2026, 14:00', '1 × Nasi Lemak', 'Sold out · by Aisyah',
                'RM 19.37', '2 Dec 2026, 14:10', '1 × Nasi Lemak, 1 × Teh Tarik'])
            ->assertSeeInOrder(['Completed', 'Refunded RM 14.50', 'Goes to the CDP within a minute.', 'Refunded RM 19.37']);
    }

    public function test_by_amount_then_items_for_everything_takes_exactly_what_is_left(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        [$nasi, $teh] = $this->lineIds($order);

        $this->byAmount($order, '5.00')->assertSessionHasNoErrors()->assertSessionHas('status', "Refund of RM 5.00 recorded on order #{$order->number}.");

        $this->assertSame(500, $order->fresh()->refunded);
        $this->assertSame([], OrderRefund::query()->sole()->lines->all());
        $this->assertSame(['pos_order_id' => $order->uuid, 'order_version' => 2, 'lines' => [], 'refund_total' => 500], $this->lastEvent()['data']);

        // Every unit: what is left (2887), not the shares' sum (3387).
        $this->byItems($order, [$nasi => 2, $teh => 1], 3387)->assertSessionHasErrors(
            ['items_amount' => 'This refund comes to RM 28.87. Check it, and confirm again.'], null, 'refund');
        $this->byItems($order, [$nasi => 2, $teh => 1], 2887)->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame([OrderStatus::Refunded, 3387], [$order->status, $order->refunded]);
        $this->assertSame([
            'pos_order_id' => $order->uuid,
            'order_version' => 3,
            'lines' => [['line_id' => '1', 'qty' => 2, 'amount' => 2900], ['line_id' => '2', 'qty' => 1, 'amount' => 487]],
            'refund_total' => 2887,
        ], $this->lastEvent()['data']);

        $this->show($order)->assertSeeInOrder(['Refunds', 'RM 5.00', 'Amount only', 'Cold food', 'RM 28.87', '2 × Nasi Lemak, 1 × Teh Tarik']);
    }

    public function test_a_points_orders_share_is_of_what_was_paid_and_line_ids_are_positions(): void
    {
        // An earlier order, so this one's lines aren't IDs 1 and 2.
        $this->order($this->business, $this->store);
        $order = $this->order($this->business, $this->store, attributes: ['points_used' => 2400, 'member_id' => 'mbr_01HZX']);
        $this->completion($order);
        [$nasi] = $this->lineIds($order);
        $this->assertSame(603, $order->total);
        $this->assertGreaterThan(2, $nasi);

        $this->show($order)->assertSee("Your customer's Member keeps points only on what they kept, and gets back that share of the points they used.", false);
        $this->byItems($order, [$nasi => 1], 258)->assertSessionHasNoErrors();

        $this->assertSame(258, $order->fresh()->refunded);
        $this->assertSame([['line_id' => '1', 'qty' => 1, 'amount' => 258]], $this->lastEvent()['data']['lines']);
    }

    public function test_an_amount_not_confirmed_records_nothing_and_comes_back_with_the_servers_figure(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        [$nasi, $teh] = $this->lineIds($order);
        $message = 'This refund comes to RM 14.50. Check it, and confirm again.';

        $this->byItems($order, [$nasi => 1, $teh => 0], 1449)->assertSessionHasErrors(['items_amount' => $message], null, 'refund');
        // No script: no amount posted.
        $this->byItems($order, [$nasi => 1, $teh => 0], null)
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHasErrors(['items_amount' => $message], null, 'refund')
            ->assertSessionHasInput('items_amount', 1450)
            ->assertSessionMissing('_old_input.confirm');
        $this->assertNothingRecorded($order);

        $this->followingRedirects()->byItems($order, [$nasi => 1, $teh => 0], null)->assertOk()
            ->assertSee('<div class="od-alert err" role="alert">'.$message.'</div>', false)
            ->assertSee('<input type="hidden" name="items_amount" value="1450">', false)
            ->assertSee('I have given <strong data-refund-say>RM 14.50</strong> back to the customer myself.', false)
            ->assertSee('name="lines['.$nasi.']" value="1"', false)
            ->assertSee('value="Sold out"', false)
            // The Void card doesn't take the Refund form's input.
            ->assertSee('<input id="void-reason" type="text" name="reason" value=""', false);

        // Confirmed as the server worked it out.
        $this->byItems($order, [$nasi => 1, $teh => 0], 1450)->assertSessionHasNoErrors();
        $this->assertSame(1450, $order->fresh()->refunded);
    }

    public function test_what_is_refused_records_nothing(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        [$nasi, $teh] = $this->lineIds($order);
        $other = $this->order($this->business, $this->store);
        [$otherLine] = $this->lineIds($other);

        $this->byItems($order, [$nasi => 3, $teh => 0], 4350)->assertSessionHasErrors(["lines.{$nasi}" => 'Only 2 left to refund.'], null, 'refund');
        $this->byItems($order, [$nasi => 0, $teh => 0], 0)->assertSessionHasErrors(['lines' => 'Choose at least one item to refund.'], null, 'refund');
        $this->byItems($order, [], null)->assertSessionHasErrors(['lines' => 'Choose at least one item to refund.'], null, 'refund');
        $this->byItems($order, [$otherLine => 1], 1450)->assertSessionHasErrors(['lines' => "Choose from this order's items."], null, 'refund');
        $this->byItems($order, [$nasi => -1], 0)->assertSessionHasErrors(["lines.{$nasi}"], null, 'refund');
        $this->byItems($order, [$nasi => 'one'], 0)->assertSessionHasErrors(["lines.{$nasi}"], null, 'refund');
        $this->byItems($order, [$nasi => 1], 1450, ['mode' => 'all'])->assertSessionHasErrors('mode', null, 'refund');
        $this->byItems($order, [$nasi => 1], 1450, ['refund_id' => 'not-a-uuid'])->assertSessionHasErrors('refund_id', null, 'refund');

        $this->byAmount($order, '33.88')->assertSessionHasErrors(['amount' => 'At most RM 33.87 is left to refund.'], null, 'refund');
        $this->byAmount($order, '0')->assertSessionHasErrors(['amount' => 'Enter an amount above RM 0.00.'], null, 'refund');
        $this->byAmount($order, '0.00')->assertSessionHasErrors(['amount' => 'Enter an amount above RM 0.00.'], null, 'refund');
        foreach (['abc', '1.234', '-5', '12,50', 'RM5'] as $rm) {
            $this->byAmount($order, $rm)->assertSessionHasErrors(['amount' => 'Enter an amount in RM, such as 12.50.'], null, 'refund');
        }
        $this->byAmount($order, null)->assertSessionHasErrors(['amount' => 'Enter the amount you gave back.'], null, 'refund');

        $this->byAmount($order, '5', ['reason' => ''])->assertSessionHasErrors('reason', null, 'refund');
        $this->byAmount($order, '5', ['reason' => 'no'])->assertSessionHasErrors('reason', null, 'refund');
        $this->byAmount($order, '5', ['confirm' => '0'])->assertSessionHasErrors(['confirm' => 'Tick the box to confirm.'], null, 'refund');

        $this->assertNothingRecorded($order);

        // Once part refunded, only what is left of a line.
        $this->byItems($order, [$nasi => 1], 1450)->assertSessionHasNoErrors();
        $this->byItems($order, [$nasi => 2], 2900)->assertSessionHasErrors(["lines.{$nasi}" => 'Only 1 left to refund.'], null, 'refund');
        $this->byAmount($order, '19.38')->assertSessionHasErrors(['amount' => 'At most RM 19.37 is left to refund.'], null, 'refund');
        $this->assertNothingRecorded($order, 1450, 1);

        $this->followingRedirects()->byItems($order, [$nasi => 2], 2900)->assertOk()
            ->assertSee('Only 1 left to refund.')
            ->assertSee('class="has-error"', false);
    }

    public function test_the_same_refund_posted_twice_records_one(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->completion($order);
        [$nasi] = $this->lineIds($order);
        $id = (string) Str::uuid();

        $this->byItems($order, [$nasi => 1], 1450, ['refund_id' => $id])->assertSessionHas('status', "Refund of RM 14.50 recorded on order #{$order->number}.");
        $this->byItems($order, [$nasi => 1], 1450, ['refund_id' => $id])
            ->assertRedirect(route('portal.orders.show', $order->number))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'This refund was recorded already.');
        $this->assertNothingRecorded($order, 1450, 1);

        // On another order: refused.
        $other = $this->order($this->business, $this->store);
        [$otherNasi] = $this->lineIds($other);
        $this->byItems($other, [$otherNasi => 1], 1450, ['refund_id' => $id])->assertStatus(422);
        $this->assertSame(0, $other->fresh()->refunded);
    }

    public function test_an_order_with_nothing_paid_or_closed_offers_no_refund(): void
    {
        $free = $this->order($this->business, $this->store, ['Teh Tarik' => 1], ['points_used' => 420, 'member_id' => 'mbr_01HZX']);
        $this->assertSame(0, $free->total);
        $this->show($free)->assertSee('Void order')->assertDontSee('Record refund');
        $this->byAmount($free, '1.00')->assertSessionHasErrors(['order' => "This order can't be refunded."]);

        $voided = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Voided, 'voided_at' => CarbonImmutable::now()]);
        $cancelled = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Cancelled, 'cancelled_at' => CarbonImmutable::now()]);
        $refunded = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Refunded, 'refunded' => 3387]);
        $placed = $this->order($this->business, $this->store, attributes: ['status' => OrderStatus::Placed]);
        foreach (['voided' => $voided, 'cancelled' => $cancelled, 'refunded' => $refunded, 'placed' => $placed] as $state => $closed) {
            $this->show($closed)->assertOk()->assertDontSee('Record refund');
            $this->byAmount($closed, '1.00')->assertSessionHasErrors(['order' => "This order is now {$state}."]);
        }

        $this->assertSame(0, OrderRefund::query()->count());
    }

    public function test_a_refund_of_an_order_closed_meanwhile_is_refused(): void
    {
        $order = $this->order($this->business, $this->store);
        // The page was drawn while it was paid; it is voided before the refund's transaction locks it.
        $order->forceFill(['status' => OrderStatus::Voided])->save();

        $this->expectException(OrderChanged::class);
        $this->expectExceptionMessage('This order is now voided.');
        try {
            app(RefundOrder::class)->handle($order, $this->owner, (string) Str::uuid(), [], 500, 'Cold food');
        } finally {
            $this->assertSame(0, OrderRefund::query()->count());
        }
    }

    public function test_a_part_refunded_order_is_not_voided(): void
    {
        $order = $this->order($this->business, $this->store);
        $this->byAmount($order, '5.00')->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post(route('portal.orders.void', $order->number), ['reason' => 'Entered twice', 'confirm' => '1'])
            ->assertSessionHasErrors(['order' => 'This order is now part refunded.']);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_an_order_never_reported_is_refunded_with_no_event(): void
    {
        $order = $this->order($this->business, $this->store);

        $this->byAmount($order, '33.87')->assertSessionHasNoErrors();

        $this->assertSame([OrderStatus::Refunded, 3387], [$order->fresh()->status, $order->fresh()->refunded]);
        $this->assertSame(1, OrderRefund::query()->count());
        $this->assertSame(0, CdpEvent::query()->count());
    }

    public function test_the_refund_card_carries_what_the_page_works_the_shares_out_with(): void
    {
        $order = $this->order($this->business, $this->store);
        [$nasi, $teh] = $this->lineIds($order);

        $page = $this->show($order)->assertOk()
            ->assertSee('Left to refund: <strong>RM 33.87</strong>', false)
            ->assertSee('data-total="3387" data-subtotal="2920" data-left="3387"', false)
            ->assertSee('data-unit="1250" data-left="2"', false)
            ->assertSee('data-unit="420" data-left="1"', false)
            ->assertSee('name="lines['.$nasi.']"', false)
            ->assertSee('name="lines['.$teh.']"', false)
            ->assertSee('Refund items')
            ->assertSee('Refund an amount')
            ->assertSee('Refund everything left')
            ->assertSee('I have given <strong data-refund-say>this refund</strong> back to the customer myself.', false)
            ->assertDontSee("Your customer's Member keeps points", false);
        preg_match('/name="refund_id" value="([^"]+)"/', $page->getContent(), $m);
        $this->assertTrue(Str::isUuid($m[1] ?? ''));
        // A new one each time the page is drawn.
        $this->show($order)->assertDontSee('value="'.$m[1].'"', false);

        $this->byItems($order, [$nasi => 2], 2900)->assertSessionHasNoErrors();
        $this->show($order)
            ->assertSee('data-unit="1250" data-left="0" disabled', false)
            ->assertSeeInOrder(['<th class="num">Refunded</th>', 'Nasi Lemak', '<td class="num">2</td>', '<td class="num">2</td>'], false);
    }

    public function test_the_list_finds_part_refunded_and_refunded_orders(): void
    {
        $paid = $this->order($this->business, $this->store);
        $part = $this->order($this->business, $this->store);
        $full = $this->order($this->business, $this->store);
        $this->byAmount($part, '5.00')->assertSessionHasNoErrors();
        $this->byAmount($full, '33.87')->assertSessionHasNoErrors();
        $list = fn (string $status) => $this->actingAs($this->owner)->get(route('portal.orders.index', ['status' => $status]))->assertOk();
        $row = fn (Order $order) => '>#'.$order->number.'</a>';

        $list('paid')->assertSee($row($paid), false)->assertDontSee($row($part), false)->assertDontSee($row($full), false)
            ->assertSeeInOrder(['>Paid</option>', '>Part refunded</option>', '>Refunded</option>', '>Voided</option>', '>Cancelled</option>'], false);
        $list('part_refunded')->assertSee($row($part), false)->assertDontSee($row($paid), false)->assertDontSee($row($full), false)
            ->assertSee('<option value="part_refunded" selected>Part refunded</option>', false)
            ->assertSee('<span class="od-badge info">Part refunded</span>', false);
        $list('refunded')->assertSee($row($full), false)->assertDontSee($row($paid), false)->assertDontSee($row($part), false)
            ->assertSee('<span class="od-badge muted">Refunded</span>', false);
    }

    public function test_the_list_filters_come_back_with_the_order(): void
    {
        $order = $this->order($this->business, $this->store);
        $filters = ['status' => 'paid', 'store' => $this->store->id];

        $this->actingAs($this->owner)->get(route('portal.orders.show', ['number' => $order->number] + $filters))
            ->assertSee('action="'.e(route('portal.orders.refunds.store', ['number' => $order->number] + $filters)).'"', false);
        $this->actingAs($this->owner)->post(route('portal.orders.refunds.store', ['number' => $order->number] + $filters), [
            'mode' => 'amount', 'amount' => '5', 'refund_id' => (string) Str::uuid(), 'reason' => 'Cold food', 'confirm' => '1',
        ])->assertRedirect(route('portal.orders.show', ['number' => $order->number] + $filters));
        $this->assertSame(500, $order->fresh()->refunded);
    }

    public function test_another_owners_order_is_not_found(): void
    {
        $other = $this->business($this->owner(), ['tenant_id' => 7]);
        $order = $this->order($other, $this->store($other, 'ELSE-1'), attributes: ['number' => 50]);

        $this->byAmount($order, '5.00')->assertNotFound();
        $this->assertSame(0, $order->fresh()->refunded);
    }

    public function test_a_guest_is_sent_to_log_in(): void
    {
        $order = $this->order($this->business, $this->store);

        $this->post(route('portal.orders.refunds.store', $order->number), [
            'mode' => 'amount', 'amount' => '5', 'refund_id' => (string) Str::uuid(), 'reason' => 'Cold food', 'confirm' => '1',
        ])->assertRedirect(route('portal.login'));
        $this->assertSame(0, $order->fresh()->refunded);
    }
}

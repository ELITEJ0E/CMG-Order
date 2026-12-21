<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Cdp\CdpClient;
use App\Cdp\MemberTokens;
use App\Cdp\OrderEvents;
use App\Cdp\PointsTerms;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Order;
use App\Models\Store;
use App\Orders\HeldPoints;
use App\Orders\MarkOrderPaid;
use App\Orders\OrderPoints;
use App\Orders\OrderPricer;
use App\Orders\PaymentRules;
use App\Orders\PointsRefused;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\OrderStatus;
use Genie\Shared\Enums\PaymentChannel;
use Genie\Shared\Enums\ServiceType;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An order the mini program placed. It is stored, priced by the API from the
 * store's menu (OrderPricer); the browser's prices and charges are only kept as
 * `client_total`, and a difference is logged. Once it is paid, it is reported
 * to Genie's CDP as completed, so its Member earns points on it (the CDP's
 * OrderCompleted v1, POST /events): recorded with the order (OrderEvents), sent
 * once it is stored, and again by `php artisan cdp:deliver` until the CDP takes it.
 *
 *   POST /v1/businesses/{business}/orders
 *        Authorization: Bearer <Member Token>   (optional: a guest orders without)
 *        { order_id, store?, service_type?, table?, payment?, points?,
 *          lines: [{ item_id, title, qty, price, options?: [option name] }],
 *          charges?: [{ label, amount }] }        amounts in ringgit
 *     → 201 { data: { order_id, number, status: 'placed'|'paid', member: bool, paid: bool, reported: bool,
 *                     totals: { subtotal, points_discount, service_charge, tax, total },   in sen
 *                     points: null | { used, discount } } }
 *
 * `order_id` is kept lowercase. `store` is the store's `store_id` or `code` (the
 * first store when none). A line names its menu item by `id` and its options by
 * name; one the store does not sell, or an option the item does not have, is
 * refused (422). The table is kept for a dine-in order only.
 *
 * `points` is a signed-in Member's choice to spend points as money off (the CDP
 * contract, §3.2): the quote's `offer.points`. Genie's CDP holds them on the
 * order before it is stored (OrderPoints::hold), and its `discount` comes off the
 * subtotal; service charge and SST are worked out on what is left. The order is
 * only taken when something will see it paid (PaymentRules::takesPoints); until
 * then, it is refused, never placed without the points:
 *
 *   401 signed_out              no valid Member Token of the Tenant, or no such Member
 *   409 points_off              not on the CDP, or the Tenant's points are not spent here
 *   409 points_changed          fewer points now (+ points_available), or the order no
 *                               longer takes them (+ max_points when the CDP says)
 *   409 points_not_at_counter   paying at the counter (nothing sees it paid yet)
 *   409 points_whole_order_only online, with something left to pay and nothing to see it paid
 *   503 points_unavailable      the CDP failing or busy
 *       → { problem, message, …extra }   `message` is for the customer
 *
 * A hold whose order is not stored (refused after it, a race lost, a failure) is
 * given back. A paid order's holds are spent: its OrderCompleted lists them
 * (MarkOrderPaid). An order without `points` is placed as before.
 *
 *   POST /v1/businesses/{business}/orders/quote
 *        Authorization: Bearer <Member Token>   (optional)
 *        { store?, service_type?, lines: [{ item_id, qty, options? }] }   a line's title and price are ignored
 *     → 200 { data: { totals: { subtotal, points_discount, service_charge, tax, total },
 *                     charges: [{ label, rate, amount }],
 *                     points: null | { available, unit: { points, value, min_units },
 *                                      offer: null | { points, discount, counter, totals, charges },
 *                                      reason: null | not_enough_points | order_too_small | whole_order_only | nothing_to_pay } } }
 *
 * The cart's bill, priced as placing prices it, and for a signed-in Member the
 * most points it takes as money off (OrderPoints::offer()) and the bill with
 * them; `counter` is whether that order may be paid at the counter. Nothing is
 * held or stored. `points` is null for a guest, a business not on the CDP, a
 * Tenant whose points are not spent here (PointsTerms), or the CDP failing: the
 * bill stands alone. Refusals are those of placing (422, 404).
 *
 * Placed again with the same `order_id`, the stored order is the answer (200),
 * unchanged, whatever the request says; nothing is held or sent to the CDP again.
 * An order with `points` is placed by one request at a time: one sent again while
 * the first is still placing it waits, then answers the order the first stored
 * (or places it, the first having failed); 503 points_unavailable if it waits
 * longer than placing can take.
 *
 * `reported` is whether the CDP has the order's OrderCompleted now: false for an
 * order not paid, of a business not on the CDP, or whose event is still pending
 * (cdp:deliver sends it) or was rejected (logged).
 *
 * The Member is the one the token names, checked against the CDP's published
 * keys (MemberTokens); a token that is not a valid one for the business's
 * Tenant orders as a walk-in. The order is reported by its event ID, derived
 * from `order_id`, so reporting it again is a duplicate.
 *
 * Interim, until orders are paid through a gateway: only an order paid as it is
 * placed (PaymentRules::paidOnPlacement(), then MarkOrderPaid) is reported; one
 * paid at the counter is never reported, as nothing records that it was paid.
 */
class OrderController extends Controller
{
    /** A cart, as both placing and quoting take it. Public so the API docs (Scramble) can read it. */
    public const CART_RULES = [
        'store' => ['nullable', 'string', 'max:32'],
        'service_type' => ['nullable', 'string', 'max:30'],
        'lines' => ['required', 'array', 'min:1', 'max:100'],
        'lines.*.item_id' => ['required', 'integer', 'min:1'],
        'lines.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
        'lines.*.options' => ['nullable', 'array', 'max:30'],
        'lines.*.options.*' => ['required', 'string', 'max:255'],
    ];

    public function __construct(
        private readonly CdpClient $cdp,
        private readonly MemberTokens $tokens,
        private readonly OrderPricer $pricer,
        private readonly OrderEvents $events,
        private readonly PaymentRules $rules,
        private readonly PointsTerms $terms,
        private readonly OrderPoints $points,
        private readonly MarkOrderPaid $markPaid,
    ) {
    }

    public function quote(Request $request, string $business): JsonResponse
    {
        $model = Business::query()->where('slug', $business)->firstOrFail();
        $data = $request->validate(self::CART_RULES);

        $store = $this->storeFor($model, $data);
        $priced = $this->pricer->price($store, $data['lines']);
        $bill = $this->pricer->bill($store, $priced['subtotal']);
        $charges = $bill['charges'];
        unset($bill['charges']);

        return response()->json(['data' => [
            'totals' => $bill,
            'charges' => $charges,
            'points' => $this->quotePoints($request, $model, $store, $priced['subtotal']),
        ]]);
    }

    public function store(Request $request, string $business): JsonResponse
    {
        $model = Business::query()->where('slug', $business)->firstOrFail();
        $data = $request->validate(self::CART_RULES + [
            'order_id' => ['required', 'uuid'],
            'table' => ['nullable', 'string', 'max:20'],
            'payment' => ['nullable', 'string', 'max:30'],
            'points' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'lines.*.title' => ['required', 'string', 'max:100'],
            'lines.*.price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'charges' => ['nullable', 'array', 'max:10'],
            'charges.*.label' => ['required', 'string', 'max:100'],
            'charges.*.amount' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        // The CDP lowercases a hold's order ID but compares the event's as sent.
        $data['order_id'] = strtolower($data['order_id']);

        $tenant = $this->cdp->tenantFor($model);
        $order = $this->stored($model, $data['order_id']) ?? $this->placeOnce($request, $model, $data, $tenant);
        $reported = $this->events->completedSent($order);

        return response()->json(['data' => [
            'order_id' => $order->uuid,
            'number' => $order->number,
            'status' => $order->status->value,
            'member' => $order->member_id !== null,
            'paid' => $order->paid_at !== null,
            'reported' => $reported,
            'totals' => [
                'subtotal' => $order->subtotal,
                'points_discount' => $order->points_discount,
                'service_charge' => $order->service_charge,
                'tax' => $order->tax,
                'total' => $order->total,
            ],
            'points' => $order->points_used > 0 ? ['used' => $order->points_used, 'discount' => $order->points_discount] : null,
        ]], $order->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * The points part of a quote: the Member's points and the most the cart takes,
     * or null when there is no Member of the business's Tenant, its points are not
     * spent on mini program orders, or the CDP can't say how many they have.
     *
     * @return array<string, mixed>|null
     */
    private function quotePoints(Request $request, Business $business, Store $store, int $subtotal): ?array
    {
        $tenant = $this->cdp->tenantFor($business);
        $token = $request->bearerToken();
        $memberId = $tenant !== null && $token !== null ? $this->tokens->member($token, $tenant) : null;
        if ($memberId === null) {
            return null;
        }

        $terms = $this->terms->for($business);
        if ($terms === null) {
            return null;
        }

        // Read each time: the points available change with every order.
        $response = $this->cdp->get($tenant, 'members/'.rawurlencode($memberId).'/standing', PointsTerms::TIMEOUT);
        if ($response?->status() !== 200) {
            if ($response?->status() !== 404) {
                logger()->warning('CDP standing unavailable for a quote', ['status' => $response?->status(), 'problem' => $response?->json('code')]);
            }

            return null;
        }
        $available = max(0, (int) $response->json('points_available'));

        return [
            'available' => $available,
            'unit' => ['points' => $terms->pointsPerUnit, 'value' => $terms->unitValue, 'min_units' => $terms->minUnits],
        ] + $this->points->offer($terms, $available, $store, $subtotal);
    }

    /**
     * The store the cart is for: its `store_id` or `code`, else the business's first.
     *
     * @param  array<string, mixed>  $data  validated
     */
    private function storeFor(Business $business, array $data): Store
    {
        return $business->storeFor($data['store'] ?? null)
            ?? throw ValidationException::withMessages(['store' => 'This store is not taking orders.']);
    }

    private function stored(Business $business, string $uuid): ?Order
    {
        return Order::withTrashed()->where('business_id', $business->id)->where('uuid', $uuid)->first();
    }

    /**
     * Places the order; one with points by one request at a time. The CDP's hold
     * on an order takes the place of the one before (contract §3.2), so a request
     * sent again that held while the first stored the order would release the hold
     * the stored order keeps. It waits instead, for as long as placing can take.
     *
     * @param  array<string, mixed>  $data  validated
     *
     * @throws PointsRefused
     */
    private function placeOnce(Request $request, Business $business, array $data, ?string $tenant): Order
    {
        if (! isset($data['points'])) {
            return $this->place($request, $business, $data, $tenant);
        }

        // Each call to the CDP and Keycloak at its timeout: the keys, the token, the hold and its retry, each retried on a 401.
        $seconds = 10 * max(1, (int) config('cdp.timeout')) + 5;
        try {
            return Cache::lock('orders:placing:'.$business->id.':'.$data['order_id'], $seconds)->block(
                $seconds,
                fn () => $this->stored($business, $data['order_id']) ?? $this->place($request, $business, $data, $tenant),
            );
        } catch (LockTimeoutException) {
            throw PointsRefused::unavailable();
        }
    }

    /**
     * Prices and stores a new order, numbered next in its business's sequence,
     * with the points it asked for held first; paid at once when nothing is left
     * to see paid (MarkOrderPaid).
     *
     * @param  array<string, mixed>  $data  validated
     *
     * @throws PointsRefused
     */
    private function place(Request $request, Business $business, array $data, ?string $tenant): Order
    {
        $store = $this->storeFor($business, $data);
        $priced = $this->pricer->price($store, $data['lines']);
        $channel = PaymentChannel::tryFrom((string) ($data['payment'] ?? ''));

        $token = $request->bearerToken();
        $memberId = $tenant !== null && $token !== null ? $this->tokens->member($token, $tenant) : null;
        $held = isset($data['points'])
            ? $this->holdPoints($business, $store, $data, $channel, $tenant, $memberId, $priced['subtotal'])
            : null;

        try {
            $bill = $this->pricer->bill($store, $priced['subtotal'], $held->discount ?? 0);
            if ($held !== null && ! $this->rules->takesPoints($channel, $bill['total'])) {
                throw $channel?->isOnline() ? PointsRefused::wholeOrderOnly() : PointsRefused::changed();
            }
            $order = $this->storeOrder($business, $store, $data, $priced['lines'], $bill, $channel, $memberId, $held);
        } catch (Throwable $e) {
            if ($held !== null) {
                $this->points->abandon($business, $held, $e instanceof PointsRefused ? 'refused' : 'not_stored');
            }

            throw $e;
        }

        if ($held !== null && ! $order->wasRecentlyCreated) {
            // Another request stored this order first: its hold is the one spent.
            $this->points->abandon($business, $held, 'lost_race');
        }

        if ($order->wasRecentlyCreated && $order->client_total !== $order->total + $order->points_discount) {
            logger()->warning('An order\'s total differs from what the browser showed', [
                'business' => $business->slug,
                'order_id' => $order->uuid,
                'total' => $order->total,
                'points_discount' => $order->points_discount,
                'client_total' => $order->client_total,
            ]);
        }

        return $order;
    }

    /**
     * Asks the CDP to hold the points the order asked for, as money off its
     * subtotal, after the checks that need no call.
     *
     * @param  array<string, mixed>  $data  validated
     *
     * @throws PointsRefused
     */
    private function holdPoints(Business $business, Store $store, array $data, ?PaymentChannel $channel, ?string $tenant, ?string $memberId, int $subtotal): HeldPoints
    {
        if ($tenant === null) {
            throw PointsRefused::off();
        }
        if ($memberId === null) {
            throw PointsRefused::signedOut();
        }
        if ($channel === PaymentChannel::PayAtCounter && ! $this->rules->settlesAtCounter()) {
            throw PointsRefused::notAtCounter();
        }

        return $this->points->hold(
            $tenant,
            $memberId,
            $data['order_id'],
            $this->cdp->outletFor($business, $store->store_id),
            $subtotal,
            (int) $data['points'],
            $this->rules->holdUntil($channel),
        );
    }

    /**
     * Stores the order with its lines and hold, paid when it is paid on placing; or
     * answers the order another request stored first with that `order_id`.
     *
     * @param  array<string, mixed>  $data  validated
     * @param  list<array<string, mixed>>  $lines  priced
     * @param  array{subtotal: int, points_discount: int, service_charge: int, tax: int, total: int}  $bill
     */
    private function storeOrder(Business $business, Store $store, array $data, array $lines, array $bill, ?PaymentChannel $channel, ?string $memberId, ?HeldPoints $held): Order
    {
        $paid = $this->rules->paidOnPlacement($channel, $bill['total']);
        $dineIn = in_array($data['service_type'] ?? null, [ServiceType::DineIn->value, ServiceType::EatIn->value], true);
        $clientTotal = $this->clientTotal($data);

        return DB::transaction(function () use ($business, $store, $data, $lines, $bill, $memberId, $held, $paid, $dineIn, $clientTotal): Order {
            // One at a time per business: the number, and a race on the same order_id.
            Business::query()->whereKey($business->id)->lockForUpdate()->first();
            $stored = $this->stored($business, $data['order_id']);
            if ($stored !== null) {
                return $stored;
            }

            $now = CarbonImmutable::now();
            $order = Order::query()->create([
                'business_id' => $business->id,
                'store_id' => $store->id,
                'uuid' => $data['order_id'],
                'number' => (int) Order::withTrashed()->where('business_id', $business->id)->max('number') + 1,
                'service_type' => $data['service_type'] ?? null,
                'table_number' => $dineIn ? ($data['table'] ?? null) : null,
                'payment_channel' => $data['payment'] ?? null,
                'member_id' => $memberId,
                'status' => OrderStatus::Placed,
                'subtotal' => $bill['subtotal'],
                'points_used' => $held->points ?? 0,
                'points_discount' => $bill['points_discount'],
                'service_charge' => $bill['service_charge'],
                'tax' => $bill['tax'],
                'total' => $bill['total'],
                'client_total' => $clientTotal,
                'placed_at' => $now,
            ]);
            $order->setRelation('business', $business);
            $order->lines()->createMany($lines);
            if ($held !== null) {
                $this->points->keep($order, $held);
            }
            if ($paid) {
                $this->markPaid->handle($order, $now);
            }

            return $order;
        });
    }

    /**
     * What the browser showed the customer to pay, in sen, before points: its
     * lines and charges (the charges after points, as the quote shows them).
     *
     * @param  array<string, mixed>  $data  validated
     */
    private function clientTotal(array $data): int
    {
        $total = 0;
        foreach ($data['lines'] as $line) {
            $total += (int) $line['qty'] * $this->sen($line['price']);
        }
        foreach ($data['charges'] ?? [] as $charge) {
            $total += $this->sen($charge['amount']);
        }

        return $total;
    }

    private function sen(int|float|string $ringgit): int
    {
        return (int) round((float) $ringgit * 100);
    }
}

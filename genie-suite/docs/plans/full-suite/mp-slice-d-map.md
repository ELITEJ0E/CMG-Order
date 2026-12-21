# Slice D map: where the code is

The builder of [`mp-slice-d-points-to-cash.md`](./mp-slice-d-points-to-cash.md) starts here, not from exploring. Line numbers are at genie-backoffice `bd02205` (F2) and genie-suite `feature/mp-cdp-integration` as of 2026-12-02; re-check with `grep -n` if HEAD has moved.

- genie-backoffice worktree: `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp` (paths below are relative to it unless marked **suite**).
- genie-suite worktree: `/Users/bx.chiew/dev/work/genie-suite-mp-cdp`; the CDP is `apps/cdp`.

## The CDP's answers (the truth where the contract differs)

### Hold: `POST /api/v1/consumer/points/reservations`

**suite** `apps/cdp/routes/consumer.php:58`, `app/Customer/Consumer/Http/PointsController.php` (`hold`), `HoldPointsRequest.php`, `app/Customer/Loyalty/ReservePoints.php`, `PointsToCash.php` (`HOLD_HOURS` 2, `MAX_HOLD_HOURS` 72).

Headers: `Authorization: Bearer <service token>`, `Genie-Tenant-Id`, `Idempotency-Key` (required on POST; `CdpClient::post` sends a fresh UUID).

```
{ "member_id": "…", "order_id": "<uuid, lowercased by the CDP>", "outlet_id": "OUT-12",
  "amount_due": 2920, "points": 2400, "hold_until": "2026-12-02T10:30:00Z" }        hold_until optional: after now, at most now + 72 h

201 { "reservation_id": "<uuid>", "member_id", "order_id", "points": 2400, "discount": 2400,
      "currency": "MYR", "status": "held", "held_until": "…" }                     PointsReservationResource, not wrapped in data
```

Refusals are problem+json: `{ type, title, status, detail, code, …extensions at the top level }`. Checked in this order:

1. `ensureOffered`: `409 loyalty_not_enabled` (no active programme), `409 points_to_cash_off`, `409 points_to_cash_not_here` (`spendsIn(LoyaltyChannel::ofClient(...))` false).
2. `404 member_not_found`.
3. `ensureOrderOpen`: `409 order_completed` (a PosOrder with that ID exists).
4. Points the order held before are released (the new hold replaces them; if this one fails, the old stays).
5. `422 points_not_whole_units`, `422 points_below_minimum`.
6. `422 discount_exceeds_amount_due`; `422 discount_exceeds_share` + `max_share`, `max_discount`, `max_points`.
7. `409 insufficient_points` + `points_available`.

Also: `409 points_already_reserved` (a race on the same order), `400 invalid_request` + `errors` (validation, not 422), `409 idempotency_conflict` (same key, other body), `409 request_in_progress` (same key, first still running). The idempotency middleware (`app/Customer/Api/RequireIdempotencyKey.php`) is POST-only, keeps keys 72 h, never keeps a 5xx.

Formulas (`app/Customer/Loyalty/ProgrammeVersion.php`, properties 36-43, `spendsIn` 275-278, `maxDiscount` 283-286, `discountFor` 291-294; `DEFAULTS` 86-94):

- `discount = intdiv(points, redemption_points) * redemption_unit`
- `maxDiscount = intdiv(amountDue * spend_max_share, 100)`
- `max_points = intdiv(min(maxDiscount, amountDue), redemption_unit) * redemption_points`
- defaults: `redemption_points` 100, `redemption_unit` 100, `minimum_units` 1, `points_to_cash` **false**, `spend_channels` `['mini_program', 'app']`, `spend_max_share` 100.

### Release: `DELETE /api/v1/consumer/points/reservations/{id}`

`routes/consumer.php:59`, `PointsController::release`. No `Idempotency-Key` needed (POST only); safe to repeat.

- `200` the resource: a `held` one becomes `released`; an `expired` or `released` one is answered as it is.
- `404 reservation_not_found`.
- `409 reservation_spent` (confirmed by an event).

### Spend: listed on `OrderCompleted`

`POST /api/v1/consumer/events`, `data.reservations: ["<reservation_id>", …]` (optional). **suite** `app/Customer/Pos/ApplyPosEvent.php` `confirm()` 281-320:

- confirms a `held` reservation; confirms a `released` or `expired` one too, marked late;
- an unknown reservation ID: retryable rejection;
- `reservation_not_for_order` (not retryable) when its `order_id` differs from the event's `pos_order_id`, **compared exactly**: send both lowercased.

`OrderCompleted.totals` has `gross`, `promotion_discount`, `voucher_discount`, `service_charge`, `tax`, `collected`, `currency`. No field for points; leave `promotion_discount`/`voucher_discount` out.

### Standing: `GET /api/v1/consumer/members/{id}/standing`

`app/Customer/Api/MemberResource.php`: `points_balance`, `points_held`, `points_available`, `points_name`, `tier`, `next_tier`. No rate. `CustomerController::standing()` (below) reads it already.

### D0 adds: `GET /api/v1/consumer/loyalty/programme`

- Reuse **suite** `app/Customer/Pos/Http/LoyaltyProgrammeController.php` and `LoyaltyProgrammeResource.php` (`$wrap = null`); POS route `routes/api.php:16` with `cache.headers:private;etag`.
- New `app/Customer/Consumer/Http/ProgrammeController.php` (invokable): the POS body plus `points_to_cash` (shape in the plan, D0). Null when `ensureOffered` would refuse: build it from the same `ProgrammeVersion` and `LoyaltyChannel::ofClient(ConsumerClient::of($request))` (`app/Customer/Loyalty/LoyaltyChannel.php` 36-42, `app/Customer/Consumer/ConsumerClient.php` 24-27).
- Route in `routes/consumer.php` near line 56-59: `Route::get('loyalty/programme', ProgrammeController::class)->middleware('cache.headers:private;etag')->name('consumer.loyalty.programme');`
- Tests: `tests/Feature/Consumer/PointsToCashTest.php` (180 lines; helpers `holdFor()` 29, `heldOn()` 37) or a new `ProgrammeTest.php`; `tests/Pest.php:283` `enableLoyalty(array $settings)`; `tests/Feature/Api/ContractTest.php:77`, the consumer path list.
- Spec: `php artisan scramble:export --api=consumer` → `resources/contracts/genie-mini-program-cdp/openapi.json` (precedent commit `fc0b041c`, standing).
- Contract md: `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`, version list, §2 table, §3 flow, §3.2.
- Fake client: `infra/fake-pos/fake_mini_program.py` 193-235 holds, completes and releases (optional: read the terms first).

## genie-backoffice: apps/api

### `app/Http/Controllers/Api/V1/OrderController.php` (220 lines) — D2

| Lines | What | D changes |
|---|---|---|
| 23-60 | docblock | the points paragraph, the refusals |
| 63-69 | constructor: `CdpClient $cdp`, `MemberTokens $tokens`, `OrderPricer $pricer`, `OrderEvents $events` | add `OrderPoints`, `PaymentRules`, `MarkOrderPaid` (D2), `PointsTerms` (D1 quote) |
| 71-110 | `store(Request, string $business): JsonResponse`; validate 74-90; `$tenant = $this->cdp->tenantFor($business)` 92; `stored() ?? place()` 93; `completedSent` 94; answer 96-109 | validate `points` (`nullable|integer|min:1`); lowercase `order_id`; answer adds `totals.points_discount`, `points` |
| 112-115 | `stored(Business, string $uuid): ?Order` | |
| 122-179 | `place(Request, Business, array $data, ?string $tenant): Order`; `storeFor` 124; `$priced = $this->pricer->price(...)` 126; token → member 128-129; `$paid = $this->paid(...)` 131; transaction 134-167 (locks the business, rechecks `stored`, creates `Order` paid/placed, lines, `events->completed` when paid and on a Tenant 162-164); client-total warning 169-176 | hold before the transaction; `bill()` with the discount; `takesPoints` check; `MarkOrderPaid` replaces 162-164; abandon on throw / lost race |
| 186-197 | `clientTotal(array $data): int` | compare with the total after points |
| 206-214 | `paid(?string $channel, int $due): bool` | moves to `PaymentRules::paidOnPlacement()` |
| 216 | `sen()` | |

D1 adds `quote(Request, string $business): JsonResponse` here (same validation for `store`, `service_type`, `lines`).

### `app/Orders/OrderPricer.php` — D1

- `price(Store $store, array $lines): array{lines, subtotal, service_charge, tax, total}` 39-95; charges 76-86: `(int) round($subtotal * $charge['rate'] / 100)`, `service` → `service_charge`, the rest → `tax`.
- `items()` 103-122, `options()` 130-158, `sen()` 160.
- Add `bill(Store $store, int $subtotal, int $discount = 0): array{subtotal, points_discount, service_charge, tax, total, charges: list<array{label, rate, amount}>}`; `price()` calls it with 0 and keeps its keys.
- `app/Models/Store.php` `charges()` 40-52: `[{ label, rate, service }]` from `tax_1..3`. `MenuController::chargesPayload` 111-114 is the menu's copy.

### `app/Cdp/OrderEvents.php` — D2

- `completed(Order $order, string $tenant): CdpEvent` 44-70 (`firstOrCreate` by `event_id`, `DB::afterCommit` → `delivery->send`).
- `completedSent(Order): bool` 73-76.
- `completedEvent(Order, string $tenant): array` 79-127; `event_id` = uuid5(`NAMESPACE`, uuid.'|completed'); totals 117-123 (`gross` = subtotal, `collected` = total); payments 124 (`payment(channel, total)` only when total > 0). Add `reservations` from `OrderPoints::reservationIds($order)` when not empty.
- `payment(?string $channel, int $amount): ?array` 130-147.

### `app/Cdp/EventDelivery.php` — D3 reuses

- `BACKOFF` [1, 2, 5, 15, 30, 60] min; `public static nextAttemptAt(int $attempts, CarbonImmutable $now): CarbonImmutable` 40-43.
- `due(bool $rejected = false): array` 51-69 (the pattern for the release command: `chunkById`, counts); `send(Collection)` 78-104; `sent` 127, `rejected` 142, `later` 162-181 (attempts, `last_error`, `next_attempt_at`).

### `app/Cdp/CdpClient.php` — D2

- `outletFor(Business, ?string $store): string` 30-36; `tenantFor(Business): ?string` 43-50.
- `post(string $tenantId, string $path, array $body, ?string $deviceId = null): ?Response` 60-69 (fresh `Idempotency-Key`).
- `get(string $tenantId, string $path, ?int $timeout = null): ?Response` 75-78.
- `call(string $method, …)` 85-97 (401 → fresh token, once); `send(…)` 104-117 switches get/post at 116. Add `delete(string $tenantId, string $path, ?int $timeout = null): ?Response` and the `delete` branch.
- `token()` 119-139. Paths are relative to `cdp.url` (`…/api/v1/consumer/`).

### `app/Cdp/MemberTokens.php`

`member(string $token, string $tenantId): ?string` 31-44 (null: invalid, expired, other Tenant).

### `app/Http/Controllers/Api/V1/CustomerController.php` — D2 copies its refusal shape

- `standing()` 113-140: `$this->cdp->get($tenant, 'members/'.rawurlencode($memberId).'/standing')`; 404 → `401 signed_out`; else `503 unavailable`. D1's quote reads `points_available` the same way.
- `member()` 171-186, `business()` 188-191, `refused()` 198-221, `refuse(int $status, string $problem, string $message, array $extra = [])` 223-226 → `{ problem, message } + extra`. Move `refuse` to a small trait or copy it; don't reach across controllers.

### `app/Http/Controllers/Api/V1/BusinessController.php` — D4

Constructor 28-30 (`CdpClient`); `customers` 85-92: `['cdp' => tenantFor !== null, 'redeem' => false]` → `redeem` from `PointsTerms`.

### Routes, schedule, config

- `routes/api.php` businesses group 41-62: popup 50, customer 53-58, `Route::post('orders', …)` 61. Add `Route::post('orders/quote', [OrderController::class, 'quote'])->name('orders.quote');` **before** line 61.
- `routes/console.php:14` `Schedule::command('cdp:deliver')->everyMinute()->withoutOverlapping(10);` — add `cdp:release-points` beside it.
- `app/Console/Commands/DeliverCdpEvents.php`: the pattern for `ReleasePoints` (`cdp:release-points`).
- `config/orders.php` 15-17 `dummy_payment`; add `min_online_payment` (100) and `points_hold_minutes` (30). `config/cdp.php`: no change.

### Models, enums, migrations — D2

- `app/Models/Order.php`: fillable 19-22, casts 27-40, `lines()` 63-66, `cdpEvents()` 73-76; add `points_used`, `points_discount`, `pointsHolds()`.
- `app/Models/CdpEvent.php`, `app/Cdp/EventStatus.php`: the pattern for `PointsHold` and `PointsHoldStatus`.
- `packages/genie-shared/src/Enums/OrderStatus.php` (placed, paid); `PaymentChannel` (`isOnline()` 101-104; `pay_at_counter`). `'none'` is not a channel (`tryFrom` → null).
- Migrations to copy: `database/migrations/2026_12_01_100000_create_orders_table.php` (money unsigned bigint), `2026_12_01_110000_create_cdp_events_table.php` (outbox, index `(status, next_attempt_at)`). New: `2026_12_02_100000_add_points_to_orders_table.php`, `2026_12_02_110000_create_points_holds_table.php`.

### New classes (D1-D3)

| Class | Sub-slice | Signatures |
|---|---|---|
| `App\Cdp\PointsTerms` | D1 | `for(Business $business): ?PointsToCashTerms` |
| `App\Cdp\PointsToCashTerms` (readonly) | D1 | `pointsPerUnit, unitValue, minUnits, maxShare` |
| `App\Orders\PaymentRules` | D1 | `paidOnPlacement(?PaymentChannel, int $total): bool`, `settlesOnline(): bool`, `settlesAtCounter(): bool`, `takesPoints(?PaymentChannel, int $total): bool`, `holdUntil(?PaymentChannel): CarbonImmutable` |
| `App\Orders\OrderPoints` | D1-D3 | `offer(PointsToCashTerms, int $available, Store, int $subtotal): array`; `hold(Business, string $tenant, string $memberId, string $orderUuid, string $outletId, int $amountDue, int $points, CarbonImmutable $until): array` (the CDP's reservation, or throws `PointsRefused`); `keep(Order, array $reservation, PointsHoldStatus)`; `abandon(Business, array $reservation, string $reason)`; `release(Order, string $reason)`; `spend(Order)`; `reservationIds(Order): list<string>` |
| `App\Cdp\PointsReservations` | D2 | `hold(string $tenant, array $body): ?Response`, `release(string $tenant, string $reservationId): ?Response` |
| `App\Orders\PointsRefused` (exception) | D2 | `status`, `problem`, `message`, `extra`; `render()` → `{ problem, message, …extra }` |
| `App\Orders\MarkOrderPaid` | D2 | `handle(Order $order, string $tenant): void` (in the caller's transaction) |
| `App\Models\PointsHold`, `App\Cdp\PointsHoldStatus` | D2 | held, spent, releasing, released, expired |
| `App\Console\Commands\ReleasePoints` | D3 | `cdp:release-points` |

## genie-backoffice: apps/api tests

- `tests/Feature/OrderReportTest.php`: setUp 38-68 (`orders.dummy_payment` true; Business `hungry-house` tenant `3`; stores OUT-1, OUT-12; `Http::fake` token, jwks, `*/events`); `order()` 71-85; `reported()` 87-93. **Breaks in D2:** `test_a_signed_in_customers_order_is_reported_completed_for_their_member` 95-122, `assertExactJson` at 99-102: add `'points_discount' => 0` to `totals` and `'points' => null`. Others for reference: nothing to pay 187, counter 202, no dummy 211, browser discount 221.
- `tests/Feature/OrderPlacementTest.php`: setUp 37-47, `order()` 55-71, `place()` 83-86. Check for exact `totals` assertions when adding the key.
- `tests/Feature/CdpEventDeliveryTest.php`: setUp 50-75, `events()` 77-99, `place()` 101-108; schedule test ~264 (copy for `cdp:release-points`).
- `tests/Feature/CustomerStandingTest.php`: setUp 31-56 fakes `consumer/members/*`. **Breaks in D4:** `test_the_business_payload_says_whether_customers_are_on_the_cdp` 95-102 asserts `data.customers` is exactly `['cdp' => true, 'redeem' => false]`: fake `*/consumer/loyalty/programme` and assert both values.
- `tests/Feature/LinkBusinessTenantTest.php` 41-42, 118: read `data.customers.cdp` only; after D4 the payload reads the programme for a linked Business. `PointsTerms` fails soft, but fake `*/loyalty/programme` if the test fakes `Http` with `preventStrayRequests`.
- `tests/Feature/Concerns/SeedsMenus.php`: `store()` 27-35 (tier 1, SST 6, service 10); `menu()` 44-73: Nasi Lemak 12.50, Teh Tarik 4.20, Air Kosong 0, Kopi 5.00 (options), Roti Bakar (tier 2).
- `tests/Feature/Concerns/SignsMemberTokens.php`: `jwks()` 25, `memberToken(array $claims = [], string $kid = 'cdp-1')` 31.
- New: `PointsQuoteTest.php` (D1), `OrderPointsTest.php` (D2), `PointsReleaseTest.php` (D3).

Worked figures (cart 2 × Nasi Lemak + Teh Tarik, subtotal 2920, SST 6 %, service 10 %, 100/100/1/100):

| Points available | Offer | Service | SST | Total |
|---|---|---|---|---|
| — (none) | — | 292 | 175 | 3387 |
| 2400 | 2400 / 2400 off | 52 | 31 | 603 |
| 5000 | 29 units leaves 23 sen (< 100), so 2800 / 2800 off | 12 | 7 | 139 |
| share 50 %, 5000 | 1400 / 1400 off | 152 | 91 | 1763 |

Kopi alone (500) with 600 points: offer 500, total 0, `counter: true`.

## genie-backoffice: apps/mini — D4

- `app/Http/Controllers/OrderController.php` `store()` 26-42: forwards `$request->only(['order_id','store','service_type','table','payment','lines','charges'])` with the session token. Add `points`; add `quote()`.
- `app/Services/GenieApi.php` (228 lines): `client(?string $token)` 32-39; `customerStanding` 172; `customerOptOut` 191; `createOrder(string $businessId, array $payload, ?string $token, string $version = 'v1'): array` 209; `postJson(string $path, array $payload, ?string $token = null): array` 218-227. Add `quoteOrder(string $businessId, array $payload, ?string $token, string $version = 'v1'): array`.
- `routes/web.php`: checkout 67, payment 70, confirm 72, confirmed 73, marketing opt-out 100-101, `orders` POST 111. Add `checkout/quote` POST beside 111 (`mini.checkout.quote`).
- `app/Http/Controllers/StorefrontController.php`: `checkout()` 254-290 (passes standing; add the quote URL), `payment()` 297-311, `confirmOrder()` 318-323, `standing()` 475-492.
- `resources/views/checkout.blade.php` (1019 lines):
  - `$redeem` 39; data attributes 240-264 (`data-redeem` 247, add `data-quote-url`); comment 301;
  - markup 356-374 (`co-pts-toggle`, `co-pts-title`, `co-pts-sub`, `co-pts-off`, `co-pts-note`);
  - script from 455: charges, cart, `money` ~457-467; lines 478-497; charge rows 499-513; `discRow` 514-519; `earnPoints` 531;
  - `REDEEM` 541, `POINTS_PER_UNIT` 542, `redeemPlan` 548-559 (remove; callers 601, 804, 901, 934, 1013);
  - `postJson` 572-584; `problem` 585; `recalc()` 600-627 (summary `{ count, subtotal, charges, discount, total, points_used, points_earned, points_name, rewards_phone }`); hand-off 630-650 (`genie_checkout_order`; generate `order_id` here);
  - `renderRewards()` 784-830 (notes 815, 820); `openOtp` 899-911; verify success ~925-936; toggle ~1004-1008; init 1010-1017.
- `resources/views/partials/place-order-script.blade.php` (92 lines): `GenieOrder` with `ORDERS_URL`, `CSRF`, `uuid()`, `record(placed)` 25-50 (fire and forget; body at 30-34 sends `order_id: placed.id`), `FREE_PAYMENT` 52, `MIN_ONLINE_PAYMENT: 1` 55, `isFree`, `place()` 75-90 (makes the ID today; take it from the hand-off). Add `CHECKOUT_URL`, `points`, the awaited path for a points order.
- `resources/views/payment.blade.php` (236 lines): `pm-min` 108; script 150-236: `tooSmall` 184-203, `sync` 205-212, click 223-233 (`GenieOrder.place` after the dummy 1.4 s). Turn off `pay_at_counter` when `summary.points_used > 0 && summary.points_counter === false`.
- `resources/views/confirm-order.blade.php` 157-215 reads `s.points_used`, `s.discount`: unchanged.
- Tests: `tests/Feature/CustomerSignInTest.php` `fakeApi` 32-43 (`preventStrayRequests`; business `customers { cdp: true, redeem: false }`); order forwarding 106-131 (asserts no `discount`, no `token`: extend for `points`); `data-redeem="0"` 133-158. Also `MarketingOptOutTest.php`, `CdpPopupTest.php` (same `fakeApi` style). New `PointsAtCheckoutTest.php`.

## Docs

- `docs/CHANGELOG.md` (newest on top under `[Unreleased]`); details in `docs/changelog/`: 0020, 0021 taken; D uses 0022 (D1), 0023 (D2), 0024 (D3), 0025 (D4).
- genie-suite plan docs to update at the end: `docs/plans/full-suite/mp-user-flows.md` (rows 8-10, the Order of work), `mp-cdp-deployment.md`.

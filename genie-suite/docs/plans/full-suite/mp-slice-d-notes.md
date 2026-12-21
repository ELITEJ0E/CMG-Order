# Slice D notes (builders)

What a builder needs again after a compaction. Read this and [`mp-slice-d-map.md`](./mp-slice-d-map.md) before any code.

## D0 (genie-suite, `apps/cdp`)

- Route: `routes/consumer.php`, `GET loyalty/programme` → `App\Customer\Consumer\Http\ProgrammeController` (invokable), `cache.headers:private;etag`, name `consumer.loyalty.programme`. No `OnlyForClient`: both clients.
- Body: `App\Customer\Consumer\Http\ProgrammeResource` (`$wrap = null`) = `LoyaltyProgrammeResource` (POS) body + `points_to_cash`.
- Null rule: `ProgrammeVersion::offersPointsToCashIn(LoyaltyChannel)` = `enabled && spendsIn($channel)` (`spendsIn` already checks `points_to_cash`). Same three checks as `PointsToCash::ensureOffered()`, which keeps its own checks for the error codes.
- Channel: `LoyaltyChannel::ofClient(ConsumerClient::of($request))`.
- Tests: `tests/Feature/Consumer/ProgrammeTest.php` (new); `tests/Feature/Api/ContractTest.php` path list.
- Spec: `php artisan scramble:export --api=consumer` (writes `resources/contracts/genie-mini-program-cdp/openapi.json`).
- Run only: `php artisan test tests/Feature/Consumer/ProgrammeTest.php tests/Feature/Api/ContractTest.php` (no migrate, no whole suite).
- Status: built, not committed (2026-12-02). ProgrammeTest 8 pass; with ContractTest, PointsToCashTest, PointsApiTest 55 pass. Pint clean.
- Body (Hungry House, points-to-cash on, mini program), not wrapped in `data`: `{ status, version, earn: { points_per_ringgit, channels }, tiers: [{ code, name, rank, multiplier_bp, qualifying_points_from, perk }], tier_counting: { period, review, move_down }, points_name: { one, many }, expiry: { months } | null, points_to_cash: { points_per_unit: 100, unit_value: 100, min_units: 1, max_share: 100 } | null }`. `points_per_ringgit` 1.00 encodes as `1`.

## D1 (genie-backoffice, `apps/api`)

- New: `App\Cdp\PointsTerms` (`for(Business): ?PointsToCashTerms`; cache `cdp:points-terms:{tenant}` wrapped `['terms' => array|null]`, 300 s for an answer incl. `points_to_cash: null`, 60 s for a failure, logged `CDP points terms unavailable`; reads `loyalty/programme` with 2 s; top-level `points_to_cash`, as D0's `$wrap = null`), `App\Cdp\PointsToCashTerms` (readonly; `fromArray(mixed): ?self`, ints ≥ 1, `max_share` ≤ 100, as the CDP's `SaveProgrammeRequest`), `App\Orders\PaymentRules`, `App\Orders\OrderPoints::offer()`.
- `PaymentRules` adds one method beyond the map: `settles(int $total): bool` (0; or ≥ `minOnlinePayment()` while `settlesOnline()`; else `settlesAtCounter()`). `offer()` asks it, so C changes only `PaymentRules`. `minOnlinePayment()` reads `orders.min_online_payment`.
- `OrderController::paid()` is gone: `store()` calls `PaymentRules::paidOnPlacement(PaymentChannel::tryFrom(...), total)` (unchanged behaviour; reads `orders.dummy_payment` itself, not `settlesOnline()`, since C makes them differ).
- `offer()` returns `['offer' => ?array{points, discount, counter, totals, charges}, 'reason' => ?string]`. No unit settles: `whole_order_only` when nothing settles online or at the counter, else `order_too_small`.
- `OrderController::quote()`; points part in private `quotePoints()`: tenant → token → member → terms → standing (non-200 → null; 404 not logged).
- Tests: `tests/Feature/PointsQuoteTest.php`.
- D1 done (not committed). `offer()` reasons: `order_too_small` also when no unit count leaves a total that settles while something settles. Standing read for the quote uses 2 s. Test fake mirrors D0's body (no `data` wrapper, `ETag`, `Cache-Control: private`). For D2: `PaymentRules::holdUntil()` exists (≤ 72 h); `CART_RULES` const in `OrderController`; `store()` already calls `paidOnPlacement()`.

## D2 (genie-backoffice, `apps/api`)

- Migrations: `2026_12_02_100000_add_points_to_orders_table.php` (`points_used`, `points_discount`), `2026_12_02_110000_create_points_holds_table.php` (+ `release_reason` string 30, nullable: not in the plan's list; why a hold was released: `refused`, `not_stored`, `lost_race`; C/E: `payment_failed`, `cancelled`).
- New: `App\Cdp\PointsHoldStatus`, `App\Models\PointsHold`, `App\Cdp\PointsReservations` (`hold(tenant, body)`, `release(tenant, id)`), `App\Orders\HeldPoints` (readonly value object, instead of the map's `array $reservation`), `App\Orders\PointsRefused` (private ctor; named constructors `signedOut`, `off`, `fewerPoints(available)`, `changed(?maxPoints)`, `notAtCounter`, `wholeOrderOnly`, `unavailable`; `render()`, no-op `report()`), `App\Orders\MarkOrderPaid::handle(Order, ?CarbonImmutable $paidAt = null)` (derives the tenant itself via `CdpClient::tenantFor`; no-op on a paid order; spend + event only with a tenant).
- `OrderPoints`: `hold(tenant, memberId, orderUuid, outletId, amountDue, points, until): HeldPoints` (throws `PointsRefused`), `keep(Order, HeldPoints): PointsHold`, `abandon(Business, HeldPoints, reason)` (firstOrCreate by reservation_id: a hold kept by an order is left alone; never throws), `release(Order, reason)` (held → releasing, built here for C/E; D3 tests it), `spend(Order)`, `reservationIds(Order)`, public `tryRelease(PointsHold): PointsHoldStatus` (the one try; D3's command calls it; does NOT expire past `held_until`: D3 adds that).
- `CdpClient::delete()`. `OrderEvents` takes `OrderPoints` (reservations). `OrderController::place()` split into `holdPoints()` and `storeOrder()`; client-total warning compares `client_total` with `total + points_discount` and logs `points_discount`.
- Tests: `tests/Feature/OrderPointsTest.php` (35 with data sets; `freezeSecond()`, fakes `points/reservations*` by method; `$whileHolding` closure simulates a race; `Order::created` listener throws for the transaction failure). `OrderReportTest`/`OrderPlacementTest` updated. `apps/api` 166 pass. Pint flags only the rules the code doesn't follow (`! $x`, empty-body constructors).
- D2 done (not committed). Changelog 0023. For D3: `OrderPoints::tryRelease(PointsHold)` is the one try (guarded `where status = releasing`); add the `held_until` expiry there or in the command; `abandon()`/`release()` set `next_attempt_at` = +1 min before the first try, so the command picks up a hold whose first try never ran.

## D3 (genie-backoffice, `apps/api`)

- New: `App\Cdp\Backoff::after(int $attempts, CarbonImmutable $now)` (1, 2, 5, 15, 30, 60 min, then hourly), replacing `EventDelivery::nextAttemptAt()` (removed; `EventDelivery`, `OrderEvents`, `OrderPoints` call `Backoff`).
- New: `App\Cdp\PointsReleases` (the release outbox, beside `EventDelivery`): `due(): array{released, expired, spent, releasing}` (sweep, then `releasing` holds with `next_attempt_at <= now`, `chunkById` 100), `sweep(): int` (`held`, `held_until <= now`, `whereDoesntHave('order', paid_at not null)` → `expired`, one UPDATE), `release(PointsHold): PointsHoldStatus` (D2's `OrderPoints::tryRelease()` moved here; not `releasing` → no call, returns its status; past `held_until` → `expired`, no call; the DELETE's throw is reported and treated as no answer).
- `OrderPoints` takes `PointsReleases` (constructor) and its `releaseAfterCommit()` calls `PointsReleases::release()`. `tryRelease()` is gone.
- New: `App\Console\Commands\ReleasePoints` (`cdp:release-points`), prints `n released, n expired, n spent already, n still releasing.` when any; `routes/console.php` schedules it every minute, `withoutOverlapping(10)`.
- Tests: `tests/Feature/PointsReleaseTest.php` (13 with data sets). Gotcha: `PendingCommand::doesntExpectOutput()` with no argument sets a test-wide flag that breaks later `expectsOutput()` in the same test; use `doesntExpectOutputToContain('released')`.
- `apps/api` 179 pass. Changelog 0024. Not committed.

## D4 (genie-backoffice, `apps/api` + `apps/mini`)

- API: `BusinessController` takes `PointsTerms`; `customers.redeem` = `PointsTerms::for($model) !== null` (null already when not on the CDP). `CustomerStandingTest` fakes `consumer/loyalty/programme` (`$programmeStatus`, `$pointsToCash`); `LinkBusinessTenantTest` fakes token + programme in setUp.
- Client-total warning unchanged: mini sends the quote's charges (after points) + menu line prices, so `client_total` = `total + points_discount`.
- Mini: route `POST checkout/quote` → `OrderController::quote` (`only(store, service_type, lines)`, session token) → `GenieApi::quoteOrder()`; status 0 → 503 `{message}`. `store()` passes `points`.
- Checkout JS: `QUOTE_URL` (only with REDEEM), `quote` (the `data`), `quoteSeq`, `notice`; `askQuote()` (signed in + count), `usedOffer()`, `noOfferNote(points)`, `showCharges(rows)` (charge rows rebuilt, inserted before the discount row), `orderLines()`, `sessionValue()`. One `renderRewards()` branch (no REDEEM = no quote = no switch). `rw.use` is the customer's wish, kept even with no offer. Hand-off: `order_id`, `summary.points_counter`.
- `place-order-script`: `CHECKOUT_URL`, `record(placed, wait)` returns `{status, data}`, `pointsProblem(r)`, `backToCheckout(problem)`, `unanswered(r)` (0, 503 without `problem`, 502, 504). Points order: 15 s, one retry on no answer, any non-2xx → back to checkout.
- Payment page: `noCounter` turns off channels not online.
- Tests: mini `tests/Feature/PointsAtCheckoutTest.php` (7). API 182 pass (one flaky run of `OrderReportTest` key-rotation test, passes on rerun); mini 40 pass + `ExampleTest` (known).
- JS checked with playwright-cli on rendered extracts (a temp test dumped the HTML; removed). Changelog 0025. Not committed.
- Coordinator's change (after review): an unanswered points order (no answer twice) is kept in sessionStorage `genie_pending_order` `{ order_id, cart, payment }` (`GenieOrder.PENDING_KEY`, `cartSignature(order)` = store, service_type, points, lines [item_id, qty, options]); checkout's hand-off sets `order.order_id = GenieOrder.pendingOrderId(order) || GenieOrder.uuid()`; `place()` makes a new ID when the pending ID comes with another payment; `forgetPending()` on a confirmed order and on a points refusal. Mini 41 pass + `ExampleTest`. Checked with playwright-cli.

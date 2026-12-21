# Slice E notes (builders)

Beside [`mp-slice-e-voids-refunds.md`](./mp-slice-e-voids-refunds.md) and its map. What a builder needs again after a compaction. Paths are in the genie-backoffice worktree `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`.

## E1 (2026-12-02, on HEAD `fdc5cf7`, uncommitted at writing)

### Baselines
- Before E1: API 182 tests pass; portal 2 tests, `ExampleTest` (GET / → 302) fails, as the plan expects.
- After E1: API 182 pass; portal 19, 18 pass (`ExampleTest` still fails), 17 in `OrdersPageTest`.

### Shared / API
- `packages/genie-shared/src/Enums/CdpEventStatus.php`: moved (git mv) from `apps/api/app/Cdp/EventStatus.php`, deleted there. API users: `app/Cdp/EventDelivery.php`, `app/Cdp/OrderEvents.php`, `app/Models/CdpEvent.php`, `tests/Feature/CdpEventDeliveryTest.php`; the `cdp_events` migration's docblock names it. D3's `PointsReleases` never used it.
- `OrderStatus::label()`: a `match` over Placed, Paid. E2/E3 add their cases there (the match must stay exhaustive).
- Migration `apps/api/database/migrations/2026_12_03_100000_add_placed_at_index_to_orders_table.php`. E2's is `2026_12_03_110000_*`, E3's `2026_12_03_120000_*`.

### Portal
- Routes `routes/web.php` 109-111 (after the stores block). E2/E3 add their POSTs after 111.
- Nav: `resources/views/layouts/app.blade.php` 55.
- `app/Http/Controllers/OrderController.php`:
  - `current()` 28, `index()` 43, `show(Request, int $number)` 72, `filters(Request, Business): array{from,to,status,store,number}` 92, `date()` 117, `startOf()` 128, `query(array $filters)` 139 (the filters as links carry them), `cdp(Order): array{rows, none}` 150.
  - `show()` passes `business`, `order`, `cdp`, `back` (the list URL with the filters that came in the query string). The order is `$business->orders()->where('number', $number)->with(['store','lines','cdpEvents'])->firstOrFail()`.
  - `cdp()` labels by `event_type` (`OrderCompleted` Completed, `OrderVoided` Voided, `OrderRefunded` Refunded) and already says "Waits for the order's completion to reach the CDP." for a pending non-completion row whose completion isn't `sent`.
  - Filters keep the list's state through each row's link: `route('portal.orders.show', ['number' => n] + $query)`. E2/E3 action redirects go to the plain order page (the back link then falls back to the default list) unless they carry the query.
- `app/Models/Order.php`: no `#[Fillable]` (use `forceFill`); `TIMEZONE` 29; `states(): array<state,label>` 57 (from `OrderStatus::cases()`; **E3** adds `part_refunded` "Part refunded" after Paid, and makes `state()` 68 return it for paid with `refunded` > 0, and `scopeInState()` 78 split `paid` into `refunded = 0` / `> 0`); relations `business()`, `store()` withTrashed, `lines()`, `cdpEvents()` (both `orderBy('id')`).
- `app/Models/OrderLine.php`, `app/Models/CdpEvent.php` (`COMPLETED` const; casts `CdpEventStatus`, arrays, immutable dates); `Business::orders()`.
- `app/Support/Sen.php`: `Sen::format(int $sen, ?string $currency = 'MYR')` → `RM 12.50`, `−RM 24.00`. Use it for every amount.
- Views `resources/views/orders/`:
  - `_styles.blade.php`: `.od`, `.od-card` (`.flush`), `.od-card-h`, `.od-badge.ok/.warn/.info/.bad/.muted`, `.od-field`, `.od-btn` (`.ghost`, `.danger`, `.sm`), `.od-table`, `.od-dl`, `.od-totals`, `.od-events`, `.od-none`. E2/E3 add form styles here (copy `.pg-field`/`.pg-alert` from `settings/payment-gateway/_styles`).
  - `_status.blade.php`: badge tone by `$order->state()` (placed warn, paid ok, part_refunded info, voided bad, else muted), label from `Order::states()`.
  - `show.blade.php`: two columns (`pw-cols`): left Details + CDP, right Items/totals. Line 139 is the placeholder comment where E2/E3 put the actions card (right column, under Items). Uses `@use` and inline `@php(...)` only (don't mix with `@php … @endphp` blocks in that file).
  - `index.blade.php`: the status `<select>` is drawn from `$states` (so new states appear by themselves).
- Flash `status` is drawn by the layout; views don't draw it.

### Tests
- `tests/Concerns/UsesApiSchema.php`: `use RefreshDatabase { migrateFreshUsing as private refreshDatabaseMigrateFreshUsing; }` + `--path`/`--realpath`; `setUpUsesApiSchema()` calls `withoutVite()`.
- `tests/Concerns/MakesOrders.php`: `owner()`, `business(User, attrs)` (Tenant 3 by default: **`businesses.tenant_id` is unique**, so a second business needs `['tenant_id' => 7]`), `store(Business, code, attrs)`, `items(Business)`, `order(Business, Store, lines = ['Nasi Lemak' => 2, 'Teh Tarik' => 1], attrs)` (paid by default; `points_used` takes 1 point = 1 sen; `status` Placed leaves `paid_at` null), `completion(Order, CdpEventStatus = Sent, attrs)` (event ID uuid5 as `OrderEvents`; E2 can switch it to `PosEvents::completedId()`).
- `tests/Feature/OrdersPageTest.php`: time frozen at 2026-12-02 06:00 UTC (14:00 MYT); helpers `list(query)`, `at('Y-m-d H:i' Malaysia)`, `show(Order)`, `followUp(Order, type)` (a pending void/refund row).

### Decisions (E1)
- Status filter offers only the states that exist (All, Placed, Paid); Part refunded, Refunded, Voided, Cancelled appear as E2/E3 add them (through `Order::states()`).
- `from` > `to` are swapped; a missing `from` is `to` − 6 days.
- A `number` filter ignores the dates but still applies status and store.
- Visual check: rendered from a temporary test (removed), screenshots at 1440 and 820 in the session scratchpad only.

## E2 (2026-12-02, on HEAD `a0c865c`, uncommitted at writing)

### Baselines
- Before E2: API 182 pass; portal 19, 18 pass (`ExampleTest`).

### Done so far (API + shared)
- Shared: `OrderStatus::Cancelled`, `Voided` (+ labels, docblock); `src/Cdp/PosEvents.php` (`NAMESPACE`, `PRODUCER`, `COMPLETED`, `VOIDED`, `VOID_VERSION` = 2, `completedId()`, `voidedId()`, `voided(tenant, orderUuid, version, at)`, private `envelope()` for E3's `refunded()`). The order UUID is used as stored (no lowercasing) so IDs match the completion's. `ramsey/uuid ^4.7` in `composer.json`; ran `composer update genie/shared` in api, portal, mini **and landing** (landing depends on genie/shared too).
- API: `MarkOrderPaid` throws `App\Orders\OrderNotPayable(orderUuid, status)` when not `placed`; `OrderEvents` uses `PosEvents::completedId()`/`PRODUCER`; `EventDelivery::due()` two passes + `waiting` (private `dueQuery()`, `completionSent()`); `cdp:deliver` prints ", N waiting for their order's completion." when > 0; `PointsReleases::cancelled(): int` (bulk `held` → `releasing`, reason `cancelled`, due now, `held_until` > now; NOT through `OrderPoints::release()`: OrderPoints injects PointsReleases, so that would be circular), `cdp:release-points` calls it first and prints "N hold(s) of cancelled orders to give back."; migration `2026_12_03_110000_add_cancel_and_void_to_orders_table`; API `Order` casts `cancelled_at`, `voided_at`.
- API tests: `tests/Unit/PosEventsTest.php` (pinned `c790979f-795f-564a-b96f-7c41b1c7ed77` / voided `59029ba6-5b3e-51e5-ba56-d5ad4e053b5a` for order `5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9`), `tests/Feature/CdpFollowUpDeliveryTest.php` (5), `PointsReleaseTest` +4. API 195 pass.

### Portal (E2)
- Routes `routes/web.php` after the orders GETs: `portal.orders.cancel`, `portal.orders.void`. E3 adds `portal.orders.refunds.store` after them.
- `OrderController`: `REASON` rules const; `cancel(Request, int $number, CancelOrder)`, `void(Request, int $number, VoidOrder)` use `validateWithBag('cancel'|'void', …)` (E3: use bag `refund`); `backToOrder()` redirects to show with the POST's query string (the forms post with `request()->query()`, so the list filters survive). `OrderChanged` → `withErrors(['order' => msg])`, drawn as `.od-alert.err` at the top of show. `cdp()` says "Goes to the CDP within a minute." for a pending row with 0 attempts (E1's test updated) and "Not reported: it was cancelled unpaid." for a cancelled order.
- `app/Orders/`: `CancelOrder`, `VoidOrder` (catches `UniqueConstraintViolationException` → `OrderChanged(Voided)`), `FollowUpEvents::record(Order, Closure(string $tenant): array)` (a closure, not an array: the payload's `tenant_id` must be the completion's), `OrderChanged(OrderStatus)` ("This order is now voided.").
- `Order`: `canCancel()`, `canVoid()` (E3: add `refunded` = 0 there; `canRefund()` is E3's, as `refunded` doesn't exist yet), `closedBy()`, casts `cancelled_at`, `voided_at`.
- `show.blade.php`: closed line after the times; the alert; Cancel and Void cards replace the line-139 placeholder (comment "slice E3 adds Refund beside Void"). Styles `.od-closed`, `.od-alert.err`, `.od-form`, `.od-field.wide`, `.od-ferr`, `.od-confirm`, `.od-check`, `.od-form-actions`.
- Test harness quirk: after `assertSessionHasErrors()` the next GET in the same test doesn't see the flashed errors (the bag is serialized). Check the page with `followingRedirects()` instead.
- `OrderStatus` case order Placed, Paid, Voided, Cancelled (the filter's order); E3 inserts Refunded after Paid.
- After E2: API 195 pass; portal 35, 34 pass (`ExampleTest`), 16 in `OrderCancelVoidTest`; mini 41/42 (its `ExampleTest`), landing 2/2.
- Visual check: previews rendered from a temporary test (removed) with the built CSS, screenshots at 1440 and 820 in the session scratchpad only.

## E3 (2026-12-02, on HEAD `3e0a823`, uncommitted at writing)

### Decisions (as made; see the report for the differences from the plan)
- The items panel's hidden confirmation is named `items_amount` (sen), not `amount`: it and the amount panel's RM input `amount` in one form would collide (PHP keeps the last of two same-named fields), which without script loops the "comes to RM …" check for ever. `amount` stays the RM input, as the plan validates it.
- Panels switch with CSS only (hidden radios `mode` before `.od-modes` and the panels, `:checked ~`), so no script is needed to choose; the script only works out shares and the sum.
- `RefundShares` is static and pure: `share()` uses integer half-up rounding `intdiv(2a + b, 2b)` (a = unit × q × total, b = subtotal), the same as JS `Math.round(a / b)` for positive integers.
- `RefundOrder` checks the `refund_id` first (after the lock), then refundability: a double post that emptied the order still says "This refund was recorded already.".
- A `total` 0 paid order: the controller says "This order can't be refunded." (total never changes, no lock needed); a closed order says "This order is now voided/cancelled/refunded." (`OrderChanged`).
- `OrderChanged::now(Order)` names the order's state (`Order::states()`), so voiding a part-refunded order says "This order is now part refunded." (not "now paid"). Cancel, Void and Refund use it.
- The controller refuses an order that isn't `canRefund()` before validating (a stale form on a closed order would otherwise get invisible errors): paid with total 0 → "This order can't be refunded."; else `OrderChanged::now()`. So a double post of a refund that emptied the order says "This order is now refunded."; a double post of a partial refund says "This refund was recorded already." (status flash, not an error).
- `RefundNotConfirmed(int $amount)` (a third exception): the controller sends back the server's figure as `items_amount`, without `confirm`. Line/amount errors come out of the action as `ValidationException` (keys `lines`, `lines.{id}`, `amount`); the controller re-flashes them in bag `refund` through `backToOrder()`.
- The show view keeps old input apart: `$refundPosted = old('refund_id') !== null`; the Refund card fills from old input only then, the Void card only otherwise (else a refund post would tick Void's box).
- The CDP card labels a refund row "Refunded RM 14.50" (from the payload's `refund_total`; plain "Refunded" when missing, as E1's test rows).
- No `composer update`: genie-shared is symlinked and its `composer.json` is unchanged (the lock's reference is its hash).

### Where (portal, after E3)
- `OrderController`: `show()` 88 (eager-loads `lines.refundLines`, `refunds.lines`, `refunds.refundedBy`; passes `left`, `refundId`), `refund()` 146, `backToOrder()` 209, `cdp(Order, ?currency)` 278.
- `Order`: `PART_REFUNDED` 34, `$attributes = ['refunded' => 0]`, `state()` 82, `scopeInState()` 92, `canVoid()` 108, `canRefund()` 114, `left()` 120, `refunds()` 168.
- `RefundOrder::handle()` 44 (catches unique violation → `RefundRecorded`), `record()` 56, `checkLines()` 130. `RefundShares::share/left/amountFor` (static).
- `show.blade.php`: Refunds card after Items; Refund card 222 (before Void); script 371.
- Tests: `tests/Feature/OrderRefundTest.php` (15). API `PosEventsTest` +3 (pinned `refundedId(ORDER, '0b7c8d9e-1f2a-4b3c-8d4e-5f6a7b8c9d0e')` = `7365dcf2-fbf3-5de0-9dca-c8abf33689b4`), `CdpFollowUpDeliveryTest` +1 (`refund()` helper).
- After E3: API 199 pass; portal 50, 49 pass (`ExampleTest`); mini 41/42; landing 2/2.
- Visual check: temporary test (removed) wrote 5 states to the session scratchpad, screenshots by headless Chrome from file:// (no server), 1440 and 820.

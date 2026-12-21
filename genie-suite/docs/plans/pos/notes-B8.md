# B8 notes: order history, voids and refunds

The slice map is `slice-B8.md`. These are the calls the build made, with why, the payloads and shapes, and what later
slices need. Read this and the map after a compaction, before any code.

## State: complete (2026-12-14, nothing committed)

**Last runs:** `composer test` in apps/pos passed **1102 of 1102** (91416 assertions); `vendor/bin/pint --test` clean.
The OpenAPI exports are refreshed (against the test database: `APP_ENV=testing DB_DATABASE=genie_pos_testing_pos
DB_USERNAME=postgres DB_PASSWORD=postgres php artisan scramble:export [--api=admin]`, as the README says; the
worktree's `.env` login to the dev database fails).

Done since the handoff:
- `OrderHistory`: `LineStatus::Voided`; the Postgres row comparison and the flags count query both work as written
  (the Feature tests run them). `statusRule()` is the `status` filter's validation rule, shared by both controllers.
- `App\Http\Terminal\OrderController` (`GET orders`, `GET orders/{order}`, names `terminal.orders.index`/`.show`)
  and `App\Http\Admin\OrderController` (`outlets/{outlet}/orders[/{order}]`, `admin.orders.index`/`.show`),
  validation inline. `{order}` is `whereUuid`, so anything else is the router's 404 `not_found`.
- `ReportController`'s `@response` has the new `refunds` shape.
- `DATED_COMMANDS` in `tests/Pest.php` has the three commands.
- Feature tests: `tests/Feature/Terminal/RefundTest.php` (5: a void, line and whole refunds and cash for a card sale
  stored, on the order and the feed, out of the drawer, in the summary; a refund flagged `approval_missing` and one
  refused `refund_exceeds_paid`; a payment refund of a cancelled order's cash; a refund on a later day in that day's
  summary and Z-report; a refund under a closed day in a supplementary Z-report) and
  `tests/Feature/Terminal/OrderHistoryTest.php` (30 with the datasets: the items, 15 filters, cursor paging with an
  order synced meanwhile, 10 refusals, the ledger with flags and approvals, isolation, the admin reads).
- `BusinessDayTest`'s Z-report expects the new `refunds` shape; `ContractTest` lists the four paths and the two
  signed-in terminal routes.
- **A bug fixed outside the map:** `commands.occurred_at` was stored as the device's wall-clock time read as UTC
  (Eloquent formats a time as `Y-m-d H:i:s`, dropping its offset, and the envelope keeps the device's `+08:00`). The
  ledger showed it 8 hours late. `CommandProcessor` now stores it in UTC. Rows already stored keep the wrong time.
  (fixed in B16)

Open:
- Eloquent's default date format also drops **milliseconds** from every `timestampTz(3)` column it writes (not
  checked in a test). Times the stores write from domain objects already in UTC are right to the second. (fixed in B16)
- Optionally, an ADR-050 line on the refund rules (cash first, flagged and not refused): not written, as B8 stays in
  `apps/pos/**` and these notes.

## Commands

All three are `DatedCommand`s (share-lock their business day, `after_day_close` when it is closed) and order commands.

### `OrderVoided` {`order_id`, `reason`, `business_date`}

- An **unpaid** order closed because the kitchen has it: from `open` only (B2's machine: `held` → `illegal_transition`;
  a held order is cancelled, never voided). Closed statuses → `order_closed` (as `OrderCancelled`). Any payment →
  `order_has_payment` (refund it instead).
- Permission `void_unpaid_order`: a cashier without an approval for it → applied, flagged `approval_missing`.
- Sets `status: voided`, `closed_business_date`, `closed_at`, `closed_by`, and a new document field `void_reason`
  (not `cancel_reason`: the two are different reasons from different lists, and reports tell them apart).
- Lines stay as they were. **Call:** nothing requires a line to be sent first: nothing is sent to the kitchen until B9,
  and the till decides when a void (not a cancel) is right. B9 may tighten it once lines are sent.
- Voids of unpaid orders do not reach the CDP: it never had the order (no `OrderCompleted`). B11: the CDP's
  `OrderVoided` (a *completed* order voided) has no POS source; a whole refund is an `OrderRefunded`.

### `OrderRefunded` {`order_id`, `refund_id`, `lines` [{`line_id`, `quantity`}], `bill`, `payments` [{`payment_id`, `tender`, `amount`, `rounding`}], `reason`, `business_date`}

- A refund of units of the order's lines; a whole refund lists every unit left. `lines` is always explicit (no
  "whole" flag): the server works out "whole" as every unit refunded.
- `bill` is the refund's figures as the device showed them (`gross` … `total`); `payments` are the parts paid back,
  each against one of the order's payments. `amount` is sen of the refund's total it settles; `rounding` is cash's
  5-sen rounding of that part (0 for other tenders). Beyond the schema: the parts' amounts add up to `bill.total`,
  each part names a different payment, each line a different line (`invalid_command`).
- Refused (cannot be applied): order not `completed`/`partially_refunded` → `order_not_completed` (reused: "a receipt
  or a refund is for a paid order"); `refund_exists` (same `refund_id` on the order); `line_not_found`;
  `payment_not_found`; `refund_exceeds_paid` (a line's quantity beyond its units not yet refunded, or a part beyond
  what its payment has not yet paid back); `refund_tender_invalid` (a part's tender is neither its payment's nor
  cash).
- Applied and flagged: `refund_differs` {`refund_id`, `sold`, `calculated`} when the bill is not the server's working;
  `refund_tenders_differ` {`refund_id`, `sold`, `calculated`} (each a list of {`payment_id`, `amount`}) when the parts
  are not the allocation rule's; `rounding_differs` {`refund_id`, `payment_id`, `sold`, `calculated`};
  `approval_missing` {`permission: refund`}; `cash_without_drawer` {`refund_id`, `counter_id`}; `after_day_close`
  {`business_date`, `refund_id`}.
- Status: `refunded` once every unit of every charged line is refunded, else `partially_refunded`.

**Line shares (the server's working).** One rule, `RefundCalculator::sale()`, reusing B2's
`SplitCalculator::byItem` (no third allocation): the order's bill split into two checks, `refunded` and `kept`, with
each line's weights its refunded and kept units. The refund's figures are the `refunded` check of every unit refunded
so far, *this refund included*, less the `refunded` check of the units refunded before it (cumulative differencing).
When every unit is refunded the cumulative share is the order's `bill` itself (the device's, as the customer paid),
and with none it is zero. Why: each refund is its share of service charge and SST by largest remainder, as a split
check would be, and the refunds of an order always add up to its bill exactly, however it is refunded in parts.
`byItem` needs a server `Bill` with lines: the reducer works it from the order's lines and discounts with the outlet's
charges now (`BillCalculator`). A rate changed between the sale and a part refund would show as `refund_differs`
(rates are outlet settings and rarely change; the order does not keep the rates it was sold at).

**Tender allocation (the rule the parts are checked against).** The refund's total is paid back **cash payments
first, then the others, each group in payment order**, each payment at most what it has not yet paid back. A whole
refund therefore gives each payment back exactly what it paid. Why cash first: cash is paid back at the till at once,
with no acquirer round trip, fee or settlement delay, so a part refund of a mixed sale does not open a card refund for
a few ringgit; and it is one fixed rule both copies of the reducer can follow. The device's parts stand (ADR-050): a
different split is applied and flagged `refund_tenders_differ`, never refused.

**Cash rounding of a refund part.** Each cash part is rounded on its own to 5 sen (`CashRounding::toFiveSen`, the
mirror of a payment: 25.02 → 25.00) where the outlet rounds, else 0; other tenders 0. A whole cash refund thus pays
back exactly what was collected. Part refunds may drift a sen or two from the collected total across parts (each
rounded on its own, as split parts are paid): accepted, it is the cash that changed hands.

**Cash for a card sale (C5).** A part's tender is its payment's, or `cash` for any payment (cash paid back for a card
sale). Every refund needs `refund` (managers' roles hold it; a cashier sends a manager's approval); a cashier's refund
without one is applied and flagged `approval_missing` {`permission: refund`}. That one check covers C5's "cash for a
card sale only with manager approval". **Call:** no separate flag for cash-for-card with an approval: it is allowed.

**The drawer.** Cash parts (amount + rounding) come out of the **refunding counter's** open drawer session (the
device's counter, which may not be the one that took the payment): `DrawerReducer::cashRefunded` adds them to
`cash_refunds`, so `expected` drops. With none open: flagged `cash_without_drawer`. The refund keeps
`drawer_session_id`.

**The day.** A refund is filed under the business day it is made on (`business_date`), not the sale's: that day's
reports and Z-report count it (`refunds.change_number` places it in a Z-report's range). The sale stays in its own
day's figures.

### `PaymentRefunded` {`order_id`, `refund_id`, `payment_id`, `tender`, `amount`, `rounding`, `reason`, `business_date`}

- One payment paid back, no lines: for B6's late payments (`payment_after_completion`, `payment_on_cancelled_order`):
  money taken on an order that did not need it.
- Only on a closed order (completed, partially refunded, refunded, cancelled, voided): open or held →
  `order_not_closed` (a refund at the checkout, before completion, is B10's).
- Refused: `refund_exists`, `payment_not_found`, `refund_exceeds_paid` (beyond what the payment has not yet paid back),
  `refund_tender_invalid`.
- Status unchanged. Flags: `approval_missing` {`refund`}, `rounding_differs`, `cash_without_drawer`,
  `after_day_close`, and `refund_beyond_excess` {`refund_id`, `payment_id`, `amount`, `excess`} when it pays back more
  than the order holds beyond its sale: excess = settled − everything paid back already − the sale still owed (the
  bill's total less its sale refunds for a completed order; nothing for a cancelled or voided one), at least 0.

### `ReceiptRequested`

Unchanged: a print on a completed or refunded order is the reprint. The receipt document gains the refunds.

## The order document

- `void_reason`: string|null.
- `refunds`: in the order made, each {`id`, `kind` (`sale` | `payment`), `lines` [{`line_id`, `quantity`}] (empty for
  `payment`), `bill` (the device's figures; null for `payment`), `payments` [{`payment_id`, `tender`, `amount`,
  `rounding`}], `reason`, `staff_id`, `approved_by` (the envelope's approver or null), `refunded_at`, `business_date`,
  `counter_id`, `drawer_session_id`}.
- Existing case files and stored documents gain `void_reason: null`, `refunds: []`. Migration 000009 updates
  `orders.document`, because `OrderDocument::fromArray` is strict and needs both keys. Feed changes already stored are
  not rewritten: a device that reads an old change gets a document without the keys, and T9's Dart reader should
  treat a missing key as empty.
- Each refund also keeps `command_id`, the command that made it.

## Storage

- `orders.void_reason`.
- `refunds`: PK (`order_id`, `id`), `tenant_id`, `outlet_id`, `kind`, `lines` jsonb, the bill's six figures (null for
  a payment refund), `amount`, `rounding`, `refunded` (= amount + rounding, what was paid back), `payments` jsonb (the
  parts), `reason`, `staff_id`, `approved_by`, `refunded_at`, `business_date`, `counter_id`, `drawer_session_id`,
  `change_number` (the feed change that made it, for Z-report ranges). Final once made: only new ones are inserted.
- `commands.order_revision`: the order's revision an accepted order command made, so the ledger lists an order's
  commands in the exact order applied (backfilled for stored commands by `received_at`, `sequence`).

## Reports

- `sales` and `orders.completed` count every **sold** order closed on the day: completed, partially refunded and
  refunded (the sale stands on its day; the refund is on its own day). `orders.voided` counts voids; `orders.refunded`
  the orders with a sale refund on the day (by `refunds.business_date`).
- `refunds` = {`count`, `amount`, `rounding`, `total` (paid back: amount + rounding), `sales` (the sale refunds' bill
  figures added up), `tenders` [{`tender`, `count`, `refunded`}] by the part's tender, every tender listed}.
- Records of a day: refunds filed under it, at the counter that made them; in a Z-report range by `change_number`.

## History API

- `GET /api/terminal/v1/orders`: the device's outlet's orders, newest first (`opened_at` desc, `id` desc). Filters:
  `business_date`, `date` (outlet calendar date of `opened_at`), `status` (comma list of order statuses), `tender`
  (has a payment of it), `counter` (a counter of the outlet, else 422), `q` (display number contains, case-insensitive),
  `limit` (1–100, default 50), `cursor` (opaque; 422 when malformed). Answer {`orders` [item], `next_cursor`|null}.
  Item: `id`, `number`, `display_number`, `type`, `status`, `business_date`, `counter_id`, `opened_at`, `closed_at`,
  `total`, `paid`, `refunded`, `tenders` (distinct, payment order), `items` [{`name`, `quantity`}], `flags` (count).
- `GET /api/terminal/v1/orders/{id}`: {`order` (document), `ledger` [entry]}; another outlet's or Tenant's → 404.
  Entry: `command_id`, `type`, `occurred_at`, `received_at`, `device_id`, `staff_id`, `approval` ({`staff_id`,
  `permission`}|null), `reason` (the payload's, if any), `revision`, `payload`, `flags` (the flags this command
  raised).
- Admin: `GET /api/admin/v1/outlets/{outlet}/orders` and `…/orders/{order}`, same shapes.

## What later slices need

- **B10**: refunds of split parts reuse `RefundCalculator::sale` (shares by line) or a part's own check; a refund at
  checkout before completion is a `PaymentRefunded` on an open order, refused here as `order_not_closed`: B10 lifts it
  for its case. The tender allocation rule (cash first) is `RefundCalculator::tenders`.
- **B11**: `OrderRefunded` v1 per refund of `kind: sale` (and of `kind: payment`? no: a late payment was never earned
  on). `lines[].amount` is not stored: allocate the refund's `bill.total` over its lines by unit price × quantity
  (largest remainder, `Money::allocate`). `order_version` = the order's revision after the refund. A POS void is of an
  unpaid order: no CDP event.
- **B13**: `voided_at` = `closed_at` of a voided order; refunds are in `refunds` (by `business_date`).
- **T9** and the Android app: the reducer copy needs the three commands, `RefundCalculator` (byItem differencing, cash
  first), the new codes and the document's `refunds` and `void_reason`. History screens read the two endpoints.

## Calls the map did not make

- **Voids** go in `status.json`, beside cancelling, rather than in a file of their own. A void does not check that
  the kitchen has the lines (sent lines come with B9). Only `open` can be voided: `held` is `illegal_transition`,
  paid is `order_has_payment`, closed is `order_closed`.
- **A refund of an order that is not completed** reuses `order_not_completed` instead of adding a new code.
- **The tender rule:** cash first, each payment up to what it has left. A device's other split is **flagged**
  `refund_tenders_differ`, not refused (ADR-050).
- **Cash rounding** is applied to each cash part on its own. Line refunds can therefore drift a few sen from the
  sale's own rounding; a whole refund pays back exactly what was collected.
- **Cash for a card sale** is covered by the same `refund` approval; it is not a separate permission.
- **`PaymentRefunded`** is accepted only on a closed order (`order_not_closed` otherwise; B10 may lift this).
  `refund_beyond_excess` flags an amount over what the order holds beyond its sale.
- **Refund figures** are recalculated at the order's charges now, with the bill split by item. A difference is
  flagged `refund_differs`.
- **Storage:** added `commands.order_revision` (the ledger's order, backfilled), the refunds' `command_id` and
  `orders.refunded`.
- **Reports:**
  - `orders.completed` and `sales` include orders that were refunded later; the refund counts on its own day.
  - `flagged_orders` lists only orders closed on the day: a refund's flag raised on a later day shows in the
    history and ledger, not in that later day's summary.
  - The summary schema's `flagged_orders.status` now allows `partially_refunded`.
- **History:**
  - `status` filters by order statuses as a comma list: the device maps "Paid" to `completed` and "Refunded" to
    `partially_refunded,refunded`.
  - `q` matches the display number **and item names**: the prototype's search says "order #, item, or payment".
    Payment search is not built.
  - `business_date` is the day the order was opened on.
  - Items list unvoided lines as name × quantity, as f04 shows.
- **HTTP:** `{order}` is constrained to a UUID on both APIs, so a malformed ID is the router's 404 and never reaches
  Postgres's uuid cast. The `status` rule is `OrderHistory::statusRule`, one closure both controllers use.
- **`commands.occurred_at` is stored in UTC** (`CommandProcessor`): before, the device's offset was dropped on write.

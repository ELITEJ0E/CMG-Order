# POS pipeline API: what the data pipeline reads

The POS backend's read-only API for the data pipeline (B13), under `/api/pipeline/v1`: each Tenant's outlets and menu,
and each outlet's sold and voided orders and refunds, as documents for the warehouse's `raw_<slug>_genie` (ADR-002,
ADR-007). The data pipeline's `genie` source loads them (`data-pipeline/genie`).

| File | What |
|---|---|
| `openapi.json` | The API, generated from the code (`php artisan scramble:export --api=pipeline`). |
| `order.schema.json` | An order. |
| `refund.schema.json` | A refund of an order's lines. |
| `outlet.schema.json`, `category.schema.json`, `item.schema.json` | An outlet, a menu category, a menu item. |
| `examples/*.json` | One page of each route, hand-written, Hungry House-like: a takeaway paid in cash with rounding, a dine-in with service charge and an item discount, a split paid by two tenders, a voided order, and a line refund. The data pipeline's fake POS API serves them. |

## Signing in

Every request carries the data pipeline's service token from Keycloak (client credentials as `data-pipeline`,
audience `pos-api`) and names its Tenant in `Genie-Tenant-Id`. One client reads every Tenant (ADR-044). The Tenant
must be active with the `pos` entitlement, or every route answers 403 `pos_not_entitled`. Neither service client opens
the other's API: a `backoffice` token is refused here, and a `data-pipeline` token on `/api/admin/v1`.

## The five resources

| Route | Answer | Order |
|---|---|---|
| `GET /outlets` | `{outlets, cursor, has_more}`: every outlet, active or not | by ID |
| `GET /categories` | `{categories, cursor, has_more}`: every menu category, active or not | by ID |
| `GET /items` | `{items, cursor, has_more}`: every menu item, active or not | by ID |
| `GET /outlets/{outlet}/orders` | `{orders, cursor, has_more}`: the outlet's orders written after the cursor | by the change that last wrote each |
| `GET /outlets/{outlet}/refunds` | `{refunds, cursor, has_more}`: the outlet's refunds of lines made after the cursor | by the change that made each |

`limit` is 1 to 500, 100 by default. Read on with the answer's `cursor` while `has_more`.

## Cursors

The lists (outlets, categories, items) are read whole each time: start without a cursor and page by it.

Orders and refunds are read **per outlet** after a cursor over the outlet's change numbers (ADR-050: each outlet's
changes are numbered from 1 in commit order, with no gaps). Every write of an order is one change, and each order
carries the number of the change that last wrote it, so the cursor is **exact**: no order is missed or read twice,
with no lookback window. Store each answer's `cursor`, even an empty page's (it is the one sent), and send it next
time. Without one, the outlet is read from its first order.

A cursor is opaque, and bound to its resource and outlet: another resource's or another outlet's cursor, or a
malformed one, is 422 `invalid_cursor`. A cursor past the outlet's last change is 409 `cursor_ahead`, as after the POS's
database was restored from a backup: drop that outlet's cursor and read it again from the start (the documents are
merged by key, so reading again is harmless).

## What is served, and when an order comes back

Orders whose status is `completed`, `partially_refunded`, `refunded` or `voided`. Open and held orders are not facts
yet: they are served once they close. **Cancelled** orders (dropped at the counter before payment) are no sale and no
write-off, and are never served. A **merged-away** order (two tables' orders made one) is never served: a merge needs
both orders open and unpaid, and its lines reach the warehouse on the order it went to. **Training** orders never reach
the server (B15r).

An order is served **again** whenever a command writes it again: a refund, a payment paid back after completion, a
member linked, a kitchen move. Its `order_version` (the order's revision) rises each time: keep the highest. A refund
is served once, under the business day it was made on, which is not the sale's.

Refunds are only those of an order's **lines** (`sale`). A payment paid back on its own (an overpayment, a split part
paid back) changes what the order's payments hold, so it shows in the order's `payments` and `collected`, as the CDP
counts it. A refund of lines does not change `collected`: the refunds resource carries it.

A voided order is an unpaid order written off after it reached the kitchen: `completed_at` is null, `voided_at` is when
it was voided, its lines are those charged, `collected` is 0 and `payments` is empty.

## No deletions

The POS deletes no order, refund, outlet, category or item. Records are deactivated (`active: false`), and a served
order never leaves the served statuses. There is nothing to reconcile (ADR-007).

## Personal data stays in the POS and the CDP

No member, phone, name, email or consent, no staff ID or name, no order or line note, no table and no receipt email
is served (ADR-022, `docs/PRODUCT.md`). Orders by member are the CDP's, which receives every sale. Each schema has
`additionalProperties: false`, so a field is only ever added on purpose. `captured_offline` says only that the till
could not reach the CDP.

## IDs

The POS's own UUIDs (outlets, categories, items, orders, lines, refunds), the same the CDP receives. A line ID is unique
only within its order, and a refund ID only within its order: key lines by (`pos_order_id`, `line_id`) and refunds by
(`pos_order_id`, `refund_id`). A Demo Tenant's readable IDs (`data-pipeline/genie/ids.py`) are the Demo's own; treat
both as opaque text.

## One mapping

An order document is the CDP's `OrderCompleted` v1 `data` without `member`, built by the same code
(`App\Domain\Cdp\PosEvents::order()`), with `placed_at` and `voided_at` added; a refund's `lines` and `refund_total`
are its `OrderRefunded` v1 `data`'s. So the CDP and the warehouse never disagree on a sale. Totals are the device's
bill, as on the receipt; each line's `promotion_discount` and `net` are the server's working of the lines, which does
not depend on the outlet's rates. Documents are built when read, so a mapping fix reaches every order on the next full
read. Money is in sen, times in UTC with milliseconds, business dates in the outlet's time zone.

## Versions

A field added is a new schema property, with a test, in `/api/pipeline/v1`. A field removed, renamed or changed in
meaning is `/api/pipeline/v2`.

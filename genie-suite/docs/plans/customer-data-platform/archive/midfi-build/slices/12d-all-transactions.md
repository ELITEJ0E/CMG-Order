# Slice 12d — All Transactions

**Outcome:**
- **Staff see every order the CDP recorded,** Walk-ins and voided ones included, on a list under *Understand*, as the midfi's `transactions.html` shows: a period, four KPIs, and a paged table with a filter on each column, *Edit Columns* and *Export*.
- **Each order opens on a page of its own,** as the midfi's `transaction.html` shows: every field, its items, how the total was reached, the points it earned and spent, the Voucher it used, and for a Member, their orders so far.
- **The CDP throws away no order data** (the user, 2026-11-02: "Do not throw away order data"): every order event is kept for good, and each order's lines, service charge, tax and refunds are stored on it, which POS and the Mini Program Backend already send and the CDP has dropped until now.

*Status: built 2026-11-02 (see Result). Designed the same day; D11 revised and D15 added the same day, after the user's "Do not throw away order data". Slice 12 left the prototype's All Transactions out (its *Not in this slice*); the user asked for it on 2026-11-02, pointing at the midfi's `transactions.html` and `transaction.html` (in `reference/Customer Data Platform/files/midfi/`).*

## Decisions (with the user, 2026-11-02)

| # | Question | Decision |
|---|---|---|
| D1 | What the page shows | **The midfi's two pages.** The fields nobody sends (payment method, item and category names, outlet name, type, city and state) **show as IDs now, and names later** (the user: "IDs now, names later"): item, category and outlet IDs until the POS menu API and an outlet list exist (POS contract §5), then their names, with no change to this page's shape. No payment method until a producer sends one. No contract change. |
| D2 | How fresh | **Live** (the user: "Live"): read from the Customer API's own records, so an order shows as soon as the CDP processes it, today included. |
| D3 | Who can open it | **Every CDP user** (`cdp.view`), analysts included. The Member ID links to the profile only for users with `members.view_personal`. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D4 | Where | **`/transactions`, first under *Understand*** in the sidebar, as in the midfi; an order at `/transactions/{id}` (the CDP's own ID for the record, since a `pos_order_id` is the producer's). *Back to All Transactions* keeps the list's filters, sort and page (they are in the URL). A Member profile's *Visits* rows open the order too, and then the way back is the profile. |
| D5 | What a row is | **One POS Order:** from POS or the mini program, with or without a Member, voided or not. *Order No* is its `pos_order_id`. Its **status** is *Completed*, *Voided*, *Refunded* (refunds reach what was collected) or *Partly refunded*. *Grand Total* is what was collected (`totals.collected`). The period takes the order's **business date**, as every CDP figure does. |
| D6 | The period | **The analytics' period picker:** the last 28, 91 (the default, the midfi's 90) or 364 days, **up to today** (D2), not the last Closed Day. No comparison period: the midfi's *compared to* changes none of its figures. |
| D7 | The KPIs, over the filtered list | **Orders** (with how many are voided); **Member Orders** (and their share of orders); **Sales**: collected less refunded, voided orders left out, with the average order (the midfi's *Gross Sales*, renamed because the CDP's *gross* is the items before discounts); **Points Earned**: the earn entries on those orders, less what refunds took back. |
| D8 | The table | **The midfi's default columns:** Order No, Date, Outlet, Channel, Member ID (or *Walk-in*), Grand Total, Points. **Edit Columns** adds: Time, Day Part, Order type, Status, Tier (at the order), Items (count), Gross, Promotion discount, Voucher discount, Service charge, Tax, Refunded, Points spent, Points expire, Captured offline. The choice is kept per browser. <br>• **A filter on each column,** as the midfi: *contains* for Order No; from–to for dates; a tick-list of the values present for Outlet, Channel, Order type, Status, Day Part and Tier; *Member* or *Walk-in* plus *ID contains* for Member ID; min–max for money and points. Active filters show as chips. <br>• **Sort** on any column; **25, 50 or 100 rows** a page. <br>• Filters, sort and page live in the URL and run in the database, so a list of millions pages as fast as one of hundreds. |
| D9 | Export | **A CSV of the filtered list,** every column, streamed, for every CDP user (D3). It holds Member IDs and no personal data, so it is not the PDPA export. |
| D10 | The order page | As the midfi, from what the CDP holds: <br>• **Header:** Order No; date and time, outlet, channel, the Member's ID or *Walk-in*; the status when not *Completed*. <br>• **KPIs:** Grand Total; Points Earned (the earn rate on the order, and the tier); Order type (via the channel); Member (ID, tier and Lifecycle Stage), or *Walk-in*. <br>• **Order details:** every field on the record, Day Part and the tier at the order included. <br>• **Items:** each line's item ID, category ID, combo ID, qty, unit price, discounts and net, and what refunds took off it. An order recorded before this slice says its lines were not kept. <br>• **Payment breakdown:** gross, less promotion and Voucher discounts, plus service charge and tax, equals collected; then refunded and net. *Paid by* waits for a payment method (D1). <br>• **Points:** earned (rate and tier), spent on the order (points-to-cash, with its discount), taken back or given back by refunds and voids, and when the earned points expire. <br>• **Voucher:** the copy the order used, its Voucher, and the Campaign Broadcast or Automation run credited (ADR-034), linking to them. <br>• **Member, all time:** tier now, Lifecycle Stage (as of the last Closed Day), orders, *order N of M*, total spent, average order, first and last order. <br>• **Other orders from this Member,** newest first, 10 a page. <br>A Deleted Member's orders say *Deleted Member*, with no link and no Member card. |
| D11 | Storage: everything sent, in tables | On `genie_cdp_customer`, beside D15's events: <br>• **`pos_order_lines`:** `tenant_id`, `pos_order_id`, `line_id`, `item_id`, `category_id`, `combo_id`, `qty`, `unit_price`, `promotion_discount`, `voucher_discount`, `net`. A newer `order_version` replaces the order's lines (the earlier version stays in its event). <br>• **`pos_orders.service_charge` and `tax`**, null when not sent. <br>• **`pos_order_refunds`:** one row per `OrderRefunded`: its `event_id`, `order_version`, `refund_total`, when it happened, and the amount that counted (capped at what was left to refund, as today). **`pos_order_refund_lines`:** its `line_id`, `qty` and `amount`. `pos_orders.refunded` stays their sum. <br>• Fields a producer adds beyond the contract stay in the event (D15), and reach a column when the contract names them. <br>• The migration fills all of it from the stored events, and none have been deleted (dev never ran the prune; staging's would first have deleted around 27 November). Only the dev seeder's orders, made without events, keep no lines, and their page says so. |
| D12 | Speed | An index on `pos_orders (tenant_id, business_date, completed_at)` for the period. Points and the tier come from `point_entries (tenant_id, pos_order_id)` and `member_tier_changes`, joined for the page's rows only, except when a filter or sort needs them. Checked on a scratch Tenant of 2,000,000 orders (as slice 12 did): each page of the list and its KPIs under half a second, on the Customer API's connection. <br>*As built:* points earned and spent, the tier and when points expire are **stored on `pos_orders`** (kept current by `PointsLedger::tally` and `settleOrder`), not joined, so every column filters and sorts on one table. Pages are read by a **deferred join** (sort the IDs only, then load those rows), and a page past the middle **from the end** in the reversed sort. Indexes: `(tenant_id, business_date, completed_at, id)`; `(tenant_id, outlet_id \| channel \| order_type \| tier, business_date)`, whose tick-lists are read by a loose index scan; trigram indexes for *Order No* and *Member ID contains*. Day Part sorts on the Kuala Lumpur time less five hours, so the day starts at 05:00. |
| D13 | Names later (D1) | Outlet, item and category cells take a name when one is known and fall back to the ID, in one place, so the menu API and an outlet list fill them in without touching the page. |
| D15 | Keeping the events | **`pos_events` stays the permanent, append-only record** of every order event, as delivered: each version, each refund, the envelope, and any extra field. Nothing deletes it (`dfb66cd` stopped the 30-day prune). <br>• **Personal data is stripped once processed:** an offline capture's `member.phone`, `first_name` and `email` are removed, and the Member it reached is written in their place as `member_id`, with `captured_offline` kept. These are the customer's details, held on the Member, not the order's. A failed event keeps them until it is retried and processed, so a fix can still sign the customer up. The migration strips the events processed so far. <br>• A Deleted Member's orders and events stay, with the Member ID only, as their `pos_orders` do today. <br>• One table rather than a second copy: the inbox already holds each event once, by `event_id`, so it also serves as the history. At about two events an order, a Tenant's 2,000,000 orders is 4,000,000 rows of about 1 kB each, which Postgres holds without partitioning. |
| D14 | The table component | **A ledger table in `@genie/ui`,** not in the CDP: header sort and filter popovers, filter chips, *Edit Columns*, the pager and rows per page, driven by one column definition each, as the midfi's `tablefilter.js` is. The midfi's *All Members* uses the same pattern, so the Members list can take it later; this slice uses it for All Transactions and the order page's other orders only. The URL state and the queries stay the app's. |

## Pieces

| Piece | What |
|---|---|
| Storage | Migration: `pos_order_lines`, `pos_orders.service_charge` and `tax`, `pos_order_refunds` and `pos_order_refund_lines`, the period index, the backfill from `pos_events`, and stripping personal fields from processed events (D15). `ApplyPosEvent` writes the lines and totals on `OrderCompleted`, a refund and its lines on `OrderRefunded`, and strips the event it processed. |
| Reading (`App\Customer\Orders`) | `OrderLedger`: the filtered, sorted, paged list and its KPIs for a period; `OrderRecord`: one order with its lines, points, reservations, Voucher copy and credit, and the Member's summary and other orders. Both on the Customer API connection, scoped to the Tenant. |
| Staff UI | `pages/Transactions/Index.vue` and `Show.vue`; the ledger table in `@genie/ui` (D14); the CSV export route; the sidebar entry; *Visits* rows on the Member profile linking to the order. |
| Docs | `CONTEXT.md`: *POS Order* gains its lines, service charge, tax and refunds; *Order Line*, *Order Refund*; *POS Event* kept for good with its personal fields stripped. An ADR: the CDP keeps every order event for good. `01-product.md` (the analytics list); `04-slices.md`; `handoff.md`. |

## Verification

- Pest: lines and totals stored, replaced by a newer version; each refund and its lines kept, its capped amount, the sum on the order; an extra field kept in the event; personal fields stripped once processed and kept on a failed event; no prune deletes an event; the backfill; the list's period, each filter, sort, paging and KPIs (voided and refunded orders, Walk-ins, a Deleted Member); the order page's sections, the Voucher credit, the Member link only with personal-data permission; another Tenant's order is a 404; the export's rows and columns.
- The fake POS and fake mini program send lines already: their orders show items.
- The scratch Tenant's timings (D12).
- Headless browser as Hungry House: the list, filters, columns and export; an order with a Voucher and points; a Walk-in; a voided order; back to the list with its filters.

## Not in this slice

- Payment method, item and category names, and outlet details (D1).
- The midfi's comparison period (D6), its global search bar, and *Synced* badge.
- Loading lines to the warehouse, and basket size or item analytics (slice 12's *Not in this slice*).
- The prototype's *Order Behaviour*, *Channels* and *Outlets* pages.

## Result (2026-11-02)

Built as designed, with these changes:
- **Points and tier are columns on `pos_orders`,** not joined from `point_entries` and `member_tier_changes` (D12): a filter or sort on them would otherwise join for every order in the period. The ledger keeps them current; the migration filled them.
- **A voided order keeps its tier.** The backfill set the tier on orders with a Member only, which left voided ones blank; fixed, with a test.
- **The order page's *Other orders* is a plain paged table,** not the ledger table (D14): ten rows with no filters need none of it.
- **The tick-lists show the values in the period only,** read by a loose index scan rather than `distinct` over the period.

**Speed (D12),** on a scratch Tenant of 2,000,000 orders, end to end through `OrderLedger` (deleted since):
- The default 91 days: 187 ms (28 days 96 ms, 364 days 139 ms), the page and its KPIs.
- Sorts: Grand Total descending 172 ms, Member 117, Tax descending 267, Points expire descending 280, Day Part 299.
- Filters: 31–218 ms, *Order No contains* and *Member ID contains* included.
- Pages: page 10,000 183 ms, the last page 131 ms, the last by Grand Total 212 ms, the middle by Grand Total 353 ms.
- **One case is over:** the middle page (10,001 of 20,000) sorted by Day Part takes 510 ms, since the time key has no index. The pager has only *Previous* and *Next*, so only an edited URL reaches it.
- The new indexes: about 14 MB each for the four tick-list ones, 42 MB and 127 MB for the two trigram ones, 95 MB for the period one.

**Verification:**
- Pest: 750 pass and 1 skipped, the paused translation check. New: `Transactions/TransactionsTest.php` (40: the period up to today, each filter, every sort with empty cells last, paging from either end against the same rows, the KPIs with voided and refunded orders, Walk-ins and a Deleted Member, the tick-lists from the period, the order page's sections and Voucher credit, the Member link only with `members.view_personal`, another Tenant's order a 404, the export's rows and columns) and `Pos/KeepOrderDataTest.php` (11: lines and totals, a newer version, refunds and their lines, the extra field, stripping and the failed event, no prune, the backfill). Pint, `@genie/ui` lint and its 7 new `filters` tests, the CDP's `lint:check`, `types:check` and build clean.
- `fake_pos.py` and `fake_mini_program.py` pass unchanged; their orders have lines, refunds, points and tier, and no processed event keeps a phone, name or email.
- Browser, headless, as Hungry House's owner: the list, its KPIs and the sidebar entry; filters on several columns and their chips; sorting; *Edit Columns* kept after a reload; the export (`transactions-2026-10-28-to-2026-11-02.csv`); an order with a Voucher and points, a Walk-in, a voided and a refunded order; *Back* to the list with its filters; *Clear all*; no sideways scroll at phone width; a profile's *Visits* row to its order and back. No console errors. Fixed on the way: a number filter's input crashed the min–max popover (`trim` on a number), and an order whose tier was blank showed *at —*.

**Changed 2026-11-04 (the user):**
- **Orders counts refunded orders and not voided ones** (D7); the card still says how many were voided, and the list still shows them. *Member Orders* follows, so its share is of the same orders.
- **Sales brings in nothing from an order refunded in full,** as before (collected less refunded), and its *average order* now leaves such orders out too: it is over the orders that brought money in, neither voided nor refunded in full.
- **A Net Total column** (D8): what an order came to after refunds, nothing for a voided order, as a Member's Total Spent counts it. It takes Grand Total's place among the default columns, so a partly refunded order shows what it kept; Grand Total stays in *Edit Columns* and keeps meaning what was collected, as on the order page. The export gains it. The order page's *Net* and a Member profile's *Paid* read the same field.
- **No filter by default:** every order shows until the user sets one. (A default leaving out refunded and voided orders was tried the same day and dropped.)
- Timings on a scratch Tenant of 2,000,000 orders (deleted since), page and KPIs: 91 days 83 ms, 364 days 144 ms, Net Total descending 139 ms, a Net Total filter 67 ms, the last page 70 ms.

**Changed again 2026-11-04 (the user, [ADR-039](../../../../../adr/039-the-cdp-reports-orders-and-gross-sales.md)):** the KPI card is **Gross Sales**, as the midfi names it: the items before discounts, service charge and tax, refunds not taken off, voided orders left out. Its average order is over *Orders*, refunded ones included. This replaces *Sales* and the average over the orders that brought money in, above. The Net Total column is unchanged: an order's own figure.

**Staging:** redeploy to stop the 30-day prune (`dfb66cd`) before 27 November, when it would first delete events, then run the migrations.

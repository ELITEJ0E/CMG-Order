# Slice B8: order history, voids and refunds

*The map for B8's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), C5 and the B8 row. Read first:*
- *`docs/adr/050-*.md`;*
- *`notes-B5.md` ("How a later slice adds a command");*
- *`notes-B6.md` (payments, the receipt document, the late-payment flags and what B8 must do with them);*
- *`notes-B7.md` ("For later slices": refunds in `DayRecords`, the drawer's `cash_refunds`, `DatedCommand`);*
- *`notes-B2.md` (`SplitCalculator::byItem`'s allocation, `CashRounding` on negative amounts);*
- *`notes-B3b.md` (`Permission`: `void_order`, `refund_order` or the names it chose).*

*Keep notes in `notes-B8.md`.*

## Goal

A manager can find any of the outlet's orders, see what happened to it, reprint its receipt, void an unpaid order, and refund a paid one in whole or by line. Money goes back the way it was paid.

The prototype:
- inventory §4.12, §3 `p20back`, the approval flow §4.11;
- screens `f04`, `f05`, `f11`–`f13` in `reference/screens/`. Look at the filters, the detail's ledger, and the refund dialog's wording for each tender.

## Commands (the B5 recipe; ADR-050's rule: refuse only what can't apply, flag what the till did)

- **`OrderVoided`:** an unpaid order closed because the kitchen already has it (the history's "Void order"; dine-in's sent lines come in B9).
  - It carries a void reason (B4's reasons) and the manager's approval.
  - It's distinct from `OrderCancelled` (no PIN, nothing sent).
  - Voiding an order with a payment is refused (`order_has_payment`): that's a refund.
- **`OrderRefunded`:** a refund of a completed order, whole or by line (line IDs with quantities).
  - **The amounts are the device's,** checked by the server and flagged on difference. A line's refund is its share of the bill: its net after discounts, plus its share of service charge and SST, allocated as `SplitCalculator::byItem` allocates. Reuse it, or extract the shared allocation: don't write a third one. A whole refund is the total collected.
  - **Each tender gets back what it paid, cash first or in payment order:** decide, and record the rule with cases. Cash refunds round to 5 sen (the mirror rule).
  - **Refunding cash for a card sale** (C5's exception) needs the approval, and is flagged when it is missing.
  - **The order status** becomes `partially_refunded` or `refunded` (B2's machine).
  - **Refunds are final records:** a `refunds` table, the refund in the order document.
  - **A cash refund** comes out of the refunding counter's drawer (`cash_refunds`, notes-B7).
  - **The refund is filed under the business day** it's made on (`DatedCommand`), so it lands in that day's Z-report or a supplement.
  - **Refunding more than was paid, line by line or in total, is refused** (`refund_exceeds_paid`). That can't apply, since nothing was paid to give back.
- **`PaymentRefunded`:** gives back one payment with no lines. It is for B6's flagged late payments:
  - a payment on a cancelled order;
  - the excess of a payment after completion.
  
  It carries the payment ID, the amount and the approval.
- **The existing `ReceiptRequested` with `print`** is the reprint: the history's Reprint sends it. Nothing new is needed; check the receipt document shows refunds, so a reprint after a refund is right.

## History (online reads, terminal API)

- **`GET /api/terminal/v1/orders`:** the device's outlet, with filters as in `f04`/`f11`:
  - date or business day;
  - status (paid, refunded, voided, cancelled; v0.8 dropped Unpaid as a filter);
  - tender;
  - counter;
  - a search on the order number.
  
  Paged by a cursor, newest first. Each item has number, time, type, total, status, tenders and flags count.
- **`GET /api/terminal/v1/orders/{id}`:** the order document, plus its **ledger**: every applied command for the order in order, with its type, time, staff, approver and reason. Flags sit beside the command that raised them.
- **The admin API** gets the same two reads (for the Back Office), per outlet.
- **The device keeps** the current day's orders from the change feed (T4). These reads are for everything older, and for the ledger.

## Not in B8

- voiding a sent line on a table (B9);
- refunds of split parts (B10);
- the CDP's `OrderVoided` and `OrderRefunded` events (B11's outbox: leave a note of what they need);
- training mode (B15).

## Tests

- **Reducer cases:**
  - void with and without approval (flag);
  - void of a paid order refused;
  - whole refund on cash, card and mixed;
  - line refund with service charge and SST shares, checked by hand;
  - cash rounding on a cash refund;
  - refund to cash of a card sale, with and without approval;
  - over-refund refused;
  - a second partial refund up to the rest;
  - `PaymentRefunded` for each B6 flag.
- **The drawer:** expected cash after a cash refund, and the day's Z-report showing refunds (counts and totals); a refund on a later day going in that day's Z-report.
- **History:** filters, paging, search, outlet and Tenant isolation, the ledger's order and contents.

## Checks before handing back

- `composer test` passes; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed.
- `git status` lists only `apps/pos/**`, `docs/plans/pos/notes-B8.md` and `docs/adr/050-*.md` (if a protocol rule changes).
- **The test database is shared.** T3's worker may be running the backend on this worktree's test database (`genie_pos_testing_pos`) for its emulator check. Before your **first** test run, message the coordinator ("B8: ready to run tests") and wait for the go-ahead. After that, run freely.
- Another worker is building the Flutter app in `apps/pos-terminal`: don't touch it, or `docs/plans/pos/plan.md`.

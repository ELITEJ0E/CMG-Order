# Slice B2: money and order rules

*The map for B2's worker. The plan is [plan.md](./plan.md) ("Money", C3, C4). Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, in `apps/pos` (built by B1: read `notes-B1.md` first). Keep notes in `notes-B2.md`.*

## Goal

The POS's domain rules as plain PHP under `apps/pos/app/Domain`, with no Laravel, no database and no I/O; B1's arch test enforces this. Every rule's worked cases are language-neutral JSON fixtures in `apps/pos/resources/contracts/rules/`. One Pest test runs every fixture, so whatever client is built later can test its own copy against the same files. This follows the precedent of `packages/genie-period`'s shared cases (CDP W19; look at how its JSON fixture is laid out and run).

Later slices build on these types: B5 (orders and the totals check), B6 (payments), B7 (the day close), B10 (split bill). Name things so those slices read naturally.

## Sources

- `prototype-inventory.md` §5: "Money rules" (`totals()`, `bill30()`), "Status transitions", "Entities"; §4.8 checkout, §4.9 split bill, §4.10 discounts.
- The prototype itself, `reference/20261207 - POS Hi-Fi Prototype v0.8 (local preview).html`, one inline script. Extract the script to the session scratchpad, don't read the 1.8MB file whole, and read `totals`, `r05`, `bill30`, `DISCOUNTS`, the split code (`sp4-*`, `splitbills`), and the seeded tables (T3 is the worked example: total RM 151.58, cash RM 151.60, rounding +0.02, screenshot `reference/screens/e34*`). Use its seed data to write fixtures that reproduce the prototype's figures.
- ADR-041 (`docs/adr/041-discount-and-cash-vouchers.md`): the bill order.
- ADR-039 and the CDP's `OrderCompleted.v1` schema (`apps/cdp/resources/contracts/genie-pos-cdp/events/OrderCompleted.v1.schema.json`): its per-line `promotion_discount` and `net`, and the totals `gross`, `promotion_discount`, `voucher_discount`, `service_charge`, `tax` and `collected`. The rules must produce every figure that event needs, so B11 only maps them.

## What to build

1. **`Money`**: an immutable amount of integer sen in MYR. Add, subtract, compare, multiply by a quantity, and apply a rate in basis points with half-up rounding to the sen. `allocate(array $weights)` splits an amount by the largest remainder, never losing a sen. No floats anywhere, including in fixtures: amounts are integer sen and rates are basis points.
2. **Cash rounding**: `CashRounding::toFiveSen(Money)` follows Bank Negara's rounding mechanism (1–2 sen down, 3–4 up to 5, 6–7 down to 5, 8–9 up). It returns the rounded amount and the adjustment. Only cash uses it.
3. **Charges** (outlet settings, a value object): the service charge in basis points and whether it applies to takeaway lines (the prototype: no); SST in basis points and whether it applies to takeaway lines (the prototype: yes, C4). Defaults are never hard-coded in the rules: fixtures pass them.
4. **Modifiers**: a modifier group has a min, a max, required and options. Some options take a quantity. `ModifierSelection` validation returns typed violations (required group missing, over max, under min, unknown option). The unit price is the item price plus the chosen options × their quantities.
5. **Lines and merging**: a line has an item, a unit price, options, a quantity, a note, a takeaway flag, a discount and a state. `LineMergeKey`: unsent lines merge when the item, options, note, takeaway flag and discount all match. Sent, voided and split lines never merge.
6. **Discounts**, POS-owned only, as the prototype's `DISCOUNTS`:
   - a bill-level percentage with an optional cap;
   - a bill-level flat amount;
   - an item-level percentage or flat amount on the first eligible line of a category, never more than that line's price.
   - At most one bill-level discount per order (a typed error otherwise).
   - Member vouchers, points, rewards, the partner voucher and the staff meal are **out** (C3). Note in `notes-B2.md` where they would plug in.
7. **The bill** (`BillCalculator` → `Bill`), in ADR-041's order:
   - gross = Σ unit × qty;
   - less discounts, allocated to lines in proportion to their gross (largest remainder), so every line has its discount and its net;
   - service charge = rate × the net of the lines it applies to (dine-in lines only; the prototype's `net × (1 − takeaway/sub)` is the same thing, done per line in sen);
   - SST = rate × (the net of the lines it applies to, plus the service charge);
   - total;
   - for cash only, the rounded amount and the rounding.
   
   Each rounding step is half-up to the sen, applied once at bill level, not per line. Record where the results differ from the prototype's float `r2` steps, and why, in the notes, and keep the prototype's figures where they agree.
8. **Split** (`SplitCalculator`):
   - **Equally** into 2–6 parts: equal parts, the last absorbing the leftover sen.
   - **By amount**: amounts that must sum to the total, or a typed error.
   - **By item**: each check holds whole lines or a share of a line. Each check's discount share is in proportion to its subtotal, and each check gets its own service charge and SST. The checks' totals must sum to the whole bill's total, and the last check absorbs any difference.
   - Cash rounding applies per part, when that part is paid in cash (B6).
9. **State machines**: enums with `canTransitionTo()` and a `transitionTo()` that throws a typed exception. The transitions are the inventory's "Status transitions":
   - Order: open, held, completed, cancelled, voided, refunded (partial and full).
   - Line: unsent, sent, served, voided.
   - Table: free, seated, billed (the Bill state). QR is a property of a session, not a state.
   - Business day: not opened, open, closing (checks pass), closed.
   - Card payment: waiting, approved, declined.
10. **Fixtures**: `resources/contracts/rules/{rounding,modifiers,merge,bill,split,transitions}.json`, each a list of `{ "name", "input", "expected" }` (or `"error": "<code>"`), with a `README.md` saying what each file covers and that amounts are sen. Cover:
    - the prototype's own figures (T3; a takeaway order with SST only; a dine-in order with one line flipped to takeaway);
    - each discount kind and the one-bill-discount error;
    - capped discounts;
    - split equally with a leftover sen, by item with a shared line, and by amount, including a mismatch;
    - every rounding remainder 0–9;
    - every illegal transition per machine.
11. **Tests**: one Pest test per fixture file, loading the JSON and asserting through the domain classes; plus unit tests for `Money` and `allocate` (properties: parts always sum to the whole, never negative).

## Checks before handing back

- `cd apps/pos && composer test`: everything passes. `vendor/bin/pint --test`: clean.
- The arch test confirms `App\Domain` uses no `Illuminate`.
- `git status` shows only `apps/pos/app/Domain/**`, `apps/pos/resources/contracts/rules/**`, `apps/pos/tests/**` and `docs/plans/pos/notes-B2.md`.

## Out of scope

Persistence, HTTP, Laravel bindings (B5 wires them), payments as records (B6), member benefits (C3).

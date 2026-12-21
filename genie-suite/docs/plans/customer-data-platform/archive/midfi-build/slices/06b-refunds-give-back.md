# Slice 06b — Refunds give back what the order spent (review-log group E)

**Outcome:**
- **A refunded or voided order gives back the points spent on it,** as well as taking back the points it earned, which slice 6 already does (P2). A void or a full refund gives back every point; a partial refund gives back the same share of them as it refunds of what the order collected.
- **A void or a full refund gives back the Voucher copy the order used.** It is unused in the Member's Wallet again, and the Campaign or Automation that gave it no longer gets the order.
- **Points come back with their own expiry dates,** into the lots they were spent from, as if they had never been spent. Points whose date has passed expire at once.
- **The ledger records which lots every spend drew from,** so a Member's points can be traced from each earning to where they went.

*Status: designed 2026-10-30; built 2026-11-02 (see Result). D3–D14 approved with "go". The review log's answer (2026-10-29) decided that a refund reverses loyalty, superseding slice 6's Q5 and the 2026-10-28 note that spent points stay spent. The user decided D1 and D2 on 2026-10-30, after reading the EIOS Points Ledger artifact's credit-lot model.*

## Decisions (with the user)

| # | Question | Decision |
|---|---|---|
| D1 | A partial refund | **Points pro rata; the Voucher only on a full refund or a void.** A refund of RM10 of an order that collected RM40 gives back a quarter of the points spent on it, rounded down, as the points it earned already follow its refunds. A copy cannot be split, so it comes back only when the whole order is refunded or voided. |
| D2 | The expiry of points given back | **Their own dates.** The ledger records which lots each spend drew from, and a give-back returns the points to those lots, keeping their dates. Points whose date has passed expire at once. A fresh term was rejected: spending points about to expire on an order, then refunding it, would renew them. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D3 | What counts as given back | **Only what was spent on the order through its reservations:** points held for points-to-cash (mini program) and the Voucher copy held for the order (mobile app). Points spent on a Reward stay spent: the exchange bought a copy, and that copy is what comes back when an order using it is refunded. Staff adjustments are never reversed. |
| D4 | How the give-back is worked out | **Like the earning (P2): what the order should have spent, as it now stands, against what has been posted.** For each confirmed points reservation of the order, the points given back should be: all of them if the order is voided, otherwise `floor(points × refunded ÷ collected)`. One entry posts the difference. So repeated events change nothing, refunds count in any order, and a newer `OrderCompleted` that un-voids the order takes the points again. |
| D5 | The entry | **A new kind, `given_back`,** linked to the order and the reservation: positive when points come back, negative when an un-void takes them again. It is a credit like any other (D7 of slice 6): it pays back a negative balance first, and only the rest returns to lots. |
| D6 | Which lots get points back | **The lots the spend drew from, the latest-expiring first.** When part of a give-back paid back a negative balance, the rest goes to the lots whose dates leave the Member the most time. A lot never holds more than its own `points`. |
| D7 | Recording where spends went | **`point_lot_spends (point_entry_id, point_lot_id, points)`, one row per lot an entry took from or returned to.** Every debit writes rows (a spend, a take-back, an adjustment, an expiry), and every give-back writes negative ones. For each lot, `points` = the sum of its rows + `remaining`, which a test checks. The EIOS artifact's `points_allocation`. |
| D8 | Spends made before this slice | **Rebuilt by replaying each Member's ledger in order,** with the ledger's own rules (lots that expire first, the order's own lot first for a take-back), and marked `inferred`. The migration checks that the replay ends with every lot's stored `remaining`. A Member whose replay disagrees keeps no rows, and is listed in the migration's output: their old spends come back, if ever, as a new lot with the programme's term from the give-back's day. |
| D9 | Points that come back already expired | **Expired in the same transaction**, by the ledger's expiry, so the balance is never briefly too high. The Member's history shows `given_back` and then `expire`. |
| D10 | The Voucher copy | **On a void or a full refund (`refunded` = `collected` > 0), the copy is unused again** (`used_at` and `reservation_id` cleared), and the reservation records `returned_at`. A copy whose Voucher has ended, or whose days have passed, is unused but not listed in the Wallet, as any such copy. An un-void uses it again if it is still unused; if another order has used it since, it stays with that order (the discount was given all the same, as in slice 6's P3). An order that collected nothing can only be voided to give its copy back. |
| D11 | Campaign credit | **An order whose copy was given back is not credited,** like a voided order: `stg_cdp__voucher_uses` leaves out reservations with `returned_at`. If the copy is used again on another order, that order is credited to the same outreach. A partial refund keeps the credit, with its sales less the refund, as now. |
| D12 | When it applies | **To refunds and voids that arrive from now on.** Orders refunded or voided before this slice keep what they spent: staff can adjust points by hand. |
| D13 | Loyalty analytics | **`given_back` nets against points spent** in `cdp_points_daily` and the Member's points facts: points spent are spends less give-backs. The data test that each day's columns add up to the change in outstanding (13g) covers the new kind. |
| D14 | What staff and the app see | **The points history shows *Given back* with the order,** in the Member page's Points panel and in the consumer API (kind `given_back`, consumer contract v0.16). The Wallet shows the copy again. POS sees only the balance (`points_balance`), as now. |

## Pieces

| Area | Change |
|---|---|
| Customer API | Migration: `point_lot_spends` (with `inferred`), `reservations.returned_at`, the replay (D8). `PointKind::GivenBack`. `PointsLedger`: debits and expiry record spends; `settleSpends(PosOrder)` (D4–D6, D9); `VoucherHolds` or `ApplyPosEvent` gives the copy back and takes it again (D10). `ApplyPosEvent` settles spends after every completion, void and refund. |
| Warehouse | `raw_cdp` loads `reservations.returned_at` (loader grants); `stg_cdp__voucher_uses` leaves out returned uses; the points marts count `given_back`; unit tests. |
| Staff | *Given back* in the Points panel's kinds (`loyalty.ts`). |
| Consumer API | `PointsHistoryEntryResource` documents `given_back`; contract v0.16, re-exported spec. |
| Fakes | `fake_pos.py` refunds an order and sees its earning taken back; `fake_mini_program.py` refunds a points-to-cash order and sees the points come back; `fake_mobile_app.py` has POS void an order that used the Voucher and sees the copy back in the Wallet. |

## Docs

- `slices/06-loyalty.md`: Q5 and D7 point to this slice.
- `contracts/genie-pos-cdp.md` v0.7, §4.3: a refund or void gives back the points and the Voucher spent on the order (D1, D10); the deferred note goes.
- `contracts/genie-mini-program-cdp.md` v0.16: the `given_back` kind; its orders' refunds give back points-to-cash.
- `apps/cdp/CONTEXT.md`: *Give-back*; *Points Ledger* and *Point Lot* gain the spends record; *Direct Attribution* leaves out given-back copies.
- `decisions-for-review.md`, `pr-readiness.md`, `handoff.md`: group E built.

## Verification

- **Pest:**
  - a void gives back every point spent and the copy; a newer completion takes them again;
  - a partial refund gives back a quarter of the points for a quarter refunded, rounded down; two refunds in any order give back the same; a full refund gives back the rest and the copy;
  - points come back to their own lots, latest-expiring first; points past their date expire at once;
  - a give-back first pays back a negative balance;
  - a copy used by another order since stays with it on an un-void;
  - a Reward's points stay spent when an order using its copy is refunded; the copy comes back;
  - every lot's `points` equals its spends plus `remaining`, after a mix of earns, spends, take-backs, give-backs and expiry;
  - the replay rebuilds the spends of a ledger written before the slice, and leaves a Member whose replay disagrees without rows.
- **dbt:** a given-back use is not credited; a reused copy credits its new order; the points marts net `given_back`.
- **Scripts:** the three fakes as above.
- **Browser (Hungry House, desktop and 390 px):** a Member's Points panel shows *Given back*.
- **Baseline:** the `apps/cdp` row with Pint, `types:check` and `lint:check`; `dbt build` for the CDP models.

## Not in this slice

- Giving back what was spent on orders refunded or voided before it (D12).
- Refunds of a Reward exchange itself: points spent on a Reward stay spent (R11, in [slice 13c](./13c-member-account-and-reward-shop.md)'s design).
- Line-level refunds: the CDP uses `refund_total`, not the refunded lines.
- A double-entry journal on top of the lots (the EIOS artifact's "not now").

## Result (2026-11-02)

**Built as designed, with the differences below.** Paused mid-build on 2026-10-30 at the user's word, and finished on 2026-11-02.

**Checked:**
- **Pest:** `apps/cdp` has 677 passing tests and 1 skipped (it was 664 and 1). Pint, `types:check` and `lint:check` are clean, and `ContractTest` matches the re-exported spec (0.16.0).
  - New: `tests/Feature/Loyalty/GiveBackTest.php`, 13 tests, one or more per point of the verification above. After each test, every lot's `points` must equal its spends plus `remaining`.
- **The migration on dev:** the replay rebuilt 37 spends over 29 entries; no Member's replay disagreed with their lots, and every lot adds up.
- **dbt:** `dbt build --select tag:cdp` passes, PASS=138, after a load as of 2026-11-01. New unit test `cdp_voucher_uses_leave_out_copies_given_back` (a given-back use is not credited, and the copy's next order is); `given_back` rows in the two points marts' unit tests. On dev, the one returned reservation is in `raw_cdp` and not in `stg_cdp__voucher_uses`. `tests/test_cdp_source.py` passes (22).
- **Scripts:** `fake_pos.py` refunds RM21 of a RM42 order and sees 42 points become 21; `fake_mini_program.py` refunds a points-to-cash order in full and sees the 100 points back (the balance as it was before the order); `fake_mobile_app.py` has the till void the order that used the RM5-off Voucher and sees the copy back in the Wallet, unused.
- **Browser (Hungry House, as the owner, desktop and 390 px; nothing wider than the screen):** the mini program fake's Member's Points panel lists *Given back*, +100, with the order.

**Differences from the design:**
- **The mini program fake checks the balance, not the history:** the points history is the app's only (R1), so the mini program cannot read `given_back`. The consumer API's kind is covered by the spec and the Pest tests.
- **An un-void whose copy another order used since credits the first order again** (`returned_at` cleared), as its discount was given (P3), as well as the order that has the copy. D10 kept the copy with the other order; D11 did not say which order is credited.
- **`raw_cdp.reservations` loads in full once more** (`reload=1`), so `returned_at` exists in the warehouse before `stg_cdp__voucher_uses` reads it.
- **`cdp_optional_source` treats a relation with no database as a unit test's fixture**, so a model built on it can be unit-tested.
- **The append-only check for `point_lot_spends` is its own test,** as the shared check's order spends no points, so it writes no spends to refuse.


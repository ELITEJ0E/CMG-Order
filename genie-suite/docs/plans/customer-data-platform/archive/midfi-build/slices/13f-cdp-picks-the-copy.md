# Slice 13f — The CDP picks the copy a hold uses

**Outcome:**
- **The app holds a Voucher, not a copy.** The CDP takes one of the Member's unused copies of it by a rule written down once, and the reservation records which copy it took. The same order then always credits the same Campaign or Automation run, whatever the app shows first.
- **The rule credits the latest outreach.** Copies from a Campaign Broadcast or an Automation run go first, the newest first; copies bought in the reward shop go last. Copies of one Voucher share its terms and its last day, so the choice never costs the Member anything.
- **The Wallet lists each Voucher once, with a count of its copies.**

*Status: designed and built 2026-10-30; see* Result *below. The problem was raised after slice 13e, which let copies stack: Campaign ROI credits an order to whatever issued the copy it used, and the app picked that copy. The options were compared on the [Crediting Stacked Vouchers](https://claude.ai/artifact/5KUe8augECjFHnE1w8BsEK) page; the user chose option A and its recommendations (D1–D3). Slice [13g](./13g-points-offers.md) applies the same idea to points offers, and [ADR-034](../../../../../adr/034-the-cdp-picks-what-an-order-uses.md) records it for both.*

## Decisions (with the user)

| # | Question | Decision |
|---|---|---|
| D1 | How an order is bound to a Campaign when copies stack | **The CDP picks the copy by a fixed rule** (option A). Rejected: the order carrying the message it came from (option B, kept for when SMS links or push exist, layered on top), a Voucher per Campaign (C), and deciding in the warehouse (D). |
| D2 | The rule's order | **Copies from a Campaign or an Automation first, the newest first; then the rest, the oldest first.** A bought copy is never marketing's. |
| D3 | The Wallet's shape | **One entry per Voucher, with a count; the app holds by `voucher_id`.** |

## Decisions on the design (approved: "go")

| # | Question | Proposal |
|---|---|---|
| D4 | The rule, exactly | Among the Member's unused copies of the Voucher with no open hold: those whose Voucher Issue's `source` is `campaign` or `automation`, by `issued_at` newest first; then every other (`reward`, and slice 7's `segment`), by `issued_at` oldest first; ties by ID. Written once, on `MemberVoucher` (a `creditOrder` scope), and used by the hold and by tests. |
| D5 | Every copy is held on another order | **The rule's first copy among them is taken, and its hold there is released**, as slice 7's D7 lets a hold leave the order it was on (an abandoned cart must not block the next). A free copy is always taken before a held one. |
| D6 | The same Voucher held on the same order again (say, a new `amount_due`) | Its hold on the order is released and the rule picks again, which normally gives the same copy back. As now, holding any Voucher on an order releases the Voucher held on it. |
| D7 | The hold request | `voucher_id` replaces `member_voucher_id`. No unused copy of it is **`404 voucher_not_found`** ("The Member holds no unused copy of this Voucher"), so `409 voucher_used` goes. The answer keeps `member_voucher_id`, the copy taken, and adds `voucher_id`. |
| D8 | The Wallet | One entry per Voucher with an unused copy: `voucher_id`, `copies` (its unused copies, held ones included), the terms, `applicable`, `not_applicable_reason` and `discount` as now, and **`holds`**, a list of the orders it is held on (`reservation_id`, `order_id`, `discount`, `held_until`), which replaces `held`. `member_voucher_id` and `issued_at` go. Sorted soonest to expire first, then by name. |
| D9 | Race between two holds | None new: a hold already locks the Member's `MemberPoints` row first, so a Member's holds take turns, and the rule reads the copies after that lock. The picked copy is still locked, as now. |
| D10 | The contract | **Consumer contract v0.14** (§3.5). The only callers are the fakes, so the change breaks nothing deployed (as slice 13e, D5). |
| D11 | Campaign ROI | **No change.** The reservation still names the copy, and `cdp_campaign_orders` follows it. |

## Pieces

| Piece | What |
|---|---|
| `MemberVoucher` | `scopeCreditOrder()`: D4's order, joining the copy's Voucher Issue. |
| `VoucherHolds::hold()` | Takes a `voucher_id`; picks the copy by D4 and D5 under the Member's lock; releases what D5 and D6 release. |
| `Wallet`, `WalletEntry` | Grouped by Voucher: the count and the open holds. |
| Consumer API | `HoldVoucherRequest` (`voucher_id`), `WalletVoucherResource` (D8), `VoucherReservationResource` (+ `voucher_id`), `VouchersController`'s docs (no `voucher_used`). Re-export `openapi.json`; `info.version` 0.14.0. |
| Fake mobile app | Holds by `voucher_id`; with a bought copy and a Campaign's copy of one Voucher, the hold takes the Campaign's. |

## Docs

- Consumer contract **v0.14**: §3.5 (the Wallet by Voucher, the hold by `voucher_id`, the rule in one line) and §4 (`voucher_used` gone).
- **ADR-034**, *The CDP picks what an order uses, and the credit follows* (new, for 13f and 13g).
- `apps/cdp/CONTEXT.md`: *Wallet*.
- `slices/13e-reward-copies-and-tiers.md` D4: a note that 13f supersedes it.
- `handoff.md`, `pr-readiness.md`.

## Verification

- **Pest:**
  - with a bought copy, an older Campaign copy and a newer Automation copy of one Voucher, three holds take the Automation's, then the Campaign's, then the bought one;
  - a copy held on another order is taken only when no copy is free, and its old hold is released;
  - holding again on the same order releases the first hold and picks again;
  - the Wallet lists the Voucher once with `copies` 3 and its `holds`;
  - no unused copy is `404 voucher_not_found`;
  - an order using the Campaign copy is credited to its Broadcast (`cdp_campaign_orders` is unchanged, so a Pest check of the reservation's copy suffices);
  - `ContractTest` matches the re-exported spec.
- **Scripts:** `fake_mobile_app.py`.
- **Baseline:** the `apps/cdp` row, with Pint, `types:check` and `lint:check`.

## Not in this slice

- The order carrying the message it came from (option B): it needs an SMS link or push (group H).
- Points offers: slice 13g.

## Result (2026-10-30)

**Built as designed, except for the differences below.**

**Checked:**
- **Pest:** `apps/cdp` has 653 passing tests and 1 skipped (it was 650 and 1). Pint, `types:check` and `lint:check` are clean, and `ContractTest` matches the re-exported spec.
  - New tests: the rule's order (an Automation run's copy, then a Campaign Broadcast's, then a Reward's); a held copy taken only when none is free, with its old hold released; holding again on the same order picking again.
  - Changed tests: the Wallet's and the reservation's shapes, holds by `voucher_id`, `404 voucher_not_found` for a used Voucher. Slice 13e's test of two bought copies now holds them in the rule's order, the oldest first.
- **`fake_mobile_app.py`** passes every step: it holds by `voucher_id`, sees `copies` and `holds`, gets `404 voucher_not_found` once its only copy is used, and sees the Reward's Voucher once with `copies` 2.

**Differences from the design:**
- **The verification's ROI check** was not written as its own test. The order's credit follows `reservations.member_voucher_id` as before, and the rule tests check which copy that is.
- **`Reservation::memberVoucher()`** is new: the reservation answers its copy's `voucher_id`.

**Not done:** `fake_pos.py`, `fake_mini_program.py` and `sso_smoke.py` were not re-run. 13f touches none of their paths. No browser check: 13f changes no staff page.

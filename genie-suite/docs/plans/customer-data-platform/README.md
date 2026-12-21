# Customer Data Platform: plans

The CDP's backend and its midfi screens are built and merged to `main` (MR !3, 2026-11-04, and the follow-ups since). The next phase rebuilds its UI to the designers' **CDP hi-fi prototype v1.0** (17 Nov 2026), starting with the design system the Dashboard and the CDP share.

## What is here

| Path | What it is | Status |
|---|---|---|
| [`hifi-ui-plan.md`](./hifi-ui-plan.md) | How the CDP's hi-fi UI gets built, following the design system | **In progress** (the user's decisions are marked) |
| [`handoff-hifi-v1.md`](./handoff-hifi-v1.md) | The hi-fi build step after step: page map, what is built with its commit, what is next | **Live**: read first |
| [`campaigns-v1.1.md`](./campaigns-v1.1.md) | The Campaign module to prototype v1.1: the user's decisions, the slices K1 to K10, the log | **Live**: read first for Campaigns |
| [`deviations.md`](./deviations.md) | What the CDP builds differently from prototype v1.1 on purpose, and why; do not "fix" these when matching the prototype | **Live**: add a row with each decision |
| [`hitl.md`](./hitl.md) | Only the decisions waiting on the user, each at most 80 words (AGENTS.md, "Asking the user for a decision"); everything behind them, and the build's own calls, in [`hitl-details.md`](./hitl-details.md) | Live: answer in place |
| [`archive/hitl-closed.md`](./archive/hitl-closed.md) | HITL items answered, built or closed, under their numbers (the code cites them as "HITL n") | Archived 2026-11-25: the reasons behind what the CDP does |
| [`contracts/`](./contracts/) | The POS and mini program contracts other teams build against | Live: keep them current with the API |
| `reference/` (git-ignored) | `CDP Prototype v1.1/` (28 Nov 2026) is the current prototype, with the Campaign module; `20261128 - CDP v1.1 Post-BD Round Changes Deck v1.1.html` says what changed since the 25 Nov BD round and why, the calls to lock and the assumptions to confirm. `CDP Hi-Fi v1.0/` is the prototype groups A to D were built to; `Customer Data Platform/` holds the midfi, the briefs and the research | Designer files: never edit |
| [`archive/midfi-build/`](./archive/midfi-build/) | The record of the v1 build: product, architecture, the slice designs and results, the review log, the handoff | Archived 2026-11-19: history, not instructions |

Durable decisions are in the ADRs (`docs/adr/018` to `041`, and `043`) and the glossary in [`apps/cdp/CONTEXT.md`](../../../apps/cdp/CONTEXT.md); both link into the archive for detail.

## Still useful in the archive

- **Running and testing the CDP:** the handoff's [*Before touching code*](./archive/midfi-build/handoff.md#before-touching-code) and [*Environment gotchas*](./archive/midfi-build/handoff.md#environment-gotchas) still describe the stack as it is.
- **Why a feature works the way it does:** its slice file under [`archive/midfi-build/slices/`](./archive/midfi-build/slices/).

## What the archived docs left open

Gathered from the handoff's *TODO*, `pr-readiness.md`'s *Known gaps*, `decisions-for-review.md` and the slices, then checked against the code on 2026-11-19. Ask the user before starting any of them.

**Needs attention now**

1. **The Vouchers v2 warehouse load fix is not built,** and staging already runs Vouchers v2 (it served specs 0.6.0 and 0.18.0 on 2026-11-19). `data-pipeline/cdp/source.py` still loads `pos_orders` without `reload=1` and `reservations` with `kind = 'voucher'` only. The staging runbook warns that the CDP's dbt step fails without it (`stg_cdp__pos_orders` selects `cash_voucher_paid`), and an order that used only a cash voucher credits no Campaign. Detail: the handoff's [*TODO*](./archive/midfi-build/handoff.md#todo), item 2.

**Not built, decided or asked for**

2. ~~Move `raw_cdp` out of the Dashboard's `genie_analytics` into its own database.~~ Built: the CDP's warehouse is `genie_cdp_warehouse` ([data pipeline plan](../data-pipeline/README.md), step 3).
3. A seeder for Vouchers v2 and Campaigns, so staging shows them. Not started: there is no Campaign seeder, and `VoucherSeeder` makes discount Vouchers only.
4. The free-item Voucher (R8): `DiscountType` is still `amount` and `percent`. It waits on the backoffice's menu API. The CDP has Discount, Cash and Bonus points Vouchers (D4 built Bonus points). Hi-fi v1.0 also shows Buy 1 Free 1, Buy X Get Y, Free item, Bundle and Member price: these are proposed in the contracts (HITL 27), not built.

**Before production**

5. iSMS (staging still sends through the fake gateway), a short domain for the opt-out link (`OPT_OUT_LINK_BASE`), the privacy notice's wording on the opt-out link, a production Keycloak (HA, TLS, hostname, email) and the production warehouse load. Detail: `pr-readiness.md`'s [*Known gaps*](./archive/midfi-build/pr-readiness.md#known-gaps).

**Built without the user's sign-off**

6. ADR-032 (a Reward is a Voucher sold for points) is still *Proposed*. Slice 9d's D2 to D4 and D6 to D11 were built as proposed.

**Waiting on others, or open product questions**

7. The POS contract is a draft (Q1, Q3, Q7 and loyalty item 9 open, Q2 partly answered); how the app's orders reach the CDP (slice 7, D10) is assumed.
8. Consumer channels and M9 in v1, the email provider, the deployment model (pool or silo, data residency), PDPA erasure and a retention period.

**Deferred by design** (from *Known gaps*; still not built)

9. Translations are paused (`AppTest`'s catalogue check is skipped). Campaigns: recurring Campaigns, Member fields in templates, ROI for slice 7 and 9 sends, points as a cost, item-level food cost. Analytics: RFM, outlet filters. Segments: Lifecycle thresholds and refresh time per Tenant, names for POS's outlet, channel and order-type IDs. POS: linking a Guest order to a Member later, a staff page for failed POS events. A loyalty-enabled `MemberSeeder`.
10. Cleanup: the Dashboard's `app.blade.php` still links Hanken Grotesk; `LocaleId` and `LocaleCookie` are still copied in both apps. The 390 px sideways scroll is left to the hi-fi rebuild.

**Done since the docs were written:** the staging runbook was run (Vouchers v2 is on staging); `fake_pos.py` has a refund step (`refund_takes_back`); Pint passes on the CDP's `app/`; the POS-event prune stop is on staging.

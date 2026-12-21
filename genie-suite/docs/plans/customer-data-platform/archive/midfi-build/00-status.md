# Status: Customer Data Platform (CDP)

- Gate 1 — Product: APPROVED 2026-10-20
- Gate 2 — Architecture: APPROVED 2026-10-20
- Gate 3 — Program Design: per slice, when each slice starts
- Gate 4 — Slice plan: APPROVED 2026-10-20 ([`04-slices.md`](./04-slices.md))

## Slices
- [x] 1 Monorepo groundwork
- [x] 2a SSO tracer
- [x] 2b Portal management
- [x] 3 CDP skeleton (tracer)
- [x] 3b Shared app shell
- [x] 4 Members
- [x] 5 POS integration
- [x] 5b The Customer API split
- [x] 6 Loyalty — built 2026-10-27 ([slice 6](./slices/06-loyalty.md))
- [x] 7 Vouchers — built 2026-10-28 ([slice 7](./slices/07-vouchers.md)): staff create Vouchers and issue them to a Segment; only the mobile app uses them, through the consumer API (contract v0.7), and the POS contract (v0.5) drops the POS's Vouchers
- [x] 8 Segments — 8a (the warehouse path), 8a2 (tier and points facts), 8b (the builder and Prebuilt Segments) and 8c (membership history) built 2026-10-27 ([slice 8](./slices/08-segments.md))
- [x] 9 Broadcasting — SMS, built 2026-10-27; iSMS waits for an account, a fake gateway and the Fake phone stand in ([slice 9](./slices/09-broadcasting.md)). Push (K6) built 2026-11-02 through FCM and APNs, a fake standing in until the Mobile App Backend's team provides the credentials ([slice 9c](./slices/09c-push.md), ADR-035). An opt-out link in every marketing SMS, and *Opt in again* on the opt-out page, built 2026-11-02 ([slice 9d](./slices/09d-opt-out-link.md), ADR-037)
- [x] 10 Campaigns + Automations — built 2026-10-29 ([slice 10](./slices/10-campaigns.md)): Campaigns to a Segment, now or later, replace New Broadcast and Issue to a Segment; Automations on Member Moments (joined, first visit, birthday, lapsed by each Member's rhythm); quiet hours and a Tenant-wide frequency cap at delivery
- [x] 11 Campaign ROI — built 2026-10-29 ([slice 11](./slices/11-campaign-roi.md)): direct attribution through the Voucher copy an order used, in dbt; gross profit from each Tenant's food cost %; ROI after the discount and the SMS cost; results on the Campaign and Automation pages, read-only for everyone with `cdp.view`
- [x] 12 Customer analytics — 12a built 2026-10-29 ([slice 12](./slices/12-customer-analytics.md)): the generic charts and KPI cards moved to `@genie/ui`; each Member's Lifecycle Stage history in dbt; the Lifecycle page (stages, moves, join cohorts) and the Recency Distribution, read-only for `cdp.view`, with *Save as Segment* for `segments.build`. 12b built 2026-10-29: Loyalty analytics (points outstanding and their liability, points earned, spent, expired and expiring, Members by tier, tier moves) at `/loyalty/analytics`. 12c built 2026-10-29: Compare at `/segments`, readable with `cdp.view` (each Segment's run records its Visits, spend and Day Parts; a value map against all the Tenant's Members; *Side by side*), with the Library at `/segments/library`. 12d built 2026-11-02 ([slice 12d](./slices/12d-all-transactions.md)): All Transactions at `/transactions` and each order's page; every order event kept for good (ADR-036)
- [x] 13 Consumer API — 13a (mini program ordering) and 13b (points-to-cash) built 2026-10-27 ([design](./slices/13a-mini-program-ordering.md)); since 2026-10-28 (ADR-029) the Mini Program Backend owns its orders, and the consumer API serves Members, points-to-cash and completed orders as POS Events; since ADR-030 the customer signs in with a code and gets a Member Token, and since ADR-031 (v0.6) points-to-cash takes no code of its own. 13c (the Member's own account, v0.8) and 13d (the reward shop, v0.9, ADR-032) built 2026-10-29 ([design](./slices/13c-member-account-and-reward-shop.md)); K6, push, deferred (review log R10), then built as slice 9c on 2026-11-02
- [x] 15 All Members and the Member profile, as the midfi — built 2026-11-04 ([slice 15](./slices/15-members-catch-up.md)): All Members live in the Customer API (ADR-040), with cards that filter, a filter and sort on each column, *Edit Columns* and an audited export; the profile with KPI cards, grouped facts, every order with its running total, Top Items, Category Mix, the points reconciliation, Rewards Redeemed, the Member's Voucher copies and the messages they were sent. All Transactions reports Orders and Gross Sales, and a Member's figure stays Total Spent (ADR-039)
- [x] 16 Vouchers v2 — built 2026-11-11 ([ADR-041](../../../../adr/041-discount-and-cash-vouchers.md)): discount vouchers (amount or %, min spend, max discount, menu items) and cash vouchers (a payment after tax, several per order, the rest forfeited); Draft, Active, Paused, Ended; caps in total and per Member (a Campaign over the cap does not start, an Automation skips the rest and emails an alert, a Reward shows sold out); validity from the issue (N days, or to the end of the month); the birthday month Moment; `cash_voucher_paid`; the Voucher settings page (promotions, points on cash vouchers, alert emails); consumer contract v0.20, POS contract v0.9 (a cash voucher payment names its reservation)

## Notes for a fresh session
- **Start with [`handoff.md`](./handoff.md):** branches, baseline counts, environment gotchas, and what is left: every slice is built (13, the Consumer API, last, on 2026-10-29), and the follow-ups and the end-to-end walk are done. **The branch is ready for the one PR to `main`:** see [`pr-readiness.md`](./pr-readiness.md) for its summary, the known gaps and what staging needs. Decisions made without the user are in [`decisions-for-review.md`](./decisions-for-review.md).
- Requirements: [`01-product.md`](./01-product.md). Architecture decisions so far: [`02-architecture.md`](./02-architecture.md).
- The CDP is a **separate app** (`apps/cdp`, Laravel + Inertia + Vue) in this repo, so it can be sold standalone as SaaS (ADR-019). It shares `packages/ui`, `packages/i18n` and the PHP package `genie-auth` with the Dashboard.
- Staff sign in at the **Tenant Portal** (`apps/tenant-portal`) and use SSO into the Dashboard or the CDP. The portal owns Tenants, Users, roles and entitlements. One user belongs to one Tenant (ADR-021).
- The CDP is sold only to Tenants on **Genie POS** (built in-house). Not to EIOS / HH / MP API Tenants. A general-purpose CDP is out of scope.
- The CDP gets its own Customers and Loyalty analytics. The dashboard's read-only versions stay for now and are removed later.
- Campaign ROI is the core of the pitch. v1 uses direct attribution (voucher redemptions) on gross profit. Holdout groups and exposure attribution come later.
- The POS backend is its own service. Vouchers and points are not spent at the POS: Vouchers only in the mobile app, points in the mini program and the app. Automated campaigns are in v1. SaaS only.
- Each record has exactly one owner: POS owns orders, the CDP owns Members / consent / ledger / vouchers / campaigns / sends, and the warehouse holds derived facts only.
- Members live in the CDP, because the mini program and mobile app are built on it. They exist only for Tenants who pay for the CDP (P6). There is no backfill: a new CDP Tenant starts from zero Members (M8). The mini program and app are CDP-only.
- ADR-018 to 022 are accepted (`docs/adr/`).
- Promotions belong to the Menu in POS, not the CDP. CDP terms are in [`apps/cdp/CONTEXT.md`](../../../../../apps/cdp/CONTEXT.md).
- POS ↔ CDP contract draft v0.2: [`contracts/genie-pos-cdp.md`](../../contracts/genie-pos-cdp.md), awaiting POS team review. Its OpenAPI spec and event schemas are in `apps/cdp/resources/contracts/genie-pos-cdp/`.
- Three API surfaces: the staff UI (Inertia), the checkout API (for the POS backend), and the consumer API (for the mini program and app, with phone + OTP sign-in).

# ADR-018: Data ownership between POS, the CDP, and the warehouse

**Status:** Accepted

**Date:** 2026-10-20

## Context

The Customer Data Platform (CDP) is sold separately from the Analytical Dashboard. It is offered only to Tenants on POS, the in-house POS, whose backend is its own service. The CDP's mini program and mobile app are built on it. Campaign ROI is the core of the pitch, so CDP records must be joined with POS orders. POS must work offline, and must work for Tenants who do not buy the CDP. Plan: [`docs/plans/customer-data-platform/`](../plans/customer-data-platform/archive/midfi-build/02-architecture.md).

## Decision

1. **Each record has one owner.**
   - **POS** owns orders, payments and the menu as sold.
   - **The CDP** owns Members, consent, order-to-Member links, the points ledger, tiers, rewards, Vouchers, Segments, Campaigns, Automations and Sends.
   - **The warehouse** holds derived facts only; no app writes to it.
   - Orders never enter through the CDP.
2. **Members exist only for Tenants who pay for the CDP.**
   - Without the CDP, POS records no customer phone or profile. Every order is a Walk-in.
   - A new CDP Tenant starts with zero Members; nothing is backfilled.
3. **POS → CDP, synchronous:** voucher check and redemption, and points spending, at checkout. These calls are safe to retry, keyed by POS order ID, and blocked while the outlet is offline or the CDP is unreachable.
4. **POS → CDP, asynchronous:**
   - The POS backend writes an `OrderCompleted` event in the same transaction as the order (transactional outbox) and delivers it with retries.
   - The CDP resolves the phone to a Member, creating one if needed, and stores `(pos_order_id, member_id)`.
   - It credits points once per order ID and evaluates Automations.
5. **CDP → warehouse:** the CDP is a Source landing in `raw_cdp`.
   - It carries IDs and events only: no contact details, no message text.
   - For POS, the warehouse joins orders to Members through the order-to-Member link, not by phone. For this Source, that replaces ADR-013 phone matching.
6. **POS → warehouse:** `raw_genie_pos`, like any other Source. *(Revised 2026-12-03: `raw_<slug>_genie`, one per Tenant; see below.)*

**Amended by [slice 7](../plans/customer-data-platform/archive/midfi-build/slices/07-vouchers.md) (2026-10-28), after slice 13b did the same for points:** decision 3's synchronous calls at checkout are gone. Vouchers are used only in the mobile app: its backend holds one on its order through the consumer API, and the order's `OrderCompleted` uses it. POS keeps Member lookup and sign-up.

**Revised 2026-12-03** (decided by the user for the tenant generator's slice 3, [`docs/plans/tenant-generator/plan.md`](../plans/tenant-generator/plan.md), decision 2): decision 6's POS source, `genie`, **lands per Tenant**, in `raw_<slug>_genie`, not in one `raw_genie_pos`, and the Dashboard's genie staging reads every `raw_%_genie` schema, found when a model compiles (ADR-002, "Raw landing", amended the same day). A raw order is an ADR-007 document: `OrderCompleted` v1's `data` without `member` (personal data stays in the CDP: `docs/PRODUCT.md`), plus `placed_at` and `voided_at`, money in sen; IDs are the ones the CDP gets. Until Genie orders have a real origin (the Back Office, the CDP or the POS: undecided), its loader reads a Demo Tenant's files (`data-pipeline/genie/`); only the loader changes when that is decided.

## Refinements (2026-10-21, slice 5)

Decided with the user while designing [POS integration](../plans/customer-data-platform/archive/midfi-build/slices/05-pos-integration.md) (D7):

- **The CDP keeps a slim record of every completed POS order, Walk-ins included:** its IDs, outlet, dates, channel, order type, amount collected, whether it was voided, and its Member when it has one. This widens decision 4's `(pos_order_id, member_id)` link to every order.
- The record holds no lines and no personal data. **POS still owns orders**, and the warehouse is still the home of order facts; the CDP never creates or changes an order.
- What Walk-in records are for is still open ("identity resolution"). They leave room for claiming a past order later and for Walk-in vs Member counts.
- A **Visit** is a recorded order that has a Member and was not voided: the customer came in and had a meal. A voided order is kept but is not a Visit.

## Refinements (2026-10-23, orders from every channel)

Decided with the user after comparing four options: POS owns every order; orders split by channel (the POS's in POS, the app's in the CDP); the CDP owns every order; a new Order service owned by neither.

**Amended by [ADR-029](029-mini-program-backend-owns-its-orders.md) (2026-10-28), which supersedes ADR-027:** the mini program's backend owns mini program orders. The CDP records one only once it is completed, from the same `OrderCompleted` event as a POS order, with `channel: mini_program`.

- **The POS backend owns every order, from every channel:** the POS, the mini program and the mobile app, and later a kiosk, QR table ordering or delivery platforms. The POS is one client of it.
- **An app or mini program order** is placed in POS with the Member's `member_id`. The CDP learns of it from the same `OrderCompleted` event as a POS order, and keeps only the slim record above.
- **Where a new module goes:** with the record it cannot exist without. Anything that must work for Tenants without the CDP cannot live in the CDP.
  - Order-side modules go to POS: ordering channels, delivery platforms, kitchen display, inventory, e-invoicing, payments.
  - Member-side modules go to the CDP: Loyalty, Vouchers, referrals, stored value, feedback.
- **Why not the others:**
  - Splitting by channel gives orders two owners, the option rejected below.
  - The CDP owning every order breaks offline checkout and Tenants without the CDP (decision 2).
  - A new Order service is this option under another name.
- **Proposed, to agree with the POS team:**
  - A remote ordering API: pay before preparation, online payment, pickup time, order status.
  - The CDP's Consumer API, not the app, calls it, so the app has one API and the POS one trusted client.
  - An order history read API with lines for the app, since the CDP's record has none.
  - Payments stay on the POS side.

- **Inside the CDP**, the Customer API keeps its records (Members, consent, POS Orders, and later the ledger and Vouchers) in its own database ([ADR-025](025-cdp-customer-api.md)). An app order goes through the Customer API, which places it with POS (the remote ordering API above).

## Considered options

| Option | Why rejected |
|---|---|
| Members owned by the POS backend, CDP extends them | The mini program and mobile app are built on the CDP. Member identity belongs with them. |
| Members always on for POS Tenants, with only marketing features paid | Product decision: Members are part of the paid CDP |
| Orders sent through the CDP API | Two owners of orders, and double counting against POS extraction |
| Points earned through a synchronous call at checkout | Breaks offline checkout; a CDP outage would block sales |

## Consequences

- A CDP outage or an offline outlet never stops a sale. Earning is queued and redemption is blocked.
- For Tenants without the CDP, the dashboard's member KPIs (Performance Customers, member penetration) show the Missing Mart empty state.
- A Tenant who buys the CDP has no member history before activation. Signing Members up (POS prompt, QR, app) is v1 scope.
- Personal data lives in the CDP database only. PDPA requests are handled there. Deleting a Member keeps anonymised order links, so warehouse facts survive.

## Related

- [ADR-002](002-multi-tenant-warehouse-topology.md), [ADR-013](013-canonical-member-identity.md), [ADR-019](019-cdp-and-dashboard-separate-apps.md), [ADR-020](020-campaign-direct-attribution-first.md)

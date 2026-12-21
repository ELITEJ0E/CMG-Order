# ADR-027: The CDP owns mini program orders until POS takes them

**Status:** Superseded by [ADR-029](029-mini-program-backend-owns-its-orders.md) (2026-10-28)

**Date:** 2026-10-27

**Amends:** [ADR-018](018-cdp-data-ownership-and-flow.md)'s refinements of 2026-10-23 (POS owns every order, from every channel)

## Context

ADR-018 has POS own every order, the mini program's included: the CDP's Consumer API would place a mini program order with POS through a remote ordering API, and learn of it from the same `OrderCompleted` event as a POS order.

POS is another team's, and its remote ordering API does not exist yet. The user wants the mini program to take orders now, and to spend points only there, as points-to-cash with an OTP (CDP slices 13a and 13b, 2026-10-27). They decided:
- **The CDP owns mini program orders, and pushes them to POS later,** when that team is ready (slice 13a, D10).
- **POS will be where every channel's orders are processed** (P4). So a paid mini program order must look to the rest of the CDP like any other completed order.
- **No kitchen, staff orders page or push for now** (P6).

## Decision

1. **The Customer API owns mini program orders** (`app/Customer/Ordering`, in its own database, [ADR-025](025-cdp-customer-api.md)): Dine-in Sessions, their orders and lines, Pickups, Checkouts and payments.
2. **POS still owns its own orders.** Nothing about the POS API's order events changes.
3. **The CDP prices every mini program order** from the outlet's menu (a `MenuSource`; a file per Tenant for now, POS's menu API later) and the Tenant's ordering settings. It never takes a price from the mini program.
4. **A paid Checkout becomes a POS Order** with the Checkout's ID as its `pos_order_id` and `channel: mini_program`. Earning, tiers, Visits and the Member's history then work as they do for the POS.
5. **Payments go through a `PaymentGateway` interface.** Only a fake gateway exists, and the app refuses to make it in production. A Checkout paid at the counter stays unpaid in the CDP until POS can report it.
6. **When POS takes these orders,** the CDP pushes each one with its Checkout ID, and POS carries that ID on the order, so the order never earns twice. Ownership then moves to POS as ADR-018 planned, and the CDP keeps only its slim record.

## Considered options

| Option | Why rejected |
|---|---|
| Wait for POS's remote ordering API | The user wants mini program ordering now, and the API is another team's, with no date. |
| Build ordering in POS ourselves | POS is another team's (slice 13a, D9). |
| Have the mini program send its totals | The CDP would earn points on prices it did not set. |

## Consequences

- **For a while, orders have two owners:** the POS's in POS, and the mini program's in the CDP. This is the split ADR-018 rejected, accepted as a stage: the push ends it.
- **Mini program ordering works only for Tenants with the CDP,** and only while the CDP is up. The POS is unaffected.
- **A counter payment is not seen by the CDP yet,** so such a Checkout earns nothing until the push brings POS's report.
- **The warehouse does not see mini program orders** until POS has them, since it extracts orders from POS. The CDP's POS Order records do have them.
- **The real gateway, a kitchen view and staff tools** are still to come, as is the push.

## Related

- CDP slices [13a and 13b](../plans/customer-data-platform/archive/midfi-build/slices/13a-mini-program-ordering.md)
- The [consumer API contract](../plans/customer-data-platform/contracts/genie-mini-program-cdp.md)
- [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-025](025-cdp-customer-api.md)

# ADR-025: The Customer API keeps its own database inside the CDP

**Status:** Accepted

**Date:** 2026-10-23

## Context

The CDP holds two kinds of data with different needs:
- **Members, consent, POS Orders and Visits,** and later points, Vouchers and orders from the app. POS checkout and the mini program and app depend on them, so they are on the critical path.
- **Segments, Campaigns, Automations and Sends.** They are used by staff and run in the background.

The user asked on 2026-10-22 to split the two. A reference written in another chat (`docs/plans/customer-data-platform/CDP_HANDOFF.md`, removed on 2026-10-30; in git at `65049c3`) proposed a separate "Customer Core" app with Kafka and ClickHouse. That proposal knows nothing of Tenants, POS, PDPA or slices 4–5. Plan: [slice 5b](../plans/customer-data-platform/archive/midfi-build/slices/05b-customer-api-split.md).

## Decision

1. **The Customer API is part of the CDP app (`apps/cdp`) and has its own database, `genie_cdp_customer`.**
   - It holds Members, consent, POS Orders (Walk-ins included) and Visits, and the POS integration. Loyalty, Vouchers and app ordering join it later.
   - The rest of the CDP, with the app's own tables, stays in `genie_cdp`. Only the Customer API is split out.
2. **The Customer API is made of modules, not services:** Members, Orders, Pos, and later Loyalty, Vouchers and Ordering. One database gives checkout one transaction (holding a Voucher, spending points, crediting points once per order).
3. **The boundary:**
   - Only the Customer API writes its data.
   - The rest of the CDP reads it only through the Customer API's own PHP classes, never with a query across the two databases.
   - Pest architecture tests enforce this.
4. **The checkout API gets its own web processes and queue workers.** The Customer API has its own queue connection on its own database.
5. **Columnar storage, Kafka and an event collector come later.** v1 stays on Postgres, dbt and the database queue.

## Considered options

| Option | Why rejected |
|---|---|
| A separate Customer Core app now | Staff pages and Campaigns need names and contact details. That means an HTTP API for every read, or a copy of personal data (against ADR-022). Staff would also see two apps for one purchase. |
| One database, with modules only | The boundary would rest on code alone, and a later split would mean moving data. |
| Orders, Loyalty and Vouchers as services of their own | Checkout would need a transaction across services. POS already owns orders (ADR-018). |
| Three databases (the app's own tables apart) | A third database for small tables (user copies, sessions, cache) adds little. |

## Consequences

- **Extracting the Customer API into its own app later is mechanical.** Its data, its queue and its code are already apart.
- **No foreign keys cross the databases.** Customer API tables keep `tenant_id` without a foreign key to the Tenant copy in `genie_cdp`. Tenant scoping and the `(tenant_id, member_id)` keys still hold.
- **Two migrate commands, and two queue workers in development.**
- **Slice 8's warehouse load (`raw_cdp`) reads both databases.**

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md) (owners; refined for this split and app ordering), [ADR-019](019-cdp-and-dashboard-separate-apps.md) (runtime roles), [ADR-022](022-cdp-personal-data-at-rest.md)

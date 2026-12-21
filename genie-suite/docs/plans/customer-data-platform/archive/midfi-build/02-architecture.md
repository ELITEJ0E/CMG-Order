# Architecture: Customer Data Platform (CDP)

Decisions agreed in discussion, 2026-10-19 to 2026-10-20. Approved at Gate 2 on 2026-10-20.

## Fit

- **Separate apps in the `genie-suite` repo** (ADR-019), so each product can be sold standalone as SaaS. Each is Laravel + Inertia + Vue.

  | App | Location |
  |---|---|
  | Tenant Portal | `apps/tenant-portal` |
  | CDP | `apps/cdp` |
  | Dashboard | `backend-laravel` |

- **Sign-in:** users sign in at the Tenant Portal and use SSO (OIDC) into the Dashboard or the CDP (ADR-021). One user belongs to one Tenant. POS users are provisioned by the portal and sign in to POS directly.
- **Shared packages:** `packages/ui`, `packages/i18n`, and the PHP package `genie-auth`. No app imports another app's code.
- **CDP runtime roles from one build**, each scaled and deployed on its own, each with database credentials for only what it needs:
  - `web` — CDP staff UI
  - `api` — `/api/v1` checkout endpoints for the POS backend, on Octane, with service tokens
  - `api-consumer` — mini program and mobile app API, on Octane. Customers sign in with phone + OTP. Rate-limited and scaled separately, because traffic spikes after broadcasts. *Changed 2026-10-27 (slice 13a): `/api/v1/consumer`, called by the mini program's backend as the service client `genie-mini-program`, not by customers; no sign-in, and its own rate limit per Tenant. The OTP comes with points-to-cash (13b).* *Built 2026-10-27 (slice 13b): an OTP Challenge authorises each points-to-cash spend, sent through an `OtpSender` (a log driver in dev, refused in production), and limited per Member and per device (`Genie-Device-Id`).* *Built 2026-10-27 (slice 9): in production, codes go through the SMS gateways (`SmsOtpSender`).* *Changed 2026-10-28 (slice 7): the mobile app's backend is its second client, `genie-mobile-app`, and the only one that uses Vouchers.*
  - `queue:broadcast` — SMS / email / WhatsApp sending. *Changed 2026-10-27 (slice 9, ADR-028): SMS is sent by the Customer API, as `DeliverSms` jobs on its own `customer` queue; there is no separate broadcast worker.*
  - `queue:default` — imports, segment evaluation, audience snapshots
- **Shared UI:** components used by both products move from `backend-laravel/resources/js/components` to `packages/ui` (e.g. `DashboardPanel` → `Panel`).
  - The Customers and Loyalty components (`CohortHeatmap`, `MemberChurnTiles`, `ActionableSegmentsTable`, `MemberVisitFrequency`, …) stay shared until the Dashboard's versions are removed, then move into `apps/cdp`. *Changed 2026-10-29 (slice 12, D3): the Dashboard retired those components (IA v0.3). Only the generic charts and KPI cards are shared: `@genie/ui/components/charts` (`TrendLineChart`, `TrendBarsChart`, `Sparkline`, and the new `ShareBar`, `StackedHistogram`, `CohortTriangle`) and `@genie/ui/components/kpi`. They carry no copy; callers pass every label.*
  - They are moved, not copied.

## Data

Each record has exactly one owner:

| Owner | Owns |
|---|---|
| POS backend (its own service) | Orders, payments, the menu as sold |
| CDP: the Customer API's DB (`genie_cdp_customer`, schema `cdp_customer`, `customer` connection; ADR-025, 2026-10-23; schema ADR-038) | Members and profiles, consent history, POS Orders (order-to-Member links, Walk-ins included), points ledger, tiers, rewards, vouchers and redemptions, and app orders until POS accepts them. Exists only for Tenants who pay for the CDP (P6). |
| CDP DB (`genie_cdp`, schema `cdp_app`; ADR-038) | Segment definitions, campaigns, automations, audience snapshots, templates, sends and delivery events, and the app's own tables (Tenant and user copies, sessions, cache). Holdout assignment is added with R4. |
| Tenant Portal | Tenants (IDs used by every product), Users, roles, entitlements |
| Dashboard control plane (`genie`) | Data sources, source credentials, ingestion runs |
| Warehouse | Derived facts only. Rebuildable, never written by apps. |

- The CDP's two databases are each their own logical database; only the Customer API writes its own, and the rest of the CDP reads it through the Customer API's classes, never with a query across both (ADR-025). Each is separate from the control plane and the warehouse (same principle as ADR-002). It can share the Postgres instance for now, but no code assumes it does.
- **Segments:** the definitions are stored in the CDP DB. Rules are compiled to SQL and run against the warehouse's **member-profile marts** through a single `SegmentFacts` interface, on a read-only `warehouse` connection that can read only schema `cdp`. Preview counts are live and not stored. Matching Member IDs go to the Customer API for names in PHP; no query spans the two. A daily run records each Segment's membership in the CDP DB ([slice 8](./slices/08-segments.md)). *Built 2026-10-27 (slice 8c):* `segments:evaluate` queues each Segment's run once the night's marts are built, and `segment_runs` and `segment_memberships` reach `raw_cdp` the next night. At send time, an **audience snapshot** (recipients plus holdout assignment) is written to the CDP DB and never changed afterwards. *Changed 2026-10-29 (slice 10, D7): no holdout assignment; the snapshot is `campaign_audiences`.*
- **Member-profile marts** (schema `cdp`, rebuilt nightly as of the last Closed Day): `cdp_member_profile`, one row per Member, every Member including lapsed and never-visited, with the facts that have one value per Member (last Visit, usual gap, Lifecycle Stage, favourite outlet, consent, birth month, …); and `cdp_member_daily`, Visits and amount collected per Member, day, outlet, channel and order type, which every window is summed from when the query runs. Until POS exists, both are built from the CDP's POS Orders in `raw_cdp`. Their columns are a contract (dbt model contracts), because saved segment rules refer to them.
- **Shared definitions** (Member identity, Active Member, churn) are defined once in dbt. They are used by both the CDP and the dashboard's remaining member KPIs. *Exception (slice 8, D3):* the CDP's Lifecycle Stage is judged against each Member's own visit rhythm. *Changed 2026-10-29 (slice 12, D4): the Dashboard's churn bands (30 and 60 days) stay as they are, since the Dashboard will drop its customer pages.*
- **Sends** are partitioned by month.
- **`raw_cdp`** carries IDs and events (Members without names or contact details, POS Orders, consent changes, segment memberships, audience snapshots, holdouts, sends, deliveries, redemptions, ledger entries), but no message text or contact details. It holds the full birthday; the marts expose birth month only (ADR-022). Names, phone, email, gender and notes stay in the CDP. It is loaded for every Tenant at once by the CDP's step of the nightly batch build (ADR-003), after the Dashboard's step and independent of it.

## Flow

```mermaid
flowchart LR
  POS[POS]
  CDP[(CDP DB)]
  API[CDP checkout API]
  RAWPOS[raw_genie_pos]
  RAWCDP[raw_cdp]
  DBT[dbt: fct_orders, dim_members, gross profit, member-profile mart, campaign ROI]
  DASH[Dashboard: sales, ops, menu]
  CDPUI[CDP: analytics, segments, campaigns, ROI]

  POS -->|sync: Member lookup and sign-up| API --> CDP
  POS -->|OrderCompleted via outbox, ignored if repeated| CDP
  POS --> RAWPOS --> DBT
  CDP --> RAWCDP --> DBT
  DBT --> DASH
  DBT --> CDPUI
  CDP --> CDPUI
```

1. **Earning points is asynchronous:**
   - POS writes the `OrderCompleted` event in the same transaction as the order (transactional outbox), then sends it on.
   - The CDP credits points once per POS order ID, so repeated deliveries do nothing.
   - Checkout never waits on the CDP, which keeps offline outlets working.
2. **Voucher redemption and points spending are synchronous**, safe to retry, and keyed by POS order ID. They are blocked while the outlet is offline; POS shows them as unavailable. *Changed 2026-10-27 (slice 13b) and 2026-10-28 (slice 7): neither happens at the POS now. Points are held by the mini program's or the app's backend, and Vouchers by the app's, on their order ID through the consumer API; the order's `OrderCompleted` spends or uses them.*
3. **Members:**
   - The CDP resolves the phone on each `OrderCompleted` event to a Member, creating one if needed (ADR-013 normalisation).
   - It stores the link `(pos_order_id, member_id)` and emits it via `raw_cdp`.
   - The warehouse joins orders to Members by this link, not by phone, so POS Tenants need no phone numbers in the warehouse.
4. **Campaign send:**
   - The CDP evaluates the segment version against the warehouse.
   - It writes the audience snapshot and queues sends to Members with consent.
   - Provider webhooks update delivery status.
   - With R4, holdout assignment is added at this step.
5. **Automations** run on events (`MemberJoined`, `OrderCompleted`) and on scheduled conditions (birthday, lapsed after N days). Each is checked against a frequency cap stored in the CDP DB. *Changed 2026-10-29 ([slice 10](./slices/10-campaigns.md) D10, D12, D13): the Customer API records Member Moments (`joined` and `first_visit` in the transaction that caused them, `birthday` and `lapsed` daily from `member_rhythms`), and `automations:run` reads them through `MemberMoments`. Quiet hours and the Tenant-wide cap are the Customer API's Messaging Rules, applied by `DeliverSms` like consent.*
6. **ROI (v1, direct attribution)** in dbt joins `raw_cdp` (sends, redemptions, message cost) with `raw_genie_pos` (orders, gross profit) through the redemption's POS order ID. *Changed 2026-10-29 ([slice 11](./slices/11-campaign-roi.md)): until `raw_genie_pos` exists, the CDP's own POS Orders (with their gross and discounts) and each Tenant's food cost % stand in. The marts `cdp_campaign_orders` and `cdp_campaign_results` keep the food cost per order, so item costs from POS replace the estimate there.*

## Members ownership

**Decided 2026-10-20: Members live in the CDP**, because the mini program and mobile app are built on it.

- **Dependency direction:**
  - POS uses the CDP only when the Tenant has the CDP entitlement (P6). It reads that entitlement from the control plane.
  - Without the entitlement, the POS skips the member lookup, points and vouchers, and sends no `OrderCompleted` events to the CDP.
  - POS must work fully without the CDP.
- **No backfill:** POS records no customer phone without the CDP, so a new CDP Tenant starts with zero Members (M8). Orders before activation stay Walk-ins in the warehouse.
- **CDP unreachable:** for a CDP Tenant, POS behaves as it does offline. Earning is queued in the outbox, and voucher and points redemption are blocked. A CDP outage never stops a sale.

## Promotions vs Vouchers

**Decided 2026-10-20:**
- **Promotions** (discounts open to everyone, e.g. happy hour, set-meal price) belong to the **Menu in POS**. They are not part of the CDP.
- **Campaigns** are a Broadcast, handing out Vouchers or codes, or both.
- **Vouchers** are owned by the CDP.

Terms are in the *Customer Data Platform* section of [`apps/dashboard/CONTEXT.md`](../../../../../apps/dashboard/CONTEXT.md).
- **Critical path:** POS checkout lookups and app sign-in now depend on the CDP.
  - Members is its own module with its own tables and API contract, and no shared tables with the dashboard.
  - **Trigger to split Members into its own service:** its uptime target becomes stricter than what the `backend-laravel` release pace allows.
- **PDPA:** a deletion request is handled in the CDP. It removes the profile and contact details and keeps anonymised order links, so warehouse facts survive without personal data.

## Endpoints

POS ↔ CDP: see the draft contract [`contracts/genie-pos-cdp.md`](../../contracts/genie-pos-cdp.md). It covers the checkout API (member lookup and sign-up; Voucher validate and reserve, points reserve and release were withdrawn by v0.4 and v0.5), events (`OrderCompleted`, `OrderVoided`, `OrderRefunded`), CDP → POS needs, errors, offline behaviour, and Tenants without the CDP.

Mini program ↔ CDP: see the draft contract [`contracts/genie-mini-program-cdp.md`](../../contracts/genie-mini-program-cdp.md) (slice 13a). It covers the menu, Dine-in Sessions, Pickups, Checkouts, payment and, since v0.2 (slice 13b), points-to-cash with an OTP.

Other surfaces, designed in Gate 3: the mobile app, provider delivery webhooks.

## External

- Messaging providers: Meta WhatsApp Cloud API, iSMS for SMS, email TBD. Each sits behind an adapter.
  - *Built 2026-10-27 (slice 9, ADR-028):* SMS through Genie's own gateway accounts, in order of preference with failover (`SMS_GATEWAYS`), in the Customer API. iSMS's adapter is built from its documentation; until there is an account, a fake gateway stands in, refused in production. iSMS's delivery reports arrive at `GET /webhooks/sms/isms/status` with a secret token.
- POS backend: its own service. The checkout API is an HTTP contract between services. `OrderCompleted` and other events go from the POS backend's outbox to the CDP over a channel that retries delivery; the transport is chosen in Gate 3.

## ADRs (accepted)

- [ADR-018](../../../../adr/018-cdp-data-ownership-and-flow.md): Data ownership between POS, the CDP and the warehouse
- [ADR-019](../../../../adr/019-cdp-and-dashboard-separate-apps.md): The CDP and the Dashboard are separate apps in the `genie-suite` monorepo
- [ADR-021](../../../../adr/021-tenant-portal-and-staff-identity.md): The Tenant Portal owns Tenants and staff identity
- [ADR-020](../../../../adr/020-campaign-direct-attribution-first.md): Campaign attribution — direct first, holdout later
- [ADR-022](../../../../adr/022-cdp-personal-data-at-rest.md): CDP personal data is encrypted at the storage level

## Follow-ups when this is approved

- `backend-laravel/CONTEXT.md`: add CDP terms (Segment, Campaign, Automation, Audience Snapshot, Send, Voucher, Points Ledger). ~~Remove Customers and Loyalty from the dashboard Domain Page list when the dashboard versions are removed.~~ *Changed 2026-11-12: they stay.*
- `CONTEXT-MAP.md`: add the CDP and POS contexts.
- `ai-gateway`: Page Snapshots for Customers and Loyalty stay for now. *Changed 2026-11-12: the Dashboard keeps its Members and Loyalty pages, by plan entitlement, and ADR-042 (proposed) moves their Ask Genie reads to the Dashboard's AI route.*

# POS: what already exists in genie-suite

*Status: research, 2026-12-10, read-only survey of `main`. Facts only, with paths and ADR numbers. Designer files for the POS: `reference/` beside this file (Hi-Fi Prototype v0.8 and the Changes Summary/Deck v0.1→v0.8, 7 Dec 2026; not committed).*

## 1. Product framing

- **docs/PRODUCT.md** (draft, 2026-11-27): Tenants "run our POS or another system (today: MK on EIOS and MP API, Hungry House on HH)". "POS data comes in through the data pipeline, and each product reads its own warehouse." The CDP is "sold only to POS Tenants"; its Customer API "serves POS, the Mini Program Backend and the Mobile App Backend". **POS is not in the Products table.** Rules: each product owns its data; personal data stays in the CDP; designer files set the look, departures in a deviations file. Direction changes: edit PRODUCT.md first, then run `context-reviewer`.
- **Root `CONTEXT.md`:** Tenant (one brand; company name goes on receipts and invoices), Outlet (avoid store/branch/shop), Staff, Operator Tenant (Genie, id 1000), Back Office (ADR-047), Plan, Entitlement (`dashboard`, `cdp`, `mobile_app`), Role (client role per product from `genie-auth`), Permission (apps check Permissions, never Role names).
- **CONTEXT-MAP.md:** "**POS** (external service): the in-house POS; owns orders and the Menu (including Promotions)". POS → CDP (ADR-018): checkout calls + `OrderCompleted` via outbox, CDP Tenants only. POS → Data Pipeline: `raw_<slug>_genie`. Back Office → POS (ADR-047, not built): "will provision POS users and configuration; POS signs users in itself".
- **apps/cdp/CONTEXT.md:** **POS** = "Genie's in-house POS: its terminals and its backend service, the system of record for its own orders and the Menu… Avoid: Genie POS, till, main backend". Also POS Event, POS Order, Order Payment, Visit, Walk-in.
- **Framing to date:** ADR-018, ADR-021, ADR-027 and the POS contract treat POS as **another team's** service, "backend .NET or Laravel". `docs/plans/tenant-generator/plan.md` decision 1: "No POS app is in any repo". `infra/fake-pos/fake_pos.py` plays the POS backend against the CDP.

## 2. The CDP's POS-facing API

### 2.1 ADRs

| ADR | What it fixes for a POS |
|---|---|
| 018 | One owner per record. **POS owns orders, payments and the menu as sold.** CDP owns Members, consent, order-to-Member links, points, tiers, Vouchers, Campaigns. Without the CDP, POS records no phone (every order a Walk-in). Outbox to the CDP. **Order-side modules go to POS: ordering channels, delivery platforms, KDS, inventory, e-invoicing, payments.** |
| 025 | Customer API in `apps/cdp`, own database `genie_cdp_customer`; own queue `customer`. |
| 029 | **Mini Program Backend owns mini program orders.** Reports them as POS Events with `producer: genie-mini-program`, `channel: mini_program`. **Each producer reports only its own orders** (`order_not_for_producer`). |
| 030 | Customers prove their phone by OTP; Member Token (ES256 JWT). "POS keeps its own [lookup without a code], where the cashier is the check." |
| 031 | Points-to-cash is a single hold (`POST /points/reservations`) on the consumer API. |
| 032 | A Reward is a Voucher sold for points; app only. |
| 034 | The CDP picks which Voucher copy an order uses. |
| 036 | `pos_events` kept forever, append-only. |
| 039 | Orders, Net Orders, Gross Sales, Net Sales; Total Spent = collected less refunds. |
| 041 | Discount vouchers come off **before tax**; cash vouchers are a **payment after tax**. Bill order: items, less POS promotions, less one discount voucher, then service charge and tax, then payments. Cash vouchers stay in the app ("would bring back the checkout calls removed in POS contract v0.5"). |
| 043 | Anonymise replaces delete; Member ID, orders, points stay. |

Also: ADR-022 (personal data only in the CDP, encrypted), ADR-023 (consent defaults to yes under a privacy notice), ADR-013 (phone normalisation), ADR-038, ADR-019.

### 2.2 Contracts and code

- Prose: `docs/plans/customer-data-platform/contracts/genie-pos-cdp.md` (**draft v0.9, "for review by the POS team, not frozen"**); `genie-mini-program-cdp.md` (consumer API, v0.23).
- Machine-readable: `apps/cdp/resources/contracts/genie-pos-cdp/openapi.json` (Scramble export, `ContractTest`) and `events/{envelope,OrderCompleted.v1,OrderVoided.v1,OrderRefunded.v1}.schema.json`.
- Routes `apps/cdp/routes/api.php`; middleware group `api`: `AuthenticateServiceClient:genie-pos`, `SetApiTenant`, `throttle:pos-api`, `RequireIdempotencyKey`.
- Controllers `apps/cdp/app/Customer/Pos/Http/{PosMembersController,LoyaltyProgrammeController,PosEventsController}`; processing `app/Customer/Pos/{AcceptPosEvents,ProcessPosEvent,ApplyPosEvent,RetryPosEvents}`; `Producer` enum `genie-pos | genie-mini-program`.

### 2.3 Transport (contract §2)

- Base `https://{cdp-host}/api/v1`. OAuth2 client credentials, client `genie-pos`, audience `cdp-api`. No API keys.
- `Genie-Tenant-Id` on every call (CDP checks the `cdp` Entitlement); `Genie-Request-Id`; `Idempotency-Key` on every POST (72 h; replay `Idempotent-Replayed: true`; `409 idempotency_conflict` / `request_in_progress`).
- Money integer sen + `currency: "MYR"`; RFC 3339 UTC; `business_date` local; E.164; POS IDs opaque stable strings. Errors `application/problem+json` with `code`. Client timeout 3 s.
- Principles: **POS works fully without the CDP. Terminals call the POS backend, never the CDP** (open Q1). Every write retry-safe. Tenants without `cdp` make no calls.

### 2.4 Endpoints built

| Call | Shape |
|---|---|
| `GET /members/lookup?phone=&outlet_id=` | `200 { member_id, first_name, tier{code,name,multiplier_bp,perk}, points_balance, points_held, points_available, points_expiring{points,on}, points_name{one,many}, next_tier{…} }`; `404 member_not_found`; `422 invalid_phone` (Malaysian mobile only). First name only. |
| `POST /members` | `{ phone, first_name, email?, outlet_id, consent{sms,email,whatsapp}, asked_by{pos_staff_id} }`; 201 new / 200 existing. Privacy notice, every channel ticked by default. |
| `GET /loyalty/programme` | earn rate, tiers, tier counting, points name, expiry. ETag. Labels only: POS never computes points, doesn't print them. |
| `POST /events` | `{ events: [1..100] }` → `202 { results:[{index,event_id,status,code?,errors?}] }`. Envelope `{ event_id, event_type, event_version, tenant_id, occurred_at, producer:"genie-pos", data }`. Retries up to 7 days; ordering per order via `order_version`. |

**`OrderCompleted` v1 `data`:** `pos_order_id`, `order_version`, `outlet_id`, `business_date`, `completed_at`, `captured_offline`, `channel` (pos; app), `order_type` (dine_in, takeaway, delivery); `member` (`{member_id}` | offline capture `{phone, first_name?, email?, consent?, asked_by?}` | null); `lines[{line_id, item_id, category_id, combo_id, qty, unit_price, promotion_discount, voucher_discount, net}]`; `totals{gross, promotion_discount, voucher_discount, service_charge, tax, collected, currency}`; `payments?[{method: cash|ewallet|card|cash_voucher|duitnow|loyalty|other, provider?, amount, reservation_id?}]`; `reservations[]`.

**Voids/refunds:** `OrderVoided` (`pos_order_id`, `order_version`); `OrderRefunded` adds `lines[{line_id, qty, amount}]`, `refund_total`, one event per refund. A Member can be attached after payment until end of business day via a higher `order_version`.

### 2.5 Withdrawn at the POS, or not offered

- **Points-to-cash at the POS:** withdrawn in v0.4. Consumer contract v0.21: "never at the POS".
- **Vouchers at the POS:** withdrawn in v0.5 (app only); cash vouchers app only (ADR-041).
- **Lookup by member number or QR:** none. Members have `number` (`CUS-000001`) but only phone lookup exists.
- **Staff points history:** proposed, not built.
- **CDP → POS menu read** (`GET {pos}/api/v1/menu` + `MenuPublished`): "POS team to confirm".
- **Prototype v0.8 conflicts:** Member & Benefits sheet (Vouchers & Points | Discounts | Partner), 1-tap Points to cash, Scan member QR, Staff meal. Each needs a contract change or ADR.

## 3. Identity, suite shell, ownership

- **ADR-021:** Keycloak, one realm, one Organization per Tenant; OIDC through `genie-auth`; Entitlements checked server-side. **Decision 5: "POS is provisioned, not signed in through SSO… POS signs them in itself, which also works offline."**
- **ADR-047:** the Back Office (genie-backoffice) is the staff's home and will own Tenants, staff, Roles, Entitlements; until then Keycloak is the record. "POS user provisioning moves to the Back Office, and is not built."
- **`packages/genie-auth`:** `Identity`; `Entitlement` enum `dashboard|cdp|mobile_app` (**no `pos`**); `Product` `dashboard|cdp`; Roles `dashboard:*`, `cdp:*`; `AuthenticateServiceClient`, `ServiceToken`, `FakeKeycloak`. `GENIE_AUTH_MODE` local|sso.
- **Keycloak (`infra/keycloak/realm-genie.json`):** clients `dashboard`, `cdp`; service clients `genie-pos` (`dev-genie-pos-secret`), `genie-mini-program`, `genie-mobile-app` (audience `cdp-api`). Org attributes `tenant_id`, `tenant_name`, `entitlements`. Dev Tenants: Hungry House 3, Space Burger 2, Kopi Lane 9001, Genie 1000.
- **Seamless suite (`docs/plans/full-suite/seamless-suite.md`):** one sign-in, `@genie/ui` `AppShell` with a suite manifest (S4, not decided), one host per product (S2). Back Office steps wait on the mini-program team.
- **Ownership map (`docs/plans/full-suite/README.md`):** Staff → Back Office. **Outlet → Back Office for store settings**; the CDP keeps no outlet list; the outlet ID sent is open (HITL 2). **"The Menu, across POS and the Mini Program: Open, with the PM"** (merge proposal Q6).
- **Trading day:** CDP day starts 05:00, Dashboard 06:00. HITL 5–7 open (does opening hour move the business date; per outlet or Tenant; Tenant time zone). Time zone hard-coded `Asia/Kuala_Lumpur`.
- **Open:** Keycloak vs Passport (`docs/backlog/staff-identity/keycloak-vs-passport.md`); one repo or two for genie-backoffice (`docs/backlog/backoffice/merge-proposal.md`).

## 4. Data pipeline

- dlt loads each Tenant's sources; dbt one project per product; `runner/` queue `pipeline.runs` (nightly 03:00 KL, Sync per Tenant, rebuild on deploy). One login per job (ADR-044).
- Source types: `eios`, `eios_hh` (read the POS's MSSQL directly), `mp_api` (REST, ADR-007 documents), `mp_db`, `standard_csv`, **`genie`**.
- ADR-002 (rev. 2026-12-03): **Genie POS lands per Tenant in `raw_<slug>_genie`**; staging reads every `raw_%_genie` (`dbt/dashboard/macros/genie_raw.sql`); new schema needs a grant (`infra/postgres/grants/warehouse.sql`). ADR-004: keys lead with `data_source_id`. ADR-007: documents land as key + lineage + `payload jsonb`, latest-only.
- **`genie` source as built** (`data-pipeline/genie/source.py`, `ids.py`, `demo.py`): `orders` (key `pos_order_id`, payload = `OrderCompleted` v1 `data` without `member`, plus `placed_at`, `voided_at`); `outlets` (name, code, address, …, timezone, opened_on, closed_on). Reads Demo Tenant files today. **"Where Genie orders will really come from (the Back Office, the CDP or the POS) is undecided… a real loader replaces only that read."**
- Dashboard reads (`stg_genie_*`) headers, payments, outlets. **No lines, items, menu, costs**, so menu/food-cost marts (ADR-005/015/016) get nothing from Genie POS yet.
- Precedents for a POS feed: (a) pull API like `mp_api`; (b) read replica with its own login like `eios`; (c) documents as above.

## 5. Mini Program overlap

- `apps/mini-program` is a POC (Node, :8003). The real Mini Program + Backend live in genie-backoffice (MySQL, Sanctum).
- Menu model: menus, items, modifier groups/options (`min_select`), **tier prices by store tier**, service types, store hours, store charges `tax_1..3` (SST 6 %, service 10 %), payment gateways per store.
- Order model: `orders` (UUID, per-business `number`, store, service type, table, payment channel, member_id, state placed/paid/cancelled/voided/refunded, subtotal, service_charge, tax, total) + `order_lines`; priced server-side by `OrderPricer`; `cdp_events` outbox.
- Overlap: same Outlets, menu, modifiers, prices, tax, service charge, same `OrderCompleted` shape. ADR-029: only one producer may report each order. The prototype's Orders → Incoming and "QR pay later" tables overlap Mini Program dine-in QR ordering. App orders assumed to reach the POS backend and be reported with `channel: app`.

## 6. Stack and conventions

- Apps: PHP ^8.3, Laravel 13, inertia-laravel 3, Octane 2.17, Scramble 0.13, Pest 4; Dashboard adds spatie/laravel-data + typescript-transformer + Wayfinder; CDP adds php-jwt, opis/json-schema, JsonResources. Front end: `@inertiajs/vue3` 3, Vue 3.5, Vite 8, Tailwind 4.1, TS 5. Vitest 3, Playwright 1.63 (CDP). pnpm 12.9.1.
- Packages: `@genie/ui` (app-shell, sidebar, button, dialog, sheet, tabs, …; Lucide + Tabler icons; reka-ui; vue-sonner), `@genie/i18n` (EN/MS/ZH), `genie/period`, `genie/export`, `packages/testing`, `packages/eslint-config`.
- Tokens: `packages/ui/theme/midfi.tokens.*` (designer files). Brand `#3a31d8`, Urbanist 400–800. Midfi sizes 12/13.5/16/24. The POS prototype's 14/16/18/28/44 px, buttons 40/48/56, dark rail `#0E1322`/`#1C253B`, semantic emerald/amber/crimson differ → POS `deviations.md` (ADR-048).
- API style: ADR-026 (Scramble → Scalar 1.74.0 at `/docs/api`, exported `openapi.json` pinned by a contract test); ADR-014 (laravel-data, generated TS); CDP conventions (§2.3) are the de facto suite style.
- Dev: `bin/setup`, `bin/dev` (8000, 8002), `bin/demo-tenant`. Compose `infra/docker/docker-compose.dev.yml`: Keycloak 8180, Mailpit 8025, Postgres 54321 (`genie_analytics`, `genie_cdp`, `genie_cdp_customer`, `genie_cdp_warehouse`), hh-eios 14330. Taken: 8000, 8002, 8003, 8012, 8090, 8180.
- Staging (`infra/staging/README.md`): Dashboard 8080, AI gateway 8081, CDP 8082, Adminer 8100, Keycloak 8180; Postgres 5432/5433; deploy on every commit to `main`.

## 7. Plan layout

- Folder README ("What is here" table). Build plan like `customer-data-platform/v11-gaps/plan.md`: Status line, brief, slices table, `slice-<id>.md` + `notes-<id>.md`, "Not built here", "Where to pick up", Log. Cross-repo plans (`full-suite/`): Order of work table, ownership map, `hitl.md`. ADRs `docs/adr/NNN-*.md`; **next free 049**.

## 8. Existing mentions: hardware, payments, e-invoice, SST

- Building a POS: only as another team's work (contract open questions 1–9).
- Hardware: prototype only (Epson TM-m30III USB receipt printer, network kitchen printer, card terminal, cash drawer via printer, scanner, Android 1280×800, customer screen).
- Payments: contract `method` enum; prototype tenders Cash | Card | DuitNow QR | E-wallet | Offline; split bill; cash rounding. **Contract `totals` has no rounding field.**
- E-invoice: ADR-018 (goes to POS); prototype "Sent to MyInvois once a manager approves". Nothing else.
- SST/service charge: `totals.tax`, `service_charge`; Mini Program `tax_1..3`; archived CDP slice 13a had per-Tenant SST in basis points and 5-sen rounding.
- Promotions: POS owns them; ADR-041 d8 Tenant setting on voucher + promotion combining.

## 9. Constraints a POS plan must respect

1. **Ownership (ADR-018):** POS owns orders, payments, menu as sold, promotions, channels, delivery, KDS, inventory, e-invoicing. CDP owns Members, consent, points, tiers, Vouchers.
2. **Offline first:** a CDP outage or offline outlet never stops a sale; earning through the outbox (`captured_offline`); synchronous calls fail closed after 3 s.
3. **Tenants without `cdp`:** no CDP calls, no member UI, no customer phones recorded.
4. **Personal data stays in the CDP** (ADR-022): POS keeps `member_id` only.
5. **Contract as it stands, or changed on purpose:** POS backend (never a terminal) uses `genie-pos` service tokens, idempotency, sen, UTC, outbox events with `order_version`. The prototype's points-to-cash, vouchers, QR lookup need a contract bump + ADR (reverse v0.4/v0.5, ADR-031, ADR-041).
6. **One reporter per order** (ADR-029).
7. **Staff identity:** POS staff provisioned (Back Office, not built), sign in on the POS itself, offline-capable, PIN + manager approval (ADR-021 d5, ADR-047). Any POS back-office web UI signs in through Keycloak via `genie-auth`, shared shell, adds `pos` Entitlement/Product/Role + Keycloak client.
8. **Outlets, Menu, staff ownership not settled** (merge proposal Q6, full-suite HITL 2). Ask, don't assume. One `outlet_id` everywhere.
9. **Business day:** POS's own `business_date` (its day close). HITL 5–7.
10. **Pipeline:** source type `genie`, `raw_<slug>_genie`, ADR-007 documents in the `OrderCompleted`-without-`member` shape + `placed_at`, `voided_at`; outlet documents; own login. Menu/items need new raw tables.
11. **Metrics** (ADR-039, ADR-041 bill order).
12. **Stack:** Laravel 13 / PHP 8.3 / Inertia 3 / Vue 3.5 / Vite 8 / Tailwind 4 / Pest 4 / Vitest / Playwright; pnpm; path-repo packages; Scramble + Scalar.
13. **Design:** `@genie/ui` tokens and components (ADR-048); POS departures in a POS `deviations.md`; never edit `*.tokens.*`.
14. **Shared dev stack:** tell the user before migrating/serving/merging; pick a free port.
15. **Process:** PRODUCT.md first (POS absent), then `context-reviewer`; decisions at 80 words; ADR-049 onward.
16. **Malaysia:** MYR in sen, Malaysian mobiles, SST + service charge, DuitNow/e-wallet, EN/MS/ZH. MyInvois and cash rounding have no home in the contract yet.

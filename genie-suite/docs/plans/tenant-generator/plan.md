# Tenant generator: one coherent mock Tenant across the suite

**Status:** agreed with the user on 2026-12-02; narrowed to the peak-hour graphs the same day (decision 8). Slices 1–2b are built; slices 3–5 are mapped (2026-12-03) and not built. Evidence for every claim about the code is in [findings.md](findings.md).

## Goal

The input is a Tenant's business parameters, in an Archetype. The output is mock data for one Tenant that agrees with itself in every product: the same outlets, menu, orders and timestamps in the CDP, the warehouse and the Dashboard. It is for demos. Unit and feature tests keep each app's own factories.

**What it must show (2026-12-02):** the peak-hour graphs. These are the Dashboard's sales by hour (the Overview and Sales hourly charts, and the Operations weekday × hour heat) and the CDP's Ordering Habits ("When Members Order", Members' orders only). The data only needs to be plausible enough for those graphs. Each app takes the shortest route that fills them, and the check after loading counts orders, not sen.

## Terms

- **Tenant generator:** the tool, at `tools/tenant-generator`. It writes files and touches no database.
- **Demo Tenant:** what one run produces: a directory with a manifest, outlets, menu items, customers, orders and expected totals. The same Archetype, `random_seed`, anchor date and generator version always give byte-identical files.
- **Archetype:** a YAML file of business parameters (revenue, average ticket, order-type mix, trading hours, peaks). The generator derives every low-level number from it.
- **`DemoTenantSeeder`:** each app's Laravel seeder. It reads a Demo Tenant and writes that app's share by the shortest route that fills its graphs (decision 3).
- **Registry:** `demo-tenants.yaml` at the repo root (YAML, not TOML: the apps already have `symfony/yaml` and no TOML parser). It names each Demo Tenant with its Archetype, `random_seed`, anchor, days and reserved Tenant ID. Seeders take no arguments, so they read it, through the core's `Registry\Registry`, which every app shares.
- **A Demo Tenant's login:** `demo-<name>@genie.test` (for example `demo-kopitiam@genie.test`), password `password`, as every Keycloak dev user has. Revised 2026-12-03: it is in `infra/keycloak/realm-genie.json` with its Organization (`tenant-<id>`), so a fresh machine's Keycloak imports it (slice 4); the Portal's seeder (slice 2b) is no longer the way, since the Portal is a mock. It signs in to the CDP through Keycloak, and to the dev Dashboard (`GENIE_AUTH_MODE=local`) as the local user its `DemoTenantSeeder` makes with the same password.

Field names use the suite's glossary, not any app's columns. A place that trades is an **Outlet** (`outlet_ref`), not a store.

## Decisions taken

| # | Decision | Chosen | Why |
|---|---|---|---|
| 1 | What plays POS? No POS app is in any repo | **The generator plays POS.** POS's two outputs each get a seeder: orders into the CDP, and raw source rows to the warehouse | One set of orders behind every graph |
| 2 | How orders reach the Dashboard | **Revised 2026-12-02: a new source type, `genie` (Genie POS).** Raw rows in `raw_<slug>_genie`, shaped like the order the CDP's POS API accepts (order, lines, payments), and `stg_genie_*` models feeding the Dashboard's canonical models beside EIOS and HH; the genie staging reads every `raw_%_genie` schema, found at compile time (2026-12-03: per Tenant, not ADR-018's one `raw_genie_pos`; ADR-002 and ADR-018 amended). An order's hour is its placed time when the raw order carries `placed_at`, its completed time otherwise. (Was: EIOS-shaped rows.) | The hourly charts read several marts; only dbt keeps them in step. The Dashboard was built on EIOS-HH, an external MSSQL; suite integration means Genie POS orders. Where they will come from (Back Office, CDP or POS) is open (docs/PRODUCT.md); only the loader changes when it is decided, so the slice is the first part of the real Genie source, not an EIOS imitation |
| 3 | How the CDP seeder enters the CDP | **Revised 2026-12-02: bulk inserts, as `MemberSeeder` does.** Members through the `Member` model (its `creating` hook numbers them); `pos_orders` and their lines bulk-inserted in chunks; then the CDP's dbt build. (Was: in-process `AcceptPosEvents`.) | The user chose to simplify the remaining slices for the peak-hour graphs. Bulk inserts skip points, tiers, Moments and Automations, so no side effects can fire and no queue has to drain |
| 4 | Where the tool lives and on what | **`tools/tenant-generator`**: a Laravel Zero CLI, plus a framework-free `core/` (`genie/tenant-generator-core`) | The apps require only `core/` (the format), through a path repository like `genie-auth`. The CLI keeps its own `vendor/` and Laravel Zero version |
| 5 | Each app's way in | **A Laravel seeder per app** (`DemoTenantSeeder`), reading the Registry (`demo-tenants.yaml`, read by the core's `Registry`), run on demand with `db:seed --class=DemoTenantSeeder` (the CDP's, since slice 8e-1: `demo-tenant:seed <name>`, one Demo at a time), not from `DatabaseSeeder` | Familiar; one reader of the Registry for every app |
| 6 | Name | **tenant-generator**, producing a **Demo Tenant** (renamed from Synthetic Tenant on 2026-12-02, with `DemoTenantSeeder`) | Says what it does and what it is for; "simulator" promised a running world |
| 7 | Managing Demo Tenants | In slice 1: **reserved Tenant IDs from 9001**, the Registry, and reset | Without them, a second import leaves stale rows: the CDP's points ledger can't be purged and the marts never delete |
| 8 | How realistic | **Plausible for the peak-hour graphs** (2026-12-02). The generator stays as built. The remaining slices take the shortest route into each app, and the check after loading compares order counts per outlet, day and hour, not money | The graphs are the use case; matching money to the sen through every path costs more than it shows |

Calls the build has made:
- **Faker (`ms_MY`, pinned)** supplies every random draw and the names, phones, addresses, emails and birth dates. Hand-written: the brands and menu catalogues, which Faker has no data for, and the weighted pick for mixes.
- **Generated output isn't committed.** It goes to `.demo-tenants/<name>/` (git-ignored). The core's tests commit a manifest snapshot (file hashes) instead.
- **The anchor date** is resolved by the CLI (`--anchor=yesterday` in the Archetype's timezone) and written into the manifest. The core never reads the clock.

## Demo Tenant format v0.1

```
.demo-tenants/kopitiam/
  manifest.json
  outlets.jsonl
  menu_items.jsonl
  customers.jsonl
  orders.jsonl
  expected.json
```

Every file is UTF-8 with `\n` line endings and a final newline. Each JSONL line is one object, written with keys in the order shown, `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`. Money is integer minor units; output contains no floats.

**manifest.json**
```json
{
  "format": "genie.demo-tenant",
  "format_version": "0.1",
  "generator": { "name": "tenant-generator", "version": "0.2.0" },
  "archetype": { "name": "kopitiam", "sha256": "…" },
  "random_seed": 42,
  "anchor_date": "2026-11-30",
  "period": { "from": "2026-11-24", "to": "2026-11-30", "days": 7 },
  "tenant": { "tenant_ref": "kopitiam", "brand_name": "Kopi Lane", "restaurant_type": "kopitiam", "currency": "MYR", "timezone": "Asia/Kuala_Lumpur" },
  "files": {
    "outlets":    { "path": "outlets.jsonl",    "rows": 1,    "sha256": "…" },
    "menu_items": { "path": "menu_items.jsonl", "rows": 20,   "sha256": "…" },
    "customers":  { "path": "customers.jsonl",  "rows": 400,  "sha256": "…" },
    "orders":     { "path": "orders.jsonl",     "rows": 1005, "sha256": "…" },
    "expected":   { "path": "expected.json",                  "sha256": "…" }
  }
}
```
`tenant.restaurant_type` is the Archetype's `restaurant_type` (`kopitiam`, `cafe`, `bubble_tea`, `family_restaurant` or `mamak`). Readers check only that it is a snake_case word, so a later 0.x can add types.
Readers refuse an unknown major `format_version`, a wrong `format` or a hash mismatch.

**outlets.jsonl**
```json
{"outlet_ref":"ot-001","code":"KLB","name":"Kopi Lane Bangsar","timezone":"Asia/Kuala_Lumpur","currency":"MYR","opened_on":"2024-03-01","address":{"line1":"12 Jalan Telawi 3","city":"Kuala Lumpur","state":"Wilayah Persekutuan Kuala Lumpur","postcode":"59100","country":"MY"},"phone":"+60322841234","trading_hours":[{"days":["mon","tue","wed","thu","fri","sat","sun"],"opens":"08:00","closes":"22:00"}]}
```
`opens` and `closes` are clock times `"HH:MM"`. A `closes` earlier than or equal to `opens` means the next day: `"18:00"`–`"02:00"` trades past midnight, and `"06:00"`–`"06:00"` is open 24 hours. Each weekday appears in at most one entry.

**menu_items.jsonl**
```json
{"item_ref":"itm-nasi-lemak-ayam","name":"Nasi Lemak Ayam Goreng","category":{"category_ref":"cat-mains","name":"Mains"},"price":{"amount":1890,"currency":"MYR"},"available_at":"all"}
```
`available_at` is `"all"` or a list of `outlet_ref`s.

**customers.jsonl**: one customer per line, in `customer_ref` order.
```json
{"customer_ref":"cus-0001","name":"Nur Aisyah binti Rahman","phone":"+60123456789","email":"aisyah.nur@example.com","date_of_birth":"1991-08-04","joined_on":"2024-05-17"}
```
- `customer_ref` is `cus-` and 4 digits, or more when the count needs them. Customers belong to the Tenant, not an Outlet.
- `phone` is E.164 (a Malaysian mobile), unique within the file. `email` is unique within the file. `date_of_birth` is a date before `joined_on` (generated between 1960-01-01 and 2008-12-31). `joined_on` is a date no later than 2024-12-31, so a period starts on 2025-01-01 or later.
- Readers check that every order's `customer_ref` is `null` or names a customer, that a voided order's is `null`, and that `business_date` is on or after the customer's `joined_on`.

**orders.jsonl**: one order per line, in `(outlet_ref, placed_at)` order.
```json
{"order_ref":"ord-ot-001-20261124-0001","outlet_ref":"ot-001","business_date":"2026-11-24","placed_at":"2026-11-24T08:03:11+08:00","completed_at":"2026-11-24T08:21:40+08:00","status":"completed","channel":"pos","order_type":"dine_in","customer_ref":null,
 "lines":[{"line_ref":"1","item_ref":"itm-kopi-o","quantity":2,"unit_price":450,"discount":0,"net":900}],
 "totals":{"currency":"MYR","gross":900,"discount":0,"net":900,"service_charge":90,"tax":59,"rounding":1,"collected":1050},
 "payments":[{"method":"cash","amount":1050}]}
```
- `status` is `completed` or `voided`. A voided order keeps its lines and totals and has no payments.
- `business_date` is the outlet's trading day: the date its trading hours began. With hours that end after midnight, an order placed after midnight carries the previous date. Readers check that `placed_at` lies in the trading window that starts on `business_date`: from `opens` to `closes` (+1 day when `closes ≤ opens`), for that weekday's `trading_hours`, counted from `business_date`'s local midnight.
- **Invariants:**
  - `line.net = quantity × unit_price − discount`
  - `Σ line.net = totals.net = gross − discount`
  - `net + service_charge + tax + rounding = collected`, and for a completed order `collected = Σ payments` (a voided order has no payments and `rounding` 0)
- `rounding` is signed: Malaysian 5-sen rounding, on cash payments only.
- `customer_ref` names a row of `customers.jsonl` (from slice 1c), or is `null` for a Walk-in. There are no refunds.

**expected.json**: completed orders only, one row per outlet and business day, in date order.
```json
{"format_version":"0.1","days":[{"outlet_ref":"ot-001","business_date":"2026-11-24","orders":141,"voided":3,"customer_orders":42,"gross":593210,"discount":0,"net":593210,"service_charge":38770,"tax":37920,"rounding":-15,"collected":669885,"currency":"MYR"}]}
```
`net` is the Dashboard's `net_sales` and `collected` its `amount_collected`, summed over channel and order type. `customer_orders` counts the completed orders with a `customer_ref`.

## Archetype

```yaml
archetype: kopitiam
business:
  brand_name: Kopi Lane
  restaurant_type: kopitiam            # kopitiam | cafe | bubble_tea | family_restaurant | mamak
  currency: MYR
  timezone: Asia/Kuala_Lumpur
  outlets: 1                           # a count, or a list of named stores (below)
  monthly_revenue_per_outlet: 180000   # collected, major units
  average_ticket: 42.00                # collected, major units
  channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }   # for every order type, or a mix for each (below)
  order_type_mix: { dine_in: 0.65, takeaway: 0.35 }           # dine_in | takeaway | delivery
  payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }      # for every order type, or a mix for each
  void_rate: 0.02
customers:
  count: 400                           # how many customers the Tenant has, across its outlets
  order_share: 0.30                    # the share of completed orders, a delivery platform's aside, that carry a customer_ref
charges:
  service_charge: { percent: 10, order_types: [dine_in] }
  tax: { percent: 6 }                  # on net + service charge
trading:
  hours: { opens: "08:00", closes: "22:00" }
  peaks:
    - { at: "08:45", spread_minutes: 40, weight: 0.35 }
    - { at: "12:45", spread_minutes: 55, weight: 1.00 }
    - { at: "19:30", spread_minutes: 70, weight: 1.15 }
  base: 0.08
  weekday_weights: { mon: 0.85, tue: 0.85, wed: 0.90, thu: 0.95, fri: 1.10, sat: 1.25, sun: 1.10 }
menu:
  catalogue: malaysian-kopitiam
  items: 20
  categories: { Mains: 8, Sides: 4, Drinks: 6, Desserts: 2 }
  popularity: { zipf_s: 1.1 }
```
Rates are whole percents, so all arithmetic stays integer.

**Named stores.** `outlets` is a count, placed in the areas list, or a list of stores, as `hungry-house` has:
```yaml
  outlets:
    - { code: "140001", name: Suria KLCC, store_type: Premium Flagship, city: Kuala Lumpur, state: Kuala Lumpur, postcode: "50088", volume: 1.39 }
```
The ref is the place in the list. `volume` multiplies the store's orders, and the list's average 1. `store_type` stays in the Archetype.

**Channels and payments by order type.** `channel_mix` is one mix for every order type, or one for each in `order_type_mix`, as `hungry-house` has:
```yaml
  channel_mix:
    dine_in: { pos: 0.64, mini_program: 0.11, qr: 0.17, kiosk: 0.08 }
    takeaway: { pos: 0.64, mini_program: 0.11, qr: 0.17, kiosk: 0.08 }
    delivery: { grabfood: 0.38, shopeefood: 0.41, foodpanda: 0.21 }
```
The channels are `pos`, `mini_program`, `app`, `qr` and `kiosk`, and the delivery platforms `grabfood`, `shopeefood` and `foodpanda`, which fit only under `delivery`. `payment_mix` takes the same two forms: `hungry-house`'s deliveries are all paid by e-wallet, as in EIOS. The method is one draw from the day's `orders:` stream even when its order type has only one, so a mix changes nothing of an order but its payment and cash rounding.

The file stays an Archetype; `restaurant_type` says which kind of restaurant it is. Each bundled Archetype is named after its type, in kebab case: `kopitiam` (above), `cafe`, `bubble-tea`, `family-restaurant` and `mamak`, each with a catalogue of the same name (the kopitiam's is `malaysian-kopitiam`). `php tools/tenant-generator/tenant-generator archetypes` shows them side by side.

**Trading past midnight.** Times count from the trading day's midnight. `closes` earlier than or equal to `opens` is on the next day (equal: open 24 hours; a trading day is at most 24 hours). A peak's `at` earlier than `opens` is on the next calendar day too, so `00:30` in a mamak opening at 06:00 is 24:30 into its trading day. A peak must lie inside trading hours. An order's `placed_at` is the trading day's local midnight plus its drawn time, so it can fall on the next calendar date; its `business_date`, `order_ref` and stream key (`orders:{outlet_ref}:{business_date}`) keep the trading day, and the trading day's weekday weight applies.

How the generator derives the numbers:
- **Orders per outlet per day:** uniform within ±10% of the mean `monthly_revenue × 12 / 365 / average_ticket / (1 − void_rate) × weekday_weight / mean(weekday_weights)` (plausible, not a Poisson draw). Voided orders earn nothing, so the count is raised by the void rate to keep the revenue target on completed orders.
- **Order times:** a minute of trading hours drawn by the intensity `base + Σ weight·gauss(at, spread)` (Faker's `biasedNumberBetween`, with the curve scaled to 0–1 as its bias), plus a uniform second, then sorted.
- **Basket:** a number of item draws uniform in 1..n, with mean 1 + λ: n is 2λ + 1 rounded down, or up with probability its fraction. λ is solved once from the menu, so that the expected collected ticket equals `average_ticket`. Quantity is 1, 2 or 3 with weights 82 / 15 / 3. Items are drawn by Zipf weight 1 / rank^s (`biasedNumberBetween`) over a popularity rank that is shuffled once per seed.
- **Channels:** each order's channel, completed or voided, is one weighted draw from its order type's `channel_mix`, in order sequence, from the stream `channels:{outlet_ref}:{date}`, drawn after the day's orders and before their customers. So a mix changes no other field of any order, but that a delivery platform's order names no customer, and an order type with one channel above 0 draws nothing: a pos-only Archetype's files are byte for byte what they were before channels were drawn.
- **Customers:** `count` of them, each from the stream `customer:{customer_ref}`: `joined_on` uniformly between the earliest Outlet's `opened_on` and 2024-12-31, then a Faker name, mobile and `safeEmail` (a clashing phone or email is redrawn, through Faker's `unique()`) and a `date_of_birth` from Faker's `dateTimeBetween` over the absolute dates 1960-01-01 to 2008-12-31. A completed order that did not come through a delivery platform gets a customer with probability `order_share`, drawn from its own stream `customers:{outlet_ref}:{date}` in order sequence, so every other field of every order is the same as without customers. Who it is follows a weight that falls by a factor e every 30% of a shuffle of all customers drawn once from the stream `customers` (`biasedNumberBetween`; a constant in the core, not an Archetype key), so a few regulars order often: the top tenth place about 30% of customer orders. A customer orders at most once per outlet-day: a repeat is redrawn, and after 5 redraws the order stays a Walk-in.
- **Random streams:** each stream is keyed by `(random_seed, key)`: Faker (`ms_MY`, pinned `~1.24.1`) seeded from the first 32 bits of `sha256("{random_seed}|{key}")`. The keys are `menu`, `outlet:{ref}`, `customer:{ref}`, `customers`, `orders:{outlet_ref}:{date}`, `customers:{outlet_ref}:{date}` and `channels:{outlet_ref}:{date}`. So adding a day or an outlet leaves every other stream's output unchanged. Faker seeds PHP's one global Mersenne Twister, so each stream is drawn to its end before the next is seeded; nothing interleaves two streams.

## Recalculation after bulk loads

| Where | Bulk insert allowed? | Then run |
|---|---|---|
| Warehouse raw (dlt) | Yes; dlt loads in chunks | A Sync of the Tenant (load and speed layer), then a `batch_build` of its warehouse (durable rows; rebuilds every Tenant there). No full refresh and no cache clearing: both caches are keyed by the last Sync and the watermark. A reload with other data needs the reset first: core, marts and raw together (slice 5) |
| CDP, Members | Through the `Member` model (its `creating` hook numbers them), as `MemberSeeder` does | — |
| CDP, orders, lines and payments (Members' and Walk-ins') | Yes, bulk in chunks, as `MemberSeeder` does. No points, tiers, Moments or referrals are written, by design (decision 3) | `rhythms:rebuild` (the seeder runs it), then `python -m runner request cdp build`. The CDP's marts are full tables, rebuilt by every build, so a reset needs no mart deletes. `segments:evaluate` only if Segments are wanted: Ordering Habits doesn't need it |

**`updated_at = now()`** on every CDP row the seeder writes (Members and orders), while `created_at`, `completed_at` and `business_date` keep the Demo's dates. The warehouse loads `members` and `pos_orders` by an `updated_at` cursor with a 1-hour lag, one cursor for every Tenant: a back-dated `updated_at`, as `MemberSeeder` writes, is skipped for good by a warehouse that has loaded before ([slice-2-cdp-map.md](slice-2-cdp-map.md) §5).

## Slices

Each slice ends in a commit, and is checked against its requirement by the `verifier` agent.

1. **Generator.**
   - **`tools/tenant-generator/core`:** the format writer, reader and validation, the Archetype loader, generation, the `malaysian-kopitiam` catalogue and the `kopitiam` Archetype.
   - **`tools/tenant-generator`:** a Laravel Zero CLI with two commands:
     - `generate --archetype= --seed= --anchor=yesterday|YYYY-MM-DD --days= --out=`
     - `verify <dir>`
   - **Pest tests in `core/`:**
     - a manifest snapshot, and the same input producing identical bytes;
     - stream independence: a 7-day run's orders are a subset of an 8-day run's;
     - the invariants;
     - the distributions: the lunch and dinner peaks, the weekend lift, bestseller share, and mean ticket within ±10%;
     - the reader rejecting tampered files.
1c. **Members, and the Demo Tenant name.**
   - Rename Synthetic Tenant to Demo Tenant everywhere in `tools/tenant-generator`: the format name `genie.demo-tenant`, the `.demo-tenants/` folder, classes and messages. The format stays 0.1, since nothing reads it yet.
   - Customers, kept simple. They become Members in the CDP. The format already has `customer_ref` on every order, so it fills that field rather than adding one. The Archetype gains `customers: { count, order_share }`. The generator writes `customers.jsonl` (`customer_ref`, name and phone from Faker, `joined_on`). It gives a `customer_ref` to that share of completed orders, from a separate stream per outlet-day, with a mild skew so some customers are regulars. Every other order keeps `customer_ref: null`. `expected.json` gains `customer_orders` per outlet-day. See [slice-1c-customers.md](slice-1c-customers.md).
2. **CDP seeder** ([slice-2-cdp-seeder.md](slice-2-cdp-seeder.md), [slice-2-cdp-map.md](slice-2-cdp-map.md)).
   - The Registry, `demo-tenants.yaml`, read by the core's `Registry\Registry` (entries validated: `tenant_id` ≥ 9001 and unique, `days` ≥ 1, a bundled Archetype). `apps/cdp` requires `core/` in `require-dev` through a path repository; the seeder and the reset fail with a clear message without it.
   - `DemoTenantSeeder` (decision 3), `php artisan db:seed --class=DemoTenantSeeder` for every entry, `seedTenant($directory, $tenantId)` for one:
     - reads a generated directory, never generates one: it must verify, and its manifest must match the entry (Archetype, seed, days, and the anchor when it is a date), or it fails with the `generate` command to run;
     - creates the Tenant if it is missing (name = brand name), with its Prebuilt Segments;
     - creates the Members through the model: phone normalised, the name split at its last word, email, birthday, `join_source` pos, joined at the outlet of their first order, `created_at` = `joined_on` at noon in Malaysia; no consents, no audits;
     - bulk-inserts `pos_orders`, their lines and their payments in chunks of 500, with readable IDs: `pos_order_id` = `order_ref`, `outlet_id` = the outlet's name upper-kebab, `item_id` = the `item_ref` upper-case without `itm-`; a voided order is `order_version` 2, voided 20 minutes after it completed;
     - `updated_at = now()` (above), then runs `rhythms:rebuild --tenant=` and prints the warehouse build and the sign-in still to do.
   - Refuses in production, below Tenant 9001, and for a Tenant that already has Members or orders (changing nothing). `php artisan demo-tenant:reset <name>` empties one in the CDP, keeping the Tenant and its Segments, and prints the SQL for `raw_cdp`.
   - Sign-in to Tenant 9001 through Keycloak is slice 2b's.
   - Feature tests on a small fixture generated in the test.
2b. **Tenant Portal seeder: a Keycloak login per Demo Tenant** ([slice-2b-portal-seeder.md](slice-2b-portal-seeder.md), [slice-2b-portal-map.md](slice-2b-portal-map.md), [notes-slice-2b.md](notes-slice-2b.md)). The CDP signs in only through Keycloak, so the portal, the source of truth for Tenants and logins, seeds each Demo Tenant with its own Keycloak code. `apps/tenant-portal` requires `core/` in `require-dev` through a path repository, as the CDP does.
   - `DemoTenantSeeder`, `php artisan db:seed --class=DemoTenantSeeder` in `apps/tenant-portal` for every Registry entry, `seedEntry(RegistryEntry)` for one:
     - the `tenants` row with the reserved ID through `forceFill(['id' => …])->save()`, never `Tenant::createWithId`, whose `setval` would move the sequence into the Demo range; name = the Archetype's brand name; active; `setEntitlements()` with `dashboard`, `cdp`, `mobile_app`;
     - one user, `demo-<name>@genie.test` ("<Brand> Demo"), `setRoles()` with `tenant_admin`, `dashboard:admin`, `cdp:admin`, as `owner@genie.test` has;
     - when Keycloak has no account by that email: `KeycloakAdmin::createUser()` with the password `password` (`temporary: false`) and `emailVerified: true`; an existing account is left as it is;
     - then `KeycloakSync::tenant()` and `KeycloakSync::user()`, which make the Organization (`tenant-<id>`, attributes `tenant_id`, `tenant_name`, `entitlements`), the membership and the client roles. Never `invite()`: no email is sent.
   - Running it again changes nothing. It refuses in production, without the core, below Tenant 9001, a Tenant ID the portal holds under another name, and the email of another Tenant's user. Not in `DatabaseSeeder`, which `bin/setup` runs.
   - No reset: the Organization and login can outlive a data reset, since seeding again is idempotent. Deleting them needs new `KeycloakAdmin` methods (notes-slice-2b.md).
   - Feature tests against the portal's `FakeKeycloakAdmin`.
3. **Genie source** (decision 2; [slice-3-genie-source.md](slice-3-genie-source.md), [slice-3-pipeline-map.md](slice-3-pipeline-map.md)).
   - `data-pipeline/genie/` lands a Demo's orders and outlets in `raw_<slug>_genie` as ADR-007 documents: the `OrderCompleted` order without `member`, plus `placed_at` and `voided_at`, money in sen, IDs as the CDP's. It reads the Demo's directory, checking the manifest's format and hashes; later a real loader replaces it.
   - Ephemeral `stg_genie_orders` and `stg_genie_outlets` over every `raw_%_genie` schema (empty when there is none) feed one added branch each in `int_orders_canonical` and `int_outlets_canonical`. Sen to ringgit, `dine_in` to `dinein` by a genie value-map macro (not a seed: a Sync loads no seeds), `+08:00` times to naive local.
   - `tenants/kopitiam.toml` (Tenant 9001, `data_source_id` 9001), committed; `data_source_id` checked unique across files. Menu lines and the Operations time charts stay out.
4. **Dashboard seeder, the checks, and the realm login** ([slice-4-dashboard-seeder.md](slice-4-dashboard-seeder.md), from [slice-4-5-map.md](slice-4-5-map.md)).
   - The core gains `GenieIds` (the readable IDs, now shared by the CDP seeder and both checks) and `HourlyOrderCounts` (expected counts by placed hour for the Dashboard, by completed hour for the CDP).
   - The Dashboard's `DemoTenantSeeder` makes the `tenants` row (reserved ID, sequence untouched) and a local user `demo-<name>@genie.test` / `password`; no `data_sources` row (nothing reads it) and no pipeline request (slice 5 runs the Sync and the batch build). The Dashboard requires the core in `require-dev`, as the CDP does.
   - `demo-tenant:check` in each app compares order counts per outlet, business date and hour with `orders.jsonl`, exiting non-zero on a mismatch: the Dashboard's hourly mart by placed hour; the CDP's `pos_orders`, and its Members' hourly mart by completed hour through the last build's as-of date.
   - The kopitiam's login and Organization in `realm-genie.json` (user's decision, 2026-12-03); the CLI's `registry <name>` for bash, and a test that every Registry entry has its realm login.
5. **One command** ([slice-5-one-command.md](slice-5-one-command.md)). `bin/demo-tenant up|reset|check <name>`: generate or verify, the seeders, the raw schema's grants, the runs through this checkout's runner (`request … --wait`: CDP build, Dashboard Sync and `batch_build`), then both checks. It refuses another checkout's runner, no runner, a missing `.env` or an active run, and warns before every shared write. `up` on a stale Demo offers a reset and regeneration. Reset is data only, in both warehouses and the CDP; the login, Tenant rows and files stay. The end-to-end run is the coordinator's, with the user.

### Staging (slices 7a–7i)

The design is [staging.md](staging.md). It is mapped in [staging-map-infra.md](staging-map-infra.md) and
[staging-map-pipeline.md](staging-map-pipeline.md), which correct it in five places (the calls below).
The branch is `feature/demo-tenants-staging`, in the worktree `genie-suite-tenant-sim`. Every slice shares that working
tree, so builders go one at a time; the next one reads and plans while the last is verified.

| # | Slice | Touches | After | Why that order |
|---|---|---|---|---|
| 7a | **Demo image.** `demo-build` and `demo` stages in the CDP's Dockerfile, the dockerignore allow-list, `target: runtime` on `cdp`, the `demo` service under `profiles: [demo]`, and the `demo_tenants` volume, mounted read-only in the runner at `/.demo-tenants` | `apps/cdp/Dockerfile{,.dockerignore}`, `infra/docker/docker-compose.yml` | — | |
| 7b | **Run-kind plumbing.** Migration 0003 (the `reset_tenant` kind, with a check that its `tenant_id` is ≥ 9001), Tenant runs for `cdp`, routing and refusals, stub work, and tests | `data-pipeline/runner/*`, migrations, `tests/test_runner.py` | — | |
| 7c | **`cdp reset_tenant`.** Deletes the Tenant's `raw_cdp` rows as `cdp_raw_loader` (including `pos_order_payments`), then a CDP build | `runner/work.py`, `cdp/source.py`, tests | 7b | builds on its kinds |
| 7d | **`dashboard reset_tenant`.** As the transform: deletes the Tenant's rows in `core`, `marts`, `staging` and its other runs. As the loader: drops `raw_<slug>_genie` and `_staging`. Then deletes dlt's state. Genie Tenants only | `runner/work.py`, tests | 7c | shares `work.py` |
| 7e | **`bin/demo-tenant reset` through the run kinds,** on dev. The superuser deletes and `rm -rf` go, and so do the CDP seeder's `WAREHOUSE_TABLES`, `--sql` and its closing message | `bin/demo-tenant`, `apps/cdp` reset and seeder, tests, README | 7c, 7d | calls both kinds |
| 7f | **`bin/demo-tenant --stack compose`** and `--no-batch-build`: every helper that starts a process or reads the host goes behind the stack | `bin/demo-tenant`, README | 7a, 7e | runs 7a's container; same file as 7e |
| 7g | **Staging host.** The 02:30 systemd timer, the staging realm's Demo login, the Registry–realm test over both realms, and the runbook | `infra/staging/**`, the test | 7f | the timer runs 7f's command |
| 7h | **Channels.** The Archetype's `channel_mix` drawn from a `channels:` stream, the Registry comparing `archetype.sha256`, and the Dashboard's genie map for `mini_program` and `app` | `tools/tenant-generator/core`, `dbt/dashboard` macros and seeds | — (HITL 1, 2) | |
| 7i | **Demo data tests.** Source-to-target and yesterday's freshness, in both dbt projects, tagged `demo`, run after the watermark | `dbt/*/tests`, `sync/transform.py`, `runner/work.py` | 7d, 7h (HITL 3) | shares `work.py`; channel keys |
| 7j | The 10k-a-day chain, measured: `kopitiam-chain` (25 Outlets, ~10,200 orders a day; its Demo setup as Tenant 9002 is [7j-kopitiam-chain-9002.patch](7j-kopitiam-chain-9002.patch), `git apply` from the repo root) generated, seeded into the CDP and built on a host the size of staging (2 vCPU, 3.8 GiB): the seed's peak memory and time, the files' and the warehouses' size, the nightly's time; then whether it becomes a second Demo | the indexes branch merged; 7g |

Each slice has a slice map, `slice-<n>.md`, written before its builder starts, and a notes file, `notes-slice-<n>.md`.
Tests run in this worktree, on its own test databases. Before applying migration 0003 to the dev pipeline database, or
running a Demo on the dev stack, tell the user.

### Calls the build made (staging)

- **The Dashboard's reset takes two transactions, not one.** Under ADR-044 the transform owns `core`, `marts`, `staging`
  and `pipeline`, and the loader owns every `raw_*`. So `dashboard reset_tenant` deletes the rows as the transform, then
  drops `raw_<slug>_genie` and its `_staging` as the loader, then deletes dlt's state. Each step can be rerun safely, and
  a failed reset is finished by requesting it again. staging.md said "one transaction per database".
- **No grants are added to `warehouse.sql`.** Its default privileges already grant every `raw_*` schema that
  `dashboard_raw_loader` makes to `dashboard_transform` (`infra/postgres/grants/warehouse.sql:128-142`). The four lines
  in staging.md are needed only on dev, where the `pool_1` loader is `postgres`.
- **The `cdp` service gets `target: runtime`.** It builds the Dockerfile's last stage today, so a `demo` stage after
  `runtime` would otherwise become the live CDP's image.
- **The staging realm's Demo login is not a copy of dev's.** The staging realm has no `dashboard` client, and its
  passwords are placeholders. The user gets a placeholder password, set on the host.
- **The CDP's reset now covers `raw_cdp.pos_order_payments`**, which the CDP v1.1 gaps added after slice 2. Today's reset
  leaves Tenant 9001's payment rows behind.
- **`reset_tenant` is refused below Tenant 9001** in the runner's code and by a check constraint on `pipeline.runs`,
  since the apps' readers may queue any run kind.
- **The Dashboard's reset deletes the Tenant's finished runs** (`status in ('succeeded','failed')`), not every run but
  its own: it can never delete a run queued after its guard read the queue (7d).

- **A missed 02:30 run is caught one night late by the Demo data tests** (7i): the files written the night before hold
  that whole day (anchor today), so the next nightly still closes yesterday; the night after fails. The same night's
  signal is the systemd unit's own failure (`journalctl -u demo-tenant`). Same-night detection in dbt would need today's
  orders in raw_cdp, which fails any CDP build before 02:30.
- **A run that failed at `demo data` built its data** (7i): the apps and the runner treat it as a data success, so no
  user ever sees a Demo test's failure (the CDP's sync pill, `WarehouseSync::toClient`, follows every CDP build, not
  only Sync Now; `runner/deploy.py` would otherwise queue it again at every start). The Dashboard shows only Tenant
  Syncs, never a batch build. The run itself stays `failed`, for whoever reads the runner's status.

### Where to pick up

- **Committed:** the staging design (`cc09f387`); 7a–7i, and 7d's follow-up (see the log).
- **Running:** nothing.
- **Next:** 7h's verifier and commit; 7i builds; then the end-to-end reset and `up` on the dev stack, with the user:
  restarting bin/dev's runner from this worktree applies 0003 to the shared dev queues, and 13 marts/staging tables on
  dev's `genie_analytics` are owned by `postgres`, which the reset refuses until they are the transform's. Dev's pool_1
  (`genie_analytics`) needs a good batch build first: its last (run 9, 2026-12-07) timed out after 1800 s and it has no
  `core` schema; it also holds the indexes branch's `kopitiam-chain` (Tenant 9002, ~10k orders a day), whose builds
  that branch's indexes fix. 7j after the indexes branch merges (merged in !32; its 9002 setup is the patch in 7j's row).
- **The user's answers (2026-12-10):** the kopitiam becomes `pos` 0.85, `mini_program` 0.10, `app` 0.05 (a reset of
  the Demo on dev and staging); a failing Demo data test fails the nightly after the watermark moves. The Dashboard's
  Mini Program gets its own `mobile_web` ("Mini Program") for Genie and Hungry House, EIOS keeps `mobile`; Genie's
  `app` maps to a new `app` ("Mobile App"); `android` and `ios` wait for a source (7h's map).
- **Follow-up:** `runner/work.py` is about 530 lines; the two resets could move to a module of their own.
- **Waiting on the user:** nothing. Answered 2026-12-10: Demo Tenant 9001 stays the one-Outlet kopitiam at about 140 orders a day (the volume comes from `monthly_revenue_per_outlet` / `average_ticket`, `DayOrders.php:38`); the 10k-a-day chain waits for 7j's measurements.

Later, if a demo needs them: the generator as each producer, sending through the POS, Mini Program and Mobile App contracts (the DataOps backlog in [staging.md](staging.md)); refunds; points and tiers for Members (through `AcceptPosEvents`, so they accrue on the real path); the Mini Program channel; the Back Office seeder (genie-backoffice `apps/api`); a reset of a Demo's Organization and login in the Tenant Portal.

### Hungry House Demo (slices 8a–8g)

**Goal (the user, 2026-12-15):** a Demo Tenant that matches Hungry House, the suite's demo company: its stores, menu,
prices and mixes from the EIOS mock data in `raw_hh_eios`, its orders made by the generator through the `genie`
source, as Kopi Lane's are. Staging can then stop running SQL Server (`hh-eios`), the largest memory user on a 3.8 GiB
host (about 1.1 GB with its swap).

**Decided (the user, 2026-12-15):**
- **An Archetype and catalogue extracted from `raw_hh_eios`**, not a replay of EIOS's orders. The generator keeps
  making orders, so reset, the 02:30 timer and both seeders work unchanged, and the Demo runs through today.
- **The `eios_hh` dlt source and its dbt models stay.** The Demo touches neither. Tenant 3 (Hungry House on EIOS)
  keeps its data.
- **The POS backend's pipeline is a separate plan**, which may follow EIOS's shape. The Demo stays on the `genie`
  source until that plan says otherwise.

**What the data says** ([hh-eios-map.md](hh-eios-map.md)): HH's identity is worth copying: 78 named stores, a 65-item
burger-chain menu with combos and add-ons, a RM 98.61 average ticket, `DINE_IN` 54% / `DELIVERY` 32% / `TAKEAWAY` 14%,
seven channels (POS 40%, three delivery platforms 33%, QR, kiosk, mobile), `EWALLET` 59% / `CARD` 27% / `CASH` 14%. Its
shape is not: the orders are spread evenly over hours and weekdays at about 2 a store a day. So the Demo's peaks and
weekday weights are a burger chain's, set by hand as the bundled Archetypes' are.

| Slice | What | Where | Needs |
|---|---|---|---|
| 8a | **The extractor and HH's catalogue.** A one-off script reads `raw_hh_eios` and writes `catalogues/hungry-house.yaml` (HH's items at HH's lowest price as a band with min = max, two-level categories flattened to the top level, combos and add-ons as items, the gift card left out) and the measured fields of `archetypes/hungry-house.yaml` (ticket, mixes the generator takes today, void rate, charges, customers). Peaks and weekday weights by hand. Output committed; the script reruns only on purpose | `data-pipeline/scripts/` beside `hh_eios_standin.py`, which already reads `raw_hh_eios`; `tools/tenant-generator/core/resources` | none |
| 8b | **Named outlets.** `outlets` also takes a list of stores (`code`, `name`, `store_type`, `city`, `state`, `postcode`, `volume`); `hungry-house.yaml` lists HH's 78, written by the extractor, at about 10,000 orders a day in all; the count form stays, and the other Archetypes' files stay byte-identical | `core/src/Archetype`, `Generation`, `data-pipeline/eios_hh/archetype.py`, tests | 8a |
| 8c | **Delivery and HH's channels, in the generator.** `delivery` and five new channels (`qr`, `kiosk`, `grabfood`, `shopeefood`, `foodpanda`) together; the channel drawn given the order type, since every platform order in EIOS is a delivery and every delivery a platform's; no customer on a platform's order; the extractor measures the joint mix. Other Archetypes' files byte-identical | `tools/tenant-generator`, `data-pipeline/eios_hh/archetype.py`, its script and test | 8b: shares `Archetype.php` and `archetype.py` |
| 8c2 | **Payments by order type.** `payment_mix` is one mix or one per order type, as `channel_mix` is; the extractor measures it. EIOS's completed orders before 2026-09-01 (queried 2026-12-16): every platform delivery is paid by e-wallet; dine-in about 40% card, 40% e-wallet, 20% cash on every channel, takeaway about 39 / 42 / 19. With one mix, about 13% of GrabFood orders would be paid in cash. The other Archetypes' files stay byte-identical | `core/src/Archetype`, `Generation/DayOrders.php`, `data-pipeline/eios_hh/archetype.py`, tests | 8c, 8d (whose CDP test runs the generator); before 8e's first load |
| 8d | **What reads them.** The Dashboard's `genie` channel map and its dbt tests, with a demo data test that no Demo order's channel or type is `unknown`; the Demo's stores in Tenant 3's five regions (by store name; without it all 78 are "Unassigned"); the CDP's channel labels. No API, database or chart change | `data-pipeline/dbt/dashboard`, `apps/cdp` | 8c: its CDP seeder test needs the new Archetype form |
| 8e-1 | **One Demo at a time, and its login.** The CDP's seeder takes the one Demo named, where today it seeds every Registry entry and fails when one's files are missing; `bin/demo-tenant login <name>` adds the missing user, Organization and role to a running Keycloak, and is repeatable; the checks run with 512 MB. Map: [slice-8ef-map.md](slice-8ef-map.md) | `apps/cdp/database/seeders`, `bin/demo-tenant`, tests | 8c2 |
| 8e-2 | **The Demo on dev.** The Registry entry `hungry-house` (Tenant 9003, `days: 90` to start), `data-pipeline/tenants/hungry_house.toml`, the login and `tenant-9003` in both realm files, the tests with fixed lists, a test that every entry has a toml; then the load and its measurements, with the user's go-ahead | `demo-tenants.yaml`, `data-pipeline/tenants`, `infra/keycloak`, tests | 8e-1, 8d |
| 8f | **Staging runs every Demo.** `bin/demo-tenant up --all`, one process a Demo, so a failure doesn't stop the next but the unit still fails; the timer moves to 02:00 and skips the Sync that the nightly repeats; the runbook's Demo steps work for any Demo, without heredocs (step 5's becomes a Dashboard command) | `bin/demo-tenant`, `infra/staging`, `apps/dashboard` | 8e-2 |
| 8g | **`hh-eios` out of staging.** The service, its volume and its password leave staging's Compose file (dev's keeps its own, under a profile); Tenant 3 leaves staging's `PIPELINE_TENANTS` and keeps its data; the runbook's removal steps. The `eios_hh` code untouched | `infra/docker/docker-compose.yml`, `.env.example`, the runbook | built in any order (no shared files but the runbook, with 8f); applied on the host after the Demo runs there |

**Answered (the user, 2026-12-16):**
- **Outlets and volume:** all 78 stores, about 10,000 orders a day in all (about 128 a store), as `kopitiam-chain`'s.
- **Channels and delivery:** as Hungry House's, Tenant 3: its seven channels and `delivery` (8c and 8d both stay). A
  chart of the Demo names a channel as the same chart of Tenant 3 does.
- **Name:** "Hungry House".
- **`hh-eios` leaves staging** once the Demo runs there.

**What the volume puts at risk (measure on dev in 8e, before staging):**
- `kopitiam-chain`'s first `pool_1` build took 29 min 35 s at 1 dbt thread and hit the runner's 1,800 s limit
  ([notes](../warehouse-indexes/notes.md), "kopitiam-chain's first pool_1 build"). 629 s of it was five tests on
  `fct_hh_order_loyalty_points`; 79aa98ab has since changed that model, so the figure needs measuring again.
- The CDP seed's time and peak memory at 90 days (about 920,000 orders) and at 182 (about 1.8 million) decide the Demo's
  `days`: 182 gives the CDP's "before" comparison its data.
- Staging does not load it before its RAM upgrade (3.8 GiB, swap 97% full on 2026-12-16).

**The user's answer (2026-12-16): Tenant 9002 stays on dev**, "to see the load when the tenant number grows". So 8e-2
measures growth, not only the Demo: the same steps timed with 9001 and 9002, then with 9003 as well (pool_1 build, the CDP
build, peak memory, disk per database). 9002 is stale, so every build's `demo data` step fails for it: read 9003's result
on its own.

**Calls the build made (8b, from [slice-8b-map.md](slice-8b-map.md)):**
- **Stores differ in volume:** by store type, plus or minus 15%, from about 73 to 224 orders a day, averaging 128. The
  user can still ask for equal stores: it is one table in the extractor.
- **40,000 customers**, not EIOS's mock 500, who would each order about six times a day.
- **Store names are Tenant 3's, with no brand in front:** 8d finds a store's region by its name.
- **`ref` and `opened_on` are not in the list** (the first plan had both): the ref is the place in the list, and EIOS has no
  real opening dates.
- **Regions move to 8d**, which already edits that dbt project, so they are there before the first load.

**Calls the build made (8c and 8d, from [slice-8cd-map.md](slice-8cd-map.md)):**
- **Cut by layer, not "delivery" then "channels":** both features edit the same lines, so the first cut did that work twice.
- **EIOS's QR channel is "BYOD" in the CDP too**, as on Tenant 3's Dashboard. The CDP prototype folds it into "Mini
  Program": a row in the CDP's deviations file.
- **A delivery platform's order names no customer**, as none of Tenant 3's 34,210 does. `order_share` 0.30 then applies to
  the other orders: about 20% of all.
- **Known difference from Tenant 3:** the Demo has one average ticket, so its channels' shares of orders match Tenant 3's
  and their shares of net sales don't.

**Calls the build made (8a):**
- **`MOBILE` is `mini_program`, not `app`:** EIOS's `mst_channel` names it "Mini Program". The Archetype's mix is
  `pos` 0.93 (POS, QR, kiosk, the three delivery platforms) and `mini_program` 0.07, provisional with the rest.
- **The menu leaves out all of Merchandise** (Gift Card RM50, Reusable Tumbler, Canvas Tote Bag, Baseball Cap): 61 items
  in 18 categories, at each item's lowest price.
- **`average_ticket` 82.13 counts food and drink lines only** (with everything, 98.61), so the basket stays near EIOS's.
- **Known differences from EIOS:** the generator taxes net plus service charge, EIOS the taxable amount only; the Demo's
  baskets are 3.32 lines and 4.56 items, EIOS's 2.59 and 4.05; popularity ranks are shuffled per seed, so the Classic
  Beef Burger needn't be the Demo's best seller.
- `ArchetypeTest`'s naming rule exempts `hungry-house` by name: it is named after its company, not its restaurant type.

**Where to pick up (Hungry House Demo):**
- **Committed:** every slice, 8a to 8g (see the log). Tenant 9003 is on dev.
- **Committed too:** 8g (its host steps wait for the Demo on staging) and the maps of 8b, 8c and 8d.
- **Next:** the checkpoint before merging, then the user's answer on merging; after it, staging's steps are the user's
  (infra/staging/README.md, Demo Tenants). Docker has
  about 31 GB free with 9001, 9002 and 9003 loaded.
- **Pipeline suite on main:** 7 failures, none this plan's: the 5 known, plus two `test_tenant_indexes` failures for
  `fct_hh_order_loyalty_points`, which 79aa98ab added without a tenant index.
- **Staging's Kopi Lane** is still held before `up` (log, 2026-12-15).

## Log

- 2026-12-01: investigated; [findings.md](findings.md).
- 2026-12-02: decisions 1–7 taken with the user.
- 2026-12-02: slice 1 built (core 69 tests, CLI 10); the order count now covers the void rate; checked on Linux (musl, aarch64) as well as macOS; verifier: pass on all eight checks.
- 2026-12-02: slice 1b ([slice-1b-archetypes.md](slice-1b-archetypes.md)): five Archetypes, one per `restaurant_type` (`casual-dining-kl` renamed `kopitiam`; `cafe`, `bubble-tea`, `family-restaurant`, `mamak` with their catalogues); `tenant.restaurant_type` in the manifest, format still 0.1; trading past midnight, with `business_date` as the trading day and verify checking each order against its trading window; the kopitiam's data files unchanged, only its manifest. Core 110 tests, CLI 12; verifier: pass on all seven checks.
- 2026-12-02: the user narrowed the goal to the peak-hour graphs (Dashboard hourly and CDP Ordering Habits), chose to simplify the remaining slices (decision 8, decision 3 revised to bulk inserts) and renamed Synthetic Tenant to Demo Tenant, `SyntheticTenantSeeder` to `DemoTenantSeeder`. Slice 1c added for Members and the rename.
- 2026-12-02: slice 1c ([slice-1c-customers.md](slice-1c-customers.md)): Synthetic Tenant renamed Demo Tenant in the tool (`genie.demo-tenant`, `.demo-tenants/`, `InvalidDemoTenant`), format still 0.1; the Archetype's `customers: { count, order_share }`; `customers.jsonl`, `customer_ref` on that share of completed orders from a stream of its own (Zipf s = 0.8 over the customers), `customer_orders` in `expected.json`, the manifest's `customers` entry and verify's customer checks. Every order field but `customer_ref` byte-identical to 1b's for all five Archetypes; 20 outlets × 365 days in 10.9 s, 57 MB. Core 138 tests, CLI 13.
- 2026-12-02: slice 1d ([slice-1d-faker.md](slice-1d-faker.md)): every random draw is Faker's (`ms_MY`, pinned `~1.24.1`), one stream at a time; `Random\Randomizer` and the Poisson draws gone. The day's count is uniform within ±10% of its mean, order minutes and items by `biasedNumberBetween`, lines uniform with mean 1 + λ. Customers gain `email` and `date_of_birth` (format still 0.1), order at most once per outlet-day, and follow an exponential decay (top tenth about 30%; busiest at one outlet 9–16 orders in 28 days at seed 42, the mamak included once its customers rose to 500; tests allow up to 20) instead of Zipf s = 0.8. `Generator::VERSION` 0.2.0; every output changed. 20 outlets × 365 days in 14.4 s, 70 MB. Core 162 tests, CLI 13. The mamak's `customers.count` raised from 300 to 500 by the coordinator, so its busiest customer stays near 4 orders a week at one outlet. Verifier (slices 1c and 1d together): pass on all eight checks.
- 2026-12-02: slice 2 ([slice-2-cdp-seeder.md](slice-2-cdp-seeder.md), [notes-slice-2.md](notes-slice-2.md)): the Registry is `demo-tenants.yaml`, read by the core's new `Registry\Registry` (core 183 tests); the CDP's `DemoTenantSeeder` (Members through the model, orders, lines and payments bulk-inserted, `updated_at = now()`, `rhythms:rebuild`) and `demo-tenant:reset`; CDP feature tests 6. The kopitiam's 182 days (400 Members, 26,140 orders) seed in 6.6 s, rhythms included. Sign-in to Tenant 9001 still open.
- 2026-12-02: slice 2b ([slice-2b-portal-seeder.md](slice-2b-portal-seeder.md), [notes-slice-2b.md](notes-slice-2b.md)): the Tenant Portal's `DemoTenantSeeder` gives each Demo Tenant its portal Tenant (reserved ID, sequence untouched), every entitlement, and a login `demo-<name>@genie.test` / `password` with `tenant_admin`, `dashboard:admin` and `cdp:admin`: the Keycloak account is pre-created with the password, then `KeycloakSync` makes the Organization, membership and roles; no email. Portal feature tests 7 (on a private database), against `FakeKeycloakAdmin`, unchanged. Not yet run against the dev database and Keycloak.
- 2026-12-02: decision 2 revised: the Dashboard gets a Demo's orders through a new `genie` source type (`raw_<slug>_genie`, the Genie POS order's shape, `stg_genie_*` over every such schema), not EIOS-shaped rows. The user: the Dashboard was built on EIOS-HH, and suite integration should take Genie orders (from the Back Office or the CDP, undecided). Slice 3 rewritten; its exploration started.
- 2026-12-03: slice 3 mapped ([slice-3-genie-source.md](slice-3-genie-source.md), from the exploration [slice-3-pipeline-map.md](slice-3-pipeline-map.md)). The user chose `raw_<slug>_genie` per Tenant with schema discovery over ADR-018's shared `raw_genie_pos`, and the placed time (else completed) for an order's hour.
- 2026-12-03: slices 4 and 5 mapped ([slice-4-dashboard-seeder.md](slice-4-dashboard-seeder.md), [slice-5-one-command.md](slice-5-one-command.md), from the exploration [slice-4-5-map.md](slice-4-5-map.md)). The user chose to run the Demo on this worktree's stack before merging (they stopped the main checkout's `bin/dev`), and to put the Demo login in `realm-genie.json` rather than a script or the Portal's seeder. Calls: the dev Dashboard signs in locally, so its seeder makes a local user; no `data_sources` row; runs go through the runner's queue; the warehouse row of "Recalculation" corrected (Sync then `batch_build`, no full refresh).
- 2026-12-03: slice 3 ([slice-3-genie-source.md](slice-3-genie-source.md), [notes-slice-3.md](notes-slice-3.md)): the `genie` source type. `data-pipeline/genie/` checks a Demo's manifest and hashes and lands `orders` (keyed `pos_order_id`, a `business_date` column, the `OrderCompleted` payload without member, plus `placed_at` and `voided_at`, money in sen) and `outlets` in `raw_<slug>_genie`; `tenants/kopitiam.toml` (9001, `pool_1`), `data_source_id` unique across files; ephemeral `stg_genie_*` over every `raw\_%\_genie` schema the transform can read (typed empty fallback), one branch each in `int_orders_canonical` and `int_outlets_canonical`; the value map is a macro, not a seed, since a Sync loads no seeds; ADR-002 and ADR-018 amended. Pipeline pytest 405 passed (the 5 failures fail on HEAD too; `test_genie_source` 32), dbt unit tests 42; the kopitiam's 182 days on duckdb match `expected.json`. Not yet exercised on Postgres: the load and discovery with a schema present (slice 5's run). Verifier: pass on every item.
- 2026-12-03: slice 4 ([slice-4-dashboard-seeder.md](slice-4-dashboard-seeder.md), [notes-slice-4.md](notes-slice-4.md)): the core's `GenieIds` and `Check\HourlyOrderCounts` / `Comparison`; the manifest-against-entry check moved into the core (`RegistryEntry::open()`), shared by the CDP seeder and both checks; the Dashboard's `DemoTenantSeeder` (Tenant 9001 with its reserved ID, a local user `demo-kopitiam@genie.test` / `password`) and `demo-tenant:check` (hourly mart by placed hour); the CDP's `demo-tenant:check` (`pos_orders`, and Ordering Habits through the last build's as-of date) and `demo-tenant:reset --sql` (print only); the kopitiam's login and Organization in `realm-genie.json`; the CLI's `registry <name>` and the Registry–realm test. Core 202 tests, CLI 18, CDP Feature 1473 (DemoTenants 12), Dashboard Feature 391 (DemoTenantTest 9). Found: the CDP's `symfony/yaml` 8.1.9 misreads the cafe and bubble-tea Archetypes (carried to slice 5). Verifier: pass on A–E.
- 2026-12-03: slice 5 ([slice-5-one-command.md](slice-5-one-command.md), [notes-slice-5.md](notes-slice-5.md)): `bin/demo-tenant up|reset|check <name>`. Guards: Postgres up, this checkout's runner started after the Tenant's file, both apps' `.env`, no active run, the realm login (`up`). A prompt lists every shared write, including the `pool_1` batch build. `up` generates or verifies (a stale Demo offers reset and regeneration), seeds the CDP and builds it, seeds the Dashboard, creates `raw_<slug>_genie` with its grants before the first load, requests a Sync and a `batch_build` through the runner, then runs both checks. `reset` is data only. `--dry-run` prints the whole plan. Carry-overs: the CDP's `symfony/yaml` 8.1.13 (all five Archetypes load), the CDP seeder's closing message, the README's "Running a Demo", one line in `AGENTS.md`. CDP DemoTenants 12. Verifier: pass, on dry runs and stand-ins for the guards; the end-to-end run is still to do with the user.
- 2026-12-03: end-to-end run with the user, `bin/demo-tenant up kopitiam -y` on this worktree's stack (reset and regenerated: 2026-06-04 – 2026-12-02, 26,138 orders). The first attempt stopped at the Dashboard warehouse reset (the display-alias seeds hold `tenant_id` as text; fixed in c54db588, one transaction, so nothing was half reset). The rerun passed both checks: the Dashboard's hourly mart 2,497 cells, 25,604 completed orders by placed hour, 0 mismatches; the CDP's `pos_orders` 2,663 cells, 25,604 by completed hour, and Ordering Habits as of 2026-12-02, 2,212 cells, 7,688 Members' orders, 0 mismatches. The Sync and the `pool_1` batch build took about 30 s together. A CDP reset and build had run at 11:37, a minute before the first attempt, from outside this session (CDP run 4): it emptied the old Demo, and the rerun reseeded it.
- 2026-12-03: slice 6 ([slice-6-today.md](slice-6-today.md), [notes-slice-6.md](notes-slice-6.md), [slice-6-revision-map.md](slice-6-revision-map.md)): the Demo runs through today. `anchor: today` (the CLI resolves it; the core never reads the clock, `Registry::resolveAnchor` takes now), and `registry` prints `YESTERDAY`. The Dashboard's `genie` loader takes only the orders completed by its run's now, so a Sync adds the rest; its check takes its cutoff from the latest `completed_at` in `fct_orders` and `fct_speed_orders` (`byPlacedHour`'s cutoff). The user then ruled out app logic changes for the mock data ("if cdp going to show today's data in full, so be it"): the CDP's catch-up command was dropped, and the CDP's seeder loads whole days, adding the files' days after its latest loaded one. A new day extends the Demo: `up` regenerates files that end before today, with no reset (each outlet-day has its own stream, so shared days are byte-identical), seeds or extends the CDP, Syncs, and runs the `pool_1` batch build only when the watermark is missing or before yesterday. Both checks compare only the manifest's period. Core 207, CLI 20, pipeline 408 (the 5 HEAD failures), CDP DemoTenants 14, Dashboard DemoTenantTest 12. Verifier: pass on every item, with dry runs and stand-ins for each `up` branch.
- 2026-12-10: staging designed in [staging.md](staging.md), not built: one `demo` container under a Compose profile (the CDP's runtime, the core and the CLI) generates the files and seeds the CDP at 02:30, and the 03:00 nightly loads the Dashboard; reset deletes Tenant 9001's rows through new `reset_tenant` runner run kinds; `bin/demo-tenant --stack compose` runs the same steps on staging. The generator as POS, Mini Program and Mobile App producers goes to the DataOps backlog.
- 2026-12-10: staging mapped ([staging-map-infra.md](staging-map-infra.md), [staging-map-pipeline.md](staging-map-pipeline.md)) and cut into slices 7a–7i. The maps correct five points in the design ("Calls the build made" under Staging): the Dashboard's reset takes two transactions under ADR-044; `warehouse.sql` already grants `raw_*`; `cdp` needs `target: runtime`; the staging realm's login isn't a copy; the CDP's reset misses `pos_order_payments`. Three questions for the user.
- 2026-12-10: slice 7a ([slice-7a-demo-image.md](slice-7a-demo-image.md), [notes-slice-7a.md](notes-slice-7a.md)): the Demo image. `demo-build` and `demo` stages in the CDP's Dockerfile (the runtime stage plus the dev `vendor/`, the generator's CLI and `demo-tenants.yaml`, laid out as the repo under `/app`), then a last stage `live` equal to `runtime`, so a build with no target is never the Demo (the coordinator's fix for the verifier's one finding); `cdp` builds `target: runtime`; the `demo` service under `profiles: [demo]` (its own image, no ports, `depends_on: {}`, the `demo_tenants` volume at `/app/.demo-tenants`), and the runner mounting it read-only at `/.demo-tenants`. The kopitiam generates and verifies in the image in about 1 s, peak 45 MiB; demo image 1.07 GB against 962 MB. 7f runs it with `run --rm --build`, so a stale image never seeds. Verifier: pass on every point. Open: the seed's peak memory, for `demo`'s `mem_limit` (7f).
- 2026-12-10: slice 7b ([slice-7b-run-kinds.md](slice-7b-run-kinds.md), [notes-slice-7b.md](notes-slice-7b.md)): the `reset_tenant` run kinds' plumbing. Migration 0003 (`reset_tenant` for both products, with a Tenant; `runs_reset_demo_tenant`: 9001 and up); `demo_tenant_refusal` shared by the CLI, `request_run` and the runner's refusal, and `demo_tenant(run)` in the work; a CDP run of a Tenant goes to `cdp_warehouse` whatever the Tenant's placement; `request --dry-run` prints a kind's `PLANS` entry in a read-only transaction and queues nothing; stub work. Runner tests 68, pipeline 418 (the 5 HEAD failures), Dashboard SyncTest 13, CDP Warehouse SyncTest 9. Verifier: pass on every point; ten mutations each caught by a test. Not yet applied to the dev pipeline databases.
- 2026-12-10: slice 7c ([slice-7c-cdp-reset.md](slice-7c-cdp-reset.md), [notes-slice-7c.md](notes-slice-7c.md)): `cdp reset_tenant`. `CDP_RESET_TABLES` beside `CDP_TABLES` (members, member_consents, pos_orders, pos_order_lines, pos_order_payments, segment_memberships); step `delete` as the CDP warehouse's loader, one transaction, a missing table skipped, then `build`; `raw_cdp_deletes` builds the statements for both the work and its plan, so `--dry-run` prints what runs. Runner tests 74, CDP source 25, pipeline 423 (the 5 HEAD failures). Verifier: pass; its two test gaps (a failed delete never builds; the delete signs in as the loader) closed by the builder before the commit.
- 2026-12-10: slice 7d ([slice-7d-dashboard-reset.md](slice-7d-dashboard-reset.md), [notes-slice-7d.md](notes-slice-7d.md)): `dashboard reset_tenant`. Guards before any write: a Demo Tenant with a file, every source `genie`, `raw_` datasets, the run's warehouse, no other run of it queued or running (checked again inside the delete's transaction). `delete` as the transform, one transaction: every base table with a `tenant_id` in core, marts and staging, compared as text, then its finished runs (`status in ('succeeded','failed')`, the builder's call over `id <> this run`: it never deletes a run queued after the guard); `raw` as the loader: drops the raw datasets and their `_staging`; `dlt state`: removes dlt's local folder, path checked. Identifiers through `psycopg2.sql`. `loader_connection(warehouse)` now shared with `cdp reset_tenant`. Runner tests 83, pipeline 434 (the 5 HEAD failures). Verifier: pass on every point; seven mutations each caught. Not run with the real staging logins yet.
- 2026-12-10: slice 7d follow-up (`bdd3c209`): 7e's dry run on dev found 13 marts/staging tables owned by `postgres` (built by a superuser's dbt run), which `information_schema` hid from the transform, so the reset would have skipped them. It now discovers through `pg_catalog` and refuses, before any delete, naming each table, its owner and the `alter table … owner to` fix. Runner tests 85, pipeline 436 (the 5 HEAD failures).
- 2026-12-10: slice 7e ([slice-7e-reset-through-runs.md](slice-7e-reset-through-runs.md), [notes-slice-7e.md](notes-slice-7e.md)): `bin/demo-tenant reset` resets the warehouses only through `cdp reset_tenant` and `dashboard reset_tenant`; a dry run prints each run's own plan and the request it would queue; a refused plan is a guard failure; `guard_no_active_run` counts a reset; `guard_queue_migrations` compares the runner's migration files with `pipeline.schema_migrations` (reset only: `up` never resets). Gone: `dashboard_reset_sql`, `dlt_state_dir`, the CDP command's `--sql`, `WAREHOUSE_TABLES`, `warehouseResetSql`/`Statements` and the superuser advice. CDP DemoTenant 13, whole CDP suite 1760 passed, 2 failed (the `CheckDemoTenant` arch tests, untouched since 11591f08). The HITL files were dropped at the user's request: decisions are asked in chat, and the build's calls are in "Calls the build made (staging)". Verifier: pass; minor: `request`'s dry-run call starts the runner inline rather than through `run_in` (7f swaps it), and a failed run's message could name the run and say a rerun finishes it.
- 2026-12-10: slice 7f ([slice-7f-stack-compose.md](slice-7f-stack-compose.md), [notes-slice-7f.md](notes-slice-7f.md)): `bin/demo-tenant --stack compose` runs every step in the staging stack's containers from the host's checkout (the CDP's and the generator's steps in `docker compose run demo`, the runner's in `exec runner`, SQL as each server's own superuser through argv, Keycloak through `kcadm.sh` in its container); `--stack dev` prints exactly what 7e printed. `--no-batch-build` leaves pool_1's build to the nightly. Skipped on compose, each with a line saying why: the Dashboard's seeder and check, the raw-schema SQL. 7e's verifier findings folded in (the runner's plan and migration list through the helpers; a failed run names itself). The staging timer's command: `/opt/docker/genie-suite/bin/demo-tenant up kopitiam -y --stack compose --no-batch-build`. Verifier: pass; fixed after it: a compose dry run or `check` no longer builds the Demo image (a dry run without the image stops after saying a real run builds it), and `.env` is read as Compose reads it (with `python3`, which the host needs: 7g's runbook). Open for 7g: the seed's peak memory in the demo container, Keycloak's admin login on the host.
- 2026-12-10: slice 7g ([slice-7g-staging-host.md](slice-7g-staging-host.md), [notes-slice-7g.md](notes-slice-7g.md)): `infra/staging/host/systemd/demo-tenant.{service,timer}` run 7f's `up kopitiam -y --stack compose --no-batch-build` at 02:30 Kuala Lumpur as the checkout's owner (a placeholder `User=` the runbook fills in, so an unfilled copy fails rather than runs as root), not `Persistent` (a missed day is added by the next run); the staging realm gains Organization `tenant-9001` (identical to dev's) and `demo-kopitiam@genie.test` (`cdp` `admin`, password `${DEMO_TENANT_PASSWORD}`, required by Compose like every other secret); RegistryRealmTest checks both realms, with entitlements dashboard, cdp and mobile_app; the runbook's "Demo Tenants" section (the host's needs, steps 1–9, by hand, reset, a failed night, a deploy overlapping 02:30). `systemd-analyze verify` passes in a throwaway container; CLI suite 21. Verifier: pass; three minor runbook and test gaps fixed after it. Open, on the host's first run: Keycloak's admin login, the realm import with the real password, the seed's peak memory (step 8 records it here).
- 2026-12-10: slice 7h ([slice-7h-channels.md](slice-7h-channels.md), [notes-slice-7h.md](notes-slice-7h.md)): channels. The Archetype's `channel_mix` takes `pos`, `mini_program` and `app`; `Channels` draws each order's from its own stream `channels:{outlet_ref}:{date}`, so the four pos-only Archetypes' files are byte-identical (hashed before and after, and snapshot manifests for each) and the kopitiam's differ only in `channel`; `Generator::VERSION` stays 0.2.0. The kopitiam is `pos` 0.85 / `mini_program` 0.10 / `app` 0.05. `RegistryEntry::differencesFrom()` also compares `archetype.sha256` with the bundled Archetype's, and `bin/demo-tenant up` asks it through `registry --differences`, so the bash compares nothing itself; `open()` (seeders, checks) keeps comparing the parameters only, since the files agree with themselves. **The kopitiam Demo needs a reset on dev and staging:** its files predate the new mix, and `up` now stops on that. The Dashboard: genie `mini_program` → `mobile_web` and `app` → `app` ("Mini Program", "Mobile App"); Hungry House's Mini Program moves to `mobile_web` with its campaign, reward, tier and segment channel lists; EIOS keeps `mobile`; the Members funnel's App Users count both. **Hungry House's channel charts change on its next build** (its Mini Program orders move from `mobile` to `mobile_web`, the same label). ai-gateway's channel list accepts `mobile_web` and `app`; the Dashboard's `/api/ai/v1` lists each Tenant's channels from its data. Output: notes-slice-7h-output.txt. Verifier: pass (byte-identity of the four pos-only Archetypes at seeds 42 and 7; the channel draw recomputed independently, 0 mismatches; EIOS untouched); one stale seed description fixed after it.
- 2026-12-10: slice 7i ([slice-7i-demo-data-tests.md](slice-7i-demo-data-tests.md), [notes-slice-7i.md](notes-slice-7i.md)): Demo data tests. `shared.first_demo_tenant_id()` (`var` default 9001, held to `FIRST_DEMO_TENANT_ID` by a parse test); four tests in `tests/demo/` of both dbt projects, tagged `demo` by folder: the Dashboard's raw genie orders against the daily serving views (orders, completed, net sales) and its watermark and yesterday's orders; the CDP's raw `pos_orders` (latest version) against `cdp_orders_daily` (orders, gross) and its as-of date. Both builds exclude `tag:demo`; `dashboard batch_build` and `cdp build` end with step `demo data` (`check_demo_data`, `check_cdp_demo_data`, not `test_*`: pytest would collect those), whose error names each Demo, its last order date and `bin/demo-tenant up <name>` (rows through `dbt show`). **A run that failed at `demo data` built its data** (`runner/work.py` `DEMO_DATA_STEP`, `BUILT_ITS_DATA`): `deploy.py` doesn't requeue it, the CDP's `WarehouseSync` reads it as succeeded (its pill follows any CDP build, the nightly's and a deploy's too, so the map's `requested_by` skip was dropped); the Dashboard reads only Tenants' Syncs (docblock). Dev, read-only: the CDP's source-to-target passes and freshness fails on the stale Demo (9001, orders end 2026-12-03); with `first_demo_tenant_id: 99999` both pass; the Dashboard's tests compile only, since dev's `pool_1` has no `core` schema (batch build run 9 failed 2026-12-07). Pipeline suite 450 passed, 5 failed (HEAD's); parse test 3; CDP SyncTest 10. Output: notes-slice-7i-output.txt. Verifier: pass (the 4 tests excluded from both builds and selected by tag:demo; the rule followed by every reader of run status a user sees; the CDP tests rerun on dev; 183 Python tests, SyncTest 10); the Dashboard's two tests compile only until dev's pool_1 builds; one runbook line fixed after it.
- 2026-12-10: **end-to-end on dev** (the user's go-ahead): the 13 postgres-owned marts/staging tables given to `dashboard_transform`; this worktree's runner started (0003 applied to both queues, nightly off); dev Keycloak started. `reset kopitiam`: CDP emptied, `cdp reset_tenant` (run 15) and `dashboard reset_tenant` (run 11) succeeded, 0 rows of 9001 left in `genie_analytics`. Three bugs found and fixed: raw_cdp_staging kept 25,740 of the Tenant's rows (`247f0e70`); "reset, then up" looped on a changed Archetype, since reset keeps the files (`76fb26b9`: `up` regenerates them when nothing is loaded); another Demo's stale data (9002, the indexes branch's chain, ending 2026-12-07) stopped `up` at the CDP build's `demo data` step (`b7241e5d`: `request --wait` exits 3, a warning). `up kopitiam --no-batch-build`: files regenerated (26,183 orders, 182 days, 85/10/5 channels), CDP seeded (6 s), CDP build run 17 built its data (warning: 9002), the CDP's check passes (25,645 orders by hour, Ordering Habits 7,659, 0 mismatches). **Stopped at the Dashboard's Sync** (run 12): its speed models need `core.batch_watermark` and `core.br_recipe_inventory`, which dev's pool_1 lacks since run 9's timed-out batch build. The Dashboard's half waits for a good batch build of pool_1.
- 2026-12-14: main merged in (`Merge main into feature/demo-tenants-staging`): two conflicts in the generator's tests, both sides kept; the staging README's Demo container follows main's one-image-at-a-time deploy. 7j's 9002 setup, which left `chore/tenant-date-indexes` before it merged, is [7j-kopitiam-chain-9002.patch](7j-kopitiam-chain-9002.patch) on main (!36). Tests on the merge: generator core 236 and CLI 23, CDP 1970 of 1974 (the 2 `CheckDemoTenant` arch failures main has too; 1 dropped connection, passing alone), Dashboard 603 (its Pint check fails on main's `AiEngineBearerTest.php`), pipeline 460 of 465 and AI gateway 139 of 145 (main's code fails the same 5 and 6), both dbt projects parse.
- 2026-12-15: **staging, Kopi Lane (Demo Tenants steps 3–8):** deploys since the merge succeeded, so `DEMO_TENANT_PASSWORD` is set. The live realm predates the Demo login and `--import-realm` skips an existing realm, so step 4 ran by hand: user `314839d9-…`, `cdp` `admin`, Organization `tenant-9001` (`5da44b8e-…`) and its member; the check prints `tenant-9001`. Step 4's heredoc never ended when pasted from the raw README (its closing `JSON` keeps the list's indent): the README now has the one-line form that ran (uncommitted). `PIPELINE_TENANTS` is empty (every Tenant). The Demo image built (114 s). **Held before `up`:** swap 99% full (2,269 of 2,301 MB, `si`/`so` near 0: idle pages); RAM plus swap by container: `hh-eios` ≈1.1 GB, Keycloak ≈640 MB, the Back Office's MySQL ≈490 MB (genie-backoffice shares the VM). A `docker builder prune` freed 57 GB of disk (83% → 38%). Step 5 (the Dashboard user), `up`, the timer: not yet. Peak memory of `demo`: not measured yet.
- 2026-12-15: **Hungry House Demo planned** (section above, slices 8a–8g), from [hh-eios-map.md](hh-eios-map.md): `raw_hh_eios` read on dev. The user chose an extracted Archetype over a replay, and keeps the `eios_hh` pipeline; the POS backend's pipeline is its own plan. Three questions for the user: outlets and volume, channels and delivery, the brand name.
- 2026-12-15: slice 8a ([slice-8a-map.md](slice-8a-map.md), [notes-slice-8a.md](notes-slice-8a.md)): `data-pipeline/eios_hh/archetype.py` (pure logic) and `scripts/hh_eios_archetype.py` (read-only transaction on HH's warehouse; `--dry-run` prints) write `catalogues/hungry-house.yaml` (61 items, 18 categories, Merchandise left out) and `archetypes/hungry-house.yaml` (measured: ticket 82.13 on food and drink, payment 60/27/13, void 1%, service charge 10% on dine-in, tax 8%, 500 customers; provisional: 8 outlets at ~150 orders a day, mixes mapped onto today's values, brand, order share 0.30; by hand: `family_restaurant`, 08–22, three peaks). Reruns are byte-identical. Snapshot `hungry-house-42-2026-11-30-7`. Tests: the new pytest file 19, core 250, CLI 23, pipeline 478 passed and 7 failed (none this slice's). 7 days at seed 42: 1,204 orders a day, mean ticket 81.05. Verifier: pass on every point, every figure recomputed with its own SQL; it raised MOBILE → `mini_program` for the user to confirm (calls above).
- 2026-12-16: **the user's answers for the Hungry House Demo:** all 78 stores at about 10,000 orders a day, channels and delivery as Tenant 3's, the name "Hungry House", and `hh-eios` out of staging after it. 8c and 8d stay; 8g removes the service rather than putting it under a profile.
- 2026-12-16: slice 8g ([slice-8g-map.md](slice-8g-map.md), [notes-slice-8g.md](notes-slice-8g.md)): `hh-eios`, its volume and `HH_EIOS_SA_PASSWORD` leave staging's Compose file; the runbook's "Once: `hh-eios` removed" has the host steps, after the deploy and after the Demo's check passes, the volume last. Nothing in the nightly or a deploy fails with Tenant 3 unloaded (no freshness test on it; the watermark is per Tenant); its Sync button fails with "Unable to refresh the data". Tests: `config --quiet` without the key, 13 `sh` blocks through `bash -n`, 37 pipeline tests. Verifier: failed it on step 5, which emptied `secrets.staging.toml` when the backup before it failed, and on a rerun restored an old copy; fixed (one `&&` chain, a temporary file, dated backups; the same for `.env` in step 3), and both cases rerun in a container: the files are unchanged. Also from it: a first install now sets `PIPELINE_TENANTS`. Not run on the host.
- 2026-12-16: slice 8b ([slice-8b-map.md](slice-8b-map.md), [notes-slice-8b.md](notes-slice-8b.md)): `business.outlets` takes a count or a list of named stores; hungry-house lists HH's 78 from `mst_store` (postcodes from the seed), volumes by store type, 40,000 customers. 28 days at seed 42: 9,993 completed orders a day, stores from 72.7 to 224.2, mean ticket RM 82.16, 27,779 customers with an order, about 8 s and 125 MB at most. Core 271, CLI 23, extractor 29; the CDP's outlet ID test now covers the 78 names (its file: 13). Verifier: pass on all 8 (the other six Archetypes identical at two more seeds and periods; stores equal EIOS's and `core.dim_outlets`'; 21 of 21 breaking changes caught). Its three low findings fixed, with tests: a postcode with a line break, a name with spaces around it, and 1,000 or more stores, whose refs would sort wrongly.
- 2026-12-16: slice 8c ([slice-8cd-map.md](slice-8cd-map.md), [notes-slice-8c.md](notes-slice-8c.md)): `delivery`, and the channels `qr`, `kiosk`, `grabfood`, `shopeefood`, `foodpanda`; `channel_mix` is one mix or one per order type; channels are drawn before customers, and a platform order names none; hungry-house's mixes measured from EIOS. 28 days at seed 42: 52.9 / 13.0 / 34.1% dine-in, takeaway, delivery, each channel within a point of EIOS's; 19.7% of completed orders name a customer. kopitiam-chain gets a snapshot. Core 300, CLI 24, extractor 35. Verifier: pass on all 9 (the other six Archetypes identical at two seeds; the mixes recomputed from `raw_hh_eios`; 19 of 19 breaking changes caught). Its finding taken as a follow-up: EIOS's delivery orders are all paid by e-wallet, while the generator's one `payment_mix` pays some in cash.
- 2026-12-16: slice 8d ([slice-8cd-map.md](slice-8cd-map.md), [notes-slice-8d.md](notes-slice-8d.md)): genie's five new channels keep their names in the Dashboard, with Tenant 3's labels; a Demo Tenant's store named as one of HH's takes its region (9001 and up only); two new Demo data tests (known channels, every store a region); the CDP labels BYOD, Kiosk, GrabFood, ShopeeFood and FoodPanda, with QR orders as BYOD, not the prototype's Mini Program (deviations.md). dbt unit 45, pipeline 96, CDP Pest 35, Vitest 158. Verifier: pass on all 9; 159 relations compared before and after, only 9003's rows differ (Tenants 1 and 9002 on sampled dates, 3 and 9001 in full). Fixed from it: a failure of the new tests no longer says "a pipeline bug", and the runbook explains them. Left as designed: the CDP's CSV exports write raw channel codes (`grabfood`), as they did `mini_program`.
- 2026-12-16: slice 8c2 ([notes-slice-8c2.md](notes-slice-8c2.md)): `payment_mix` is one mix or one per order type, read as `channel_mix` is; hungry-house's are EIOS's: dine-in 40/40/20 card, e-wallet, cash, takeaway 39/42/19, delivery all e-wallet. Against 8c's files only the payment method, rounding and collected differ; average ticket RM 82.16 and 9,993 completed orders a day stay. Core 316, CLI 24, extractor 38, the CDP's seeder test 14. Verifier: pass (the other six Archetypes identical in 18 runs; EIOS's shares recomputed). Fixed from it: no test refused a delivery platform as a payment method; a failing comparison of two order lists took minutes to print.
- 2026-12-16: slice 8e-1 ([notes-slice-8e1.md](notes-slice-8e1.md)), in two commits. The CDP seeds one Demo, the one named (`demo-tenant:seed <name>`; `db:seed --class=DemoTenantSeeder` refuses), and both checks run with 512 MB. `bin/demo-tenant login <name>` adds what a running Keycloak lacks of a Demo's login, from the stack's realm file, through `infra/keycloak/demo_login.py`: it never changes what exists, and no password is in an argument or the output, Keycloak's admin password included, which the old script and runbook passed as one. Generator CLI 50, CDP demo tests 18, Dashboard 18. Verifier, on a Keycloak of its own: the code passed, the runbook failed. Fixed from it: staging's step 4 left the shell in the checkout's root, where step 5 fails; a password with a line break is refused in plain words; tests for a name or an alias taken alone, and for `login` asking no database. Not shown: `login --stack compose` on a real host; start there with `--dry-run`.
- 2026-12-16: slice 8e-2 ([notes-slice-8e2.md](notes-slice-8e2.md)): Hungry House Demo, Tenant 9003, 90 days, loaded on dev beside 9001 and 9002. Both apps' checks: 0 mismatches. 78 stores in five regions, seven channels, 9,997 completed orders a day. pool_1's build went from 7 min 37 s to 10 min 15 s (limit 30 min), the databases grew by 6.9 GB. It stays at 90 days until staging is measured.
- 2026-12-16: slice 8f ([notes-slice-8f.md](notes-slice-8f.md)): `bin/demo-tenant up --all` runs every Demo the Registry names, each in its own process; staging's timer runs it at 02:00 with `--before-nightly` (it replaces `--no-batch-build`), which leaves the Dashboard's load to the nightly. On compose, `login` also makes the Dashboard's Tenant and user (`demo-tenant:user`, password on stdin), so the runbook's heredoc is gone. Generator CLI 72, core 316, Dashboard demo 27, CDP demo 17. Reviewed by the coordinator, without a separate verifier; fixed: the runbook's Tenant list named 9003 before it may load. Not shown: a real Compose stack, and both Demos ending by 03:00.

# Slice 2 map: the CDP side of `DemoTenantSeeder`

**Status:** read-only exploration, 2026-12-02, branch `feature/tenant-generator`. Paths are relative to `apps/cdp/` unless they start with `data-pipeline/`, `packages/`, `infra/` or `tools/`. "(inferred)" marks what was reasoned, not read. Read with [findings.md](findings.md) and [plan.md](plan.md).

**Top risks for the seeder** (each detailed below):
- **Warehouse cursor (§5).** dlt loads `members` and `pos_orders` by `updated_at`, with a 1-hour lookback and one cursor for every Tenant. A row inserted with a back-dated `updated_at` (as `MemberSeeder` does) is never loaded into a warehouse that has loaded before. Set `updated_at = now()`; `created_at` and `completed_at` can stay back-dated.
- **No outlet or item names (§4).** `OrderNames::of()` returns nothing, so the UI shows `outlet_id` and `item_id` as they are.
- **CDP sign-in is SSO only (§1).** `GENIE_AUTH_MODE=local` does not apply. Tenant 9001 needs a Keycloak Organization and a user of its own.
- **Reset (§7).** `raw_cdp` never deletes. A reset that cleans only the CDP still shows the old rows after the next build.

## 1. Tenants

- **Table** `tenants` (cdp_app, connection `pgsql`): `id` unsignedBigInteger primary key (not auto-increment), `name`, `timestampsTz` (`database/migrations/0001_01_01_000000_create_tenants_and_users_tables.php:15-19`). `users`: `idp_subject` unique, `tenant_id` foreign key to tenants, `name`, `email` (:21-30).
- **Model** `app/Models/Tenant.php`: `$incrementing = false` (:24), `HasFactory`, `InCdpDatabase`. `TenantFactory` draws an id in 1000..999_999 with `fake()->company()` (`database/factories/TenantFactory.php`).
- **How a Tenant is created:**
  - At sign-in, `ProvisionCdpUser::provision()` creates or renames the Tenant from the token's `tenant_id` and `tenant_name` (`app/Auth/ProvisionCdpUser.php:23-24`).
  - A new Tenant gets `SyncPrebuiltSegments::forTenant()` (:27-29).
  - `MemberSeeder` does the same by hand: `Tenant::find(3) ?? forceFill(['id'=>3,'name'=>…])->save()`, then `SyncPrebuiltSegments::forTenant()` (`database/seeders/MemberSeeder.php:105-109`).
- **What the CDP keeps per Tenant:**
  - No entitlements, outlets or settings table. Entitlements and roles come from the Keycloak token on each request (`Identity` claim `genie_organization`, `packages/genie-auth/src/Identity.php:37-74`).
  - Gates read them: `AppServiceProvider.php:165,170`. Discount Reliance needs the `mobile_app` entitlement (`app/Analytics/Http/HabitsController.php:34-36`).
  - Loyalty falls back to the defaults (off) when no `ProgrammeVersion` exists (`app/Customer/Loyalty/ProgrammeVersion.php:144-152`).
- **Keycloak org id is not tenants.id.** `tenants.id` is the Organization's `tenant_id` attribute, for example `"3"` for Hungry House (`infra/keycloak/realm-genie.json:423-452`).
- **Dev login for Tenant 9001:**
  - The CDP hard-codes `'mode' => 'sso'` (`config/genie-auth.php:10`), so `GENIE_AUTH_MODE=local` has no effect.
  - Keycloak needs an Organization with attributes `tenant_id: ["9001"]`, `tenant_name`, and `entitlements: ["cdp","mobile_app"]`, and a user who is a member of only that Organization and holds a `cdp` client role (for example `admin`, as `owner@genie.test` does at `realm-genie.json:333-342`). `Identity` refuses a user with anything other than exactly one Organization (`Identity.php:48-49`).
  - An existing user cannot be reused: `ProvisionCdpUser` refuses a user whose CDP copy belongs to another Tenant (`ProvisionCdpUser.php:33-35`).
  - The realm file is imported only when the realm doesn't exist (`infra/keycloak/README.md:9`), so a running Keycloak needs the Admin API instead (the portal's `app/Keycloak/KeycloakAdmin.php` has `createOrganization` and `createUser`, :60,126).
  - The seeder only needs the `tenants` row. Sign-in creates `users`.

## 2. Members

- **`members` columns** (customer DB, `database/migrations/customer/2026_10_21_000000_create_member_tables.php:24-43` plus later migrations):

  | Column | What to write |
  |---|---|
  | `id` | uuid primary key, from `HasUuids` |
  | `tenant_id` | the Tenant |
  | `phone` | `string(15)`, digits only, `60123456789` (:27-28). Nullable since `2026_11_23_000003_anonymise_members.php:37`. Unique per Tenant where `deleted_at is null` (`2026_10_28_000003_soft_delete_members.php:23`). Demo `+60…` becomes `60…`: `MalaysianPhone::normalize` or `mobile` (`app/Customer/Members/MalaysianPhone.php:14,28`, regex `^601\d{8,9}$`) |
  | `first_name`, `last_name` | nullable, 100 characters each. The Demo has one `name`, which has to be split |
  | `email` | nullable |
  | `birthday` | nullable date. Demo `date_of_birth` maps here |
  | `gender` | nullable. No Demo source |
  | `notes` | nullable |
  | `join_source` | `string(20)`, not null, `JoinSource` enum: `pos`, `mini_program`, `app`, `import`, `staff` |
  | `joined_outlet_id` | nullable `string(100)`. No Demo source; could be the first order's outlet |
  | `created_at` | the join time. The warehouse's `joined_on` is `created_at` in Asia/Kuala_Lumpur (`data-pipeline/dbt/cdp/models/staging/stg_cdp__members.sql`), so Demo `joined_on` sets it |
  | `updated_at` | `now()`: see §5 |
  | `deleted_at` | soft delete |
  | `number`, `code` | set by a database trigger (`2026_11_23_000000_add_number_to_members.php:44-54`); `code` is generated `CUS-000001` |
  | `opt_out_code` | unique, nullable, set by the model hook below |
  | `profile_complete` | generated: first, last, email, birthday and gender all present (`2026_11_06_000000_offer_issues_and_points_offers.php:64-68`). Without gender, always false |

- **Model hooks:**
  - `Member::booted()` `creating` sets `opt_out_code ??= OptOutLink::newCode()` (`app/Customer/Members/Member.php:77-79`), using `random_int`, so it is not deterministic.
  - `BelongsToTenant::creating` takes the current Tenant's id, or needs an explicit `tenant_id` when none is current (`app/Tenancy/BelongsToTenant.php:26-40`).
  - The global scope makes every query fail with `TenantNotSet` unless a Tenant is current (:22-24).
  - `$fillable` holds only the profile fields (`Member.php:64,69`). `join_source`, `joined_outlet_id` and the timestamps go through `forceFill`.
- **How `MemberSeeder::signUp()` signs a Member up** (`MemberSeeder.php:155-192`):
  - `new Member([...profile])`, then `forceFill(['join_source'=>JoinSource::Pos,'joined_outlet_id'=>$outlet,'created_at'=>$joinedAt,'updated_at'=>$joinedAt])->save()`.
  - Then one `MemberConsent` per `Channel::cases()` (`sms`, `email`, `whatsapp`, `push`), each with `granted`, `source => ConsentSource::Pos`, `outlet_id`, `pos_staff_id` and `recorded_at => $joinedAt`, saved through the model.
  - Push is always false. Email is granted only when the Member has an email (:194-203).
  - The whole run is `CurrentTenant::run($id, …)` around `CustomerDatabase::transaction(...)` (:111,118).
  - Audits: `MemberAudit` rows for 4 Members (`edited`, `exported`) by a staff `User` (:313-342). Optional.
- **Consents trigger:** `member_consents` has an after-insert row trigger that keeps `member_current_consents` (`2026_11_11_000001_create_all_members_tables.php:36-50`). It fires on bulk inserts too.
- **What the pages need:**
  - Ordering Habits reads only warehouse marts (§5). It needs a Member to exist in `raw_cdp.members`, because `int_cdp_visits` keeps only orders whose Member exists (`data-pipeline/dbt/cdp/models/intermediate/int_cdp_visits.sql`, `exists (… stg_cdp__members …)`).
  - The Members list reads `members` left-joined to `member_rhythms` and `member_points` (`app/Customer/Members/MemberList.php:203-204`), plus `member_current_consents` for Reachable (:51). Consents and rhythms are optional, but visits show blank until `rhythms:rebuild`.

## 3. Orders

- **`pos_orders`** (customer DB):

  | Column | Type | Demo source |
  |---|---|---|
  | `id` | bigint auto | — |
  | `tenant_id` | bigint | Tenant |
  | `pos_order_id` | `string(100)`, unique (`tenant_id`, `pos_order_id`) | `order_ref` |
  | `member_id` | uuid null, FK (`tenant_id`, `member_id`) → members | `customer_ref` → Member id; null for a Walk-in |
  | `order_version` | uint | 1; **2 when voided** (`MemberSeeder.php:219`; a void is a newer version, `ApplyPosEvent.php:129-133`) |
  | `outlet_id` | `string(100)` | `outlet_ref` (or code/name: §4) |
  | `business_date` | date | `business_date` |
  | `completed_at` | timestamptz | `completed_at` |
  | `channel` | `string(30)` | `channel` (`pos`) |
  | `order_type` | `string(30)` | `order_type` (`dine_in`, `takeaway`) |
  | `items` | uint null | Σ `lines.quantity` (`ApplyPosEvent.php:90`) |
  | `gross` | ubigint, not null | `totals.gross` |
  | `promotion_discount` | ubigint, default 0 | `totals.discount` |
  | `voucher_discount` | ubigint, default 0 | 0 |
  | `service_charge`, `tax` | ubigint null | `totals.service_charge`, `totals.tax` |
  | `collected` | ubigint | `totals.collected` (rounding included; **no rounding column**) |
  | `cash_voucher_paid` | ubigint, default 0 | 0 |
  | `refunded` | ubigint, default 0 | 0 |
  | `currency` | `char(3)` | `totals.currency` |
  | `captured_offline` | bool, not null | **no source** → false |
  | `voided_at` | timestamptz null | **no source**: `MemberSeeder` uses `completed_at + 20 min` (:231) |
  | `points_earned`, `points_spent` | bigint, default 0 | leave at 0 |
  | `tier`, `points_expire_on` | null | leave null |
  | `created_at`, `updated_at` | timestamptz | `updated_at = now()` (§5) |

  Sources: `2026_10_21_000001_create_pos_tables.php:53-75`, `2026_10_29_000003_add_sales_to_pos_orders.php:21-23,61`, `2026_11_09_000000_keep_order_data.php:25-46`, `2026_10_27_000000_create_loyalty_tables.php:162`, `2026_11_12_000002_vouchers_v2.php:65`.
- **No source in the CDP:** `placed_at`, `totals.net` and `totals.rounding`.
- **`pos_order_lines`** (`2026_11_09_000000_keep_order_data.php:53-71`, plus `order_version` uint not null from `2026_11_25_000000_add_order_version_to_pos_order_lines.php:20,31`):

  | Column | Type | Demo source |
  |---|---|---|
  | `tenant_id`, `pos_order_id` | FK (`tenant_id`, `pos_order_id`) → pos_orders | the order's |
  | `order_version` | uint | must equal the order's; staging joins on it (`stg_cdp__pos_order_lines.sql`) |
  | `position` | usmallint, unique per order | 1.. |
  | `line_id` | `string(100)` | `line_ref` |
  | `item_id` | `string(100)` | `item_ref` |
  | `category_id` | null | `menu_items.category.category_ref` |
  | `combo_id` | null | null |
  | `qty` | uint | `quantity` |
  | `unit_price` | ubigint | `unit_price` |
  | `promotion_discount` | ubigint, default 0 | `discount` |
  | `voucher_discount` | ubigint, default 0 | 0 |
  | `net` | ubigint | `net` |

- **`pos_order_payments`** exists (`2026_11_12_000000_create_pos_order_payments.php:18-32`):
  - Columns: `tenant_id`, `pos_order_id` (FK), `position` (unique per order), `method` `string(30)`, `provider` null, `amount`, and `reservation_id` null.
  - A check constraint requires `reservation_id` exactly when `method='cash_voucher'` (`vouchers_v2.php:78`).
  - `PaymentMethod` values are cash, ewallet, card, cash_voucher, duitnow, loyalty and other (`app/Customer/Orders/PaymentMethod.php`). The Demo's `card`, `ewallet` and `cash` all fit.
  - No mart reads payments; only the order page does (`app/Customer/Orders/OrderRecord.php:38,57`). Optional.
- **How `MemberSeeder` builds rows:**
  - `order()` (:209-236): `pos_order_id` `ORD-%06d`, voided 3% with `order_version` 2, `business_date` from `completed_at` in Asia/Kuala_Lumpur, `created_at` and `updated_at` back-dated to the order time.
  - `basket()` (:242-270): lines with `position`, `line_id` `L<n>`, `item_id`, `category_id`, `combo_id`, `qty` 1, `unit_price`, `net`.
  - Inserted with `PosOrder::query()->insert()` and `PosOrderLine::query()->insert()` in chunks of 500 (:129-134).
  - `MemberSeeder` writes no payments, `items`, `service_charge` or `tax`.

## 4. Outlets and menu items

- **No outlets or items table in the CDP.** `outlet_id`, `item_id` and `category_id` are opaque `string(100)` values (`create_pos_tables.php:11-13`). `KnownOutlets` builds the list from the distinct `pos_orders.outlet_id` and `members.joined_outlet_id` (`app/Customer/Orders/KnownOutlets.php:18-23`).
- **No names anywhere.** `OrderNames::of()` returns empty maps (`app/Customer/Orders/OrderNames.php:18-21`: "No producer sends them yet, so every ID shows as itself").
  - The Ordering Habits outlet filter shows `name => $names[$id] ?? $id` (`app/Analytics/OutletChoice.php:31-35`). Its ids come from `cdp_orders_daily` (`LifecycleHistory::orders()`).
  - Frequently Bought Together's `itemNames` comes from the same empty `OrderNames` (`HabitsController.php:41`).
- **Options for readable names:**
  - Write the outlet `code` or `name` as `outlet_id`, and the item `name` as `item_id` (both fit in 100 characters).
  - Or fill `OrderNames` from the Demo files, which is a code change.

## 5. Recalculation

- **`rhythms:rebuild {--tenant= : Only this Tenant}`** (`app/Customer/Moments/RebuildRhythms.php:15`):
  - For each Tenant, runs `CurrentTenant::run($id, fn () => $rhythms->rebuild())`.
  - `Rhythms::rebuild()` deletes the Tenant's `member_rhythms`, then upserts one row per Member with non-voided orders: `days_visited`, `first_visit_on`, `last_visit_on`, `usual_gap_days`, `lapses_on`, `visits`, `spent` (`app/Customer/Moments/Rhythms.php:33-73`).
  - It writes no Moments. The Members list and the Member profile use it; Ordering Habits does not.
  - Run as `php artisan rhythms:rebuild --tenant=9001`.
- **`segments:sync-prebuilt {--tenant=}`** (`app/Segments/SyncPrebuiltSegments.php:17`). The static `forTenant(int)` creates the Prebuilt Segments and is idempotent.
- **`segments:evaluate`** (no options, every Tenant) (`app/Segments/EvaluateSegments.php:16-45`):
  - Reads `FactsAsOf::latest()` (`cdp.cdp_refresh`) and queues the `EvaluateSegment` job for each Segment not yet run for that as-of date.
  - It needs a queue worker (`composer dev` runs `queue:listen` and `queue:listen customer`, `composer.json` scripts.dev).
  - It is scheduled every 15 minutes (`routes/console.php`), but no scheduler runs in dev.
  - Segments are not needed for Ordering Habits.
- **Warehouse marts:**
  - **Commands**, from `data-pipeline/`:
    - `uv run python -m runner request cdp build --wait` queues a run. It needs a runner serving (`bin/dev` starts `uv run python -m runner`, `bin/dev:33,51`) and `PIPELINE_PRODUCTS` containing `cdp` (`data-pipeline/.env.example:9`).
    - Without a runner, `uv run python -m sync.cdp` does the same (`data-pipeline/README.md:198-201`, `sync/cdp.py`).
    - `cdp build` takes no `--tenant-id` or `--warehouse` (`runner/__main__.py:89-96`). It is one load for every CDP Tenant into `raw_cdp` (`cdp/pipeline.py:18-28`), then `dbt build` over `dbt/cdp` (`sync/cdp.py:44-47`).
  - **Load** (`data-pipeline/cdp/source.py`):
    - `members` and `pos_orders` merge on `id` with cursor `updated_at` and `lag` 3600 s (:28,101-104,136-138,440-446). The cursor is global across Tenants. **Rows inserted with `updated_at` older than the last load minus 1 hour are skipped for good.**
    - `pos_order_lines` and `member_consents` use cursor `id` with a lag of 1000 ids, so new rows always load.
    - Personal columns are never loaded (:38-40).
  - **Marts** (`data-pipeline/dbt/cdp/models/`), all built from `int_cdp_visits`: Members' non-voided orders with `business_date <= cdp_as_of_date()`, for Members present in `stg_cdp__members`:
    - `cdp_member_orders_hourly`: per Tenant, `business_date`, `outlet_id` and **hour of `completed_at`** in `business_timezone()` (Asia/Kuala_Lumpur).
    - `cdp_member_order_gaps`.
    - `cdp_order_items`: a distinct join of visits to `stg_cdp__pos_order_lines`, matched on the order's `order_version`.
    - Tables are rebuilt in full on each build (README:206).
    - **The graph's hour is the completion hour, not `placed_at`.** The CDP check must bucket by `completed_at` (5 to 55 minutes after `placed_at` in the generator).
- **What else Ordering Habits reads:**
  - `AnalyticsPage::read()` needs `FactsAsOf::latest()` (`cdp_refresh`) and `LifecycleHistory::firstOrderOn()` (`cdp_tenant_history`). Without both, the page renders empty (`app/Analytics/Http/AnalyticsPage.php:31-36`).
  - Member Orders comes from `cdp_orders_daily` (`OrderSplit`).
  - Members and Repeat Rate come from `cdp_member_daily`, and the tier and channel parts from `cdp_member_profile` (`app/Analytics/OrderingHabits.php:53-80,218`).
  - The CDP-side Warehouse has no caches. `BusinessDay` is only `now()` in Asia/Kuala_Lumpur (`app/Customer/BusinessDay.php:14-18`).

## 6. Side effects on insert

- **No observers or listeners on Members or orders.**
  - The only model hooks are `Member::creating` (opt-out code), `BelongsToTenant::creating` and `ProgrammeVersion::creating` (`grep static::creating`).
  - The only listener is the warehouse session guard (`AppServiceProvider.php:179`).
  - Every effect of an order (points, tier, vouchers, rhythms, Moments, referrals) is inline in `ApplyPosEvent`, so bulk `insert()` skips it (findings.md §4).
- **Database triggers that fire on bulk insert:**
  - `members_number`, before insert (`add_number_to_members.php:54`).
  - `member_consents_keep_current`, after insert (`create_all_members_tables.php:48`).
  - No trigger is on `pos_orders`, `pos_order_lines` or `pos_order_payments`.
- **Creating a Member through the model:** uuid, `opt_out_code`, the Tenant check, and the database number. Nothing else. The `joined` Moment is written only by `SignUpMember` (`app/Customer/Members/SignUpMember.php:69`).
- **Later, if someone runs them:**
  - `moments:record` writes `birthday` and `lapsed` Moments for every Tenant (`app/Customer/Moments/RecordMoments.php`).
  - `member_moments` is append-only and has an FK to members, so a Moment blocks deleting the Member.
  - Scheduled commands don't run in dev (no `schedule:work` in `bin/dev` or `composer dev`).

## 7. Reset (one Tenant)

- **Two CDP databases:**
  - `pgsql`: `genie_cdp`, schema `cdp_app`.
  - `customer`: `genie_cdp_customer`, schema `cdp_customer`, reached only through `CustomerDatabase::connection()` and `transaction()` (`app/Customer/CustomerDatabase.php:16-32`; `config/database.php:87-118`).
  - Every customer table carries `tenant_id` with no FK to tenants. Children reference Members through (`tenant_id`, `member_id`) with **no cascade** (`create_member_tables.php:61,76`), except `member_import_rows` (`create_member_imports.php:81`).
- **Delete order for what the Demo writes**, in the customer database:
  1. `pos_order_payments`, then `pos_order_lines`, then `pos_orders`.
  2. `member_rhythms`, then `member_current_consents`, then `member_consents`, then `member_audits`, then `member_addresses`.
  3. `members`: a real `delete`, not a soft delete.
  4. `member_numbers` where `tenant_id`, so numbering restarts at CUS-000001.
- **Append-only** (`refuse_change()` before update or delete):
  - Customer database: `point_entries`, `loyalty_programme_versions` (`create_loyalty_tables.php:156-158`), `point_lot_spends`, `member_moments`, `change_log`, `member_list_exports` and `loyalty_programme_cancellations`.
  - cdp_app: `segment_versions`, `segment_runs`, `broadcasts`, `broadcast_audiences`, the campaign tables and `whatsapp_template_versions`.
  - The bulk path writes none of the customer ones, so the Demo's Members stay deletable unless `moments:record` or a real POS event ran.
- **The Tenant row and its Segments can't be removed:** `segments` → `tenants` and `segment_versions` → `segments` are FKs, and `segment_versions` refuses deletes. Keep the Tenant and its Prebuilt Segments across resets. `segment_memberships` has no trigger and can be deleted by `tenant_id`.
- **Warehouse:**
  - `raw_cdp` only merges and never deletes. New Member UUIDs on a re-seed leave the old Members in `stg_cdp__members`, and old `pos_order_id`s outside the new period stay.
  - A reset must also delete `tenant_id = 9001` from `raw_cdp.members`, `member_consents`, `pos_orders` and `pos_order_lines` before the build.
  - `raw_cdp` is owned by `cdp_raw_loader`. The CDP's `warehouse` connection is `cdp_reader`, read-only (`app/Warehouse/WarehouseDatabase.php:41-49`), so the seeder can't clean it. Use a superuser `psql` on `genie_cdp_warehouse`, or a pipeline-side step.

## 8. Composer

- **How `genie/auth` comes in:** `apps/cdp/composer.json` has `"repositories": [{"type":"path","url":"../../packages/genie-auth"}]` and `"genie/auth": "^0.1"` in `require`. The lock entry has dist `path` and `../../packages/genie-auth` (`composer.lock:741-746`).
- **For the core:** add `{"type":"path","url":"../../tools/tenant-generator/core"}` and `"genie/tenant-generator-core": "^0.1"`. Core's `composer.json` has `"version": "0.1.0"`, so `^0.1` resolves.
- **Versions match:**
  - PHP: CDP `^8.3`, core `^8.3`.
  - Faker: CDP `require-dev` `fakerphp/faker: ^1.23`, locked **v1.24.1** (`composer.lock:7653-7654`); the core needs `~1.24.1`.
  - Yaml: CDP `require-dev` `symfony/yaml: ^8.1`, locked **v8.1.9** (`composer.lock:10634-10635`); the core needs `^7.4 || ^8.0`.
- **Put the core in `require-dev`, not `require`.**
  - Faker and yaml are dev-only in the CDP. `require` would make them production dependencies.
  - The Docker build copies only `packages/genie-auth` before `composer install --no-dev` (`Dockerfile:35-38`), and `Dockerfile.dockerignore` whitelists only `packages` and `apps/cdp`, so `tools/` is absent from the image build.
  - `database/seeders` is in the production autoload. A seeder that references core classes autoloads fine and fails only if it is run without the core.
  - Whether `composer install --no-dev` tolerates a missing path for a dev-only package: (inferred) yes from the lock, but check it with a Docker build.
- **No TOML parser** is in the CDP's lock. The Registry `demo-tenants.toml` needs one, or the seeder reads something else.

## 9. Tests

- **Where they live:** Pest, `tests/Feature/**`. `tests/Pest.php:58-67` extends `TestCase` with `RefreshDatabases`.
- **`RefreshDatabases`** (`tests/RefreshDatabases.php`):
  - `RefreshDatabase` over both databases: `schemas:prepare` and `migrate:fresh` for `pgsql`, then for `customer` with `--path=database/migrations/customer` (:16-27).
  - It wraps each test in a transaction on `[null, 'customer']` (:32-35).
- **Test databases** (`phpunit.xml:28-35`): `genie_cdp_testing`, `genie_cdp_customer_testing` and `genie_cdp_warehouse_testing`. `ParallelDatabases` is registered in `tests/TestCase.php`.
- **Marts in tests:** `Tests\Support\WarehouseMarts::fresh()` creates the marts from dbt's contract (`data-pipeline/dbt/cdp/models/marts/_cdp__models.yml`) and commits rows through a second connection. Tests don't run dbt.
- **Example to copy:** `tests/Feature/Members/MemberSeederTest.php`. It calls `$this->seed(MemberSeeder::class)` twice (idempotency), then checks counts inside `app(CurrentTenant::class)->run(3, fn …)`.
- **The fixture problem:** seeders take no arguments (plan), so the test needs a way to point the seeder at a small fixture directory (config or env), plus a Registry entry.

## 10. Dates that would hide November 2026 data

- **As-of date.** The marts are built as of `cdp_as_of_date()`, which is yesterday in Asia/Kuala_Lumpur (`data-pipeline/dbt/shared/macros/current_business_date.sql:35-40`). A build today (2026-12-02) gives as-of 2026-12-01. Orders after it are excluded (`int_cdp_visits`, `cdp_tenant_history`). Override with `--vars '{cdp_as_of_date: …}'`.
- **Period.** The default is 91 days, with 28, 91 and 364 allowed (`app/Analytics/Period.php:15-17`), counting back from the as-of date. The start is clamped to the Tenant's first order (`start()`, :44-47). A 7- or 28-day Demo ending 2026-11-30 is inside the window.
- **No comparison for a short Demo.** `previous()` is null when the period before would start before `first_order_on` (:73-79), so a short Demo shows no "before" comparison. Choose 28 days, or generate at least 2 × the period.
- **All Transactions** uses `BusinessDay::today()` as the as-of date, with the same `Period` (`app/Customer/Orders/OrderLedger.php:27-31`), so November is visible there with no build.
- **The load cursor (§5)** is the real date trap. Back-dated `updated_at` makes the rows invisible in every mart, whatever their dates.
- **Members' `created_at`.** Keep it as the Demo's `joined_on`, which is before every order. The Members list's "New" is joins in the last 28 days (`MemberList.php:38,94`), so a 2024 join date is simply not new.

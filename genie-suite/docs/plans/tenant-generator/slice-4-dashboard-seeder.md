# Slice 4: the Dashboard's seeder, the checks, and the Demo login in the realm

**Status:** mapped 2026-12-03, not built. Exploration: [slice-4-5-map.md](slice-4-5-map.md) (§ references below are to it). Depends on slice 3 (the `genie` source) only for the end-to-end run, not for its tests.

**User's decisions (2026-12-03):**
- **The Demo runs on this worktree's stack** until the branch is merged. The user stopped the main checkout's `bin/dev`, and copies their own `apps/dashboard/.env` into this checkout. Agents never create, copy or edit an `.env` or `secrets.toml`.
- **The Demo's Keycloak login lives in `infra/keycloak/realm-genie.json`** (option C). A fresh machine gets it when Keycloak first imports the realm. No script creates it, and the Tenant Portal stays out.

**Calls made for this slice** (not decisions; recorded here only):
- **The dev Dashboard signs in locally** (`GENIE_AUTH_MODE=local`, §1). So it needs a `tenants` row and a local user. Under SSO, `ProvisionSsoUser` would make both and link the local user by its verified email (§1), so the two modes don't clash.
- **No `data_sources` row.** No Dashboard code reads one (§2).
- **The seeder requests no pipeline run.** `TenantSync` can request only a Sync, and the Demo also needs a `batch_build`, which no Dashboard code can request (§3). Slice 5's `bin/demo-tenant` runs both through the runner. The seeder prints them instead, as the CDP's does.
- **The ID rule moves into the core.** Three places need the CDP's readable IDs: the CDP seeder, the Python loader (slice 3) and both checks. `outlet_id` is the outlet's name in upper kebab case. The PHP ones share one class. The Python loader keeps its own copy, pinned by a test to the kopitiam's outlet ID.
- **The expected counts are computed in the core**, once, with Pest tests. Each app's check only reads its own tables and compares.

## Scope

| # | Where | What |
|---|---|---|
| A | `tools/tenant-generator/core` | `Format\GenieIds` and `Check\HourlyOrderCounts` (below), with Pest tests |
| B | `apps/cdp` | the seeder uses `GenieIds`; `demo-tenant:check`; `demo-tenant:reset --sql` |
| C | `apps/dashboard` | `composer.json` (path repository, `require-dev`), `DemoTenantSeeder`, `demo-tenant:check`, Feature tests |
| D | `infra/keycloak` | the kopitiam's login and Organization in `realm-genie.json`; the README's dev users |
| E | `tools/tenant-generator` (CLI) | `registry <name>`, for `bin/demo-tenant` (slice 5), and a test that every Registry entry has its realm login |

No migrations. No production code path changes: each piece is a new class, a new command or a `require-dev` package.

## A. The core

**`Format\GenieIds`** (`tools/tenant-generator/core/src/Format/GenieIds.php`), static, no framework:
- `outletId(string $name): string`: upper kebab case, ASCII. It must equal `Str::upper(Str::slug($name))` for every outlet name the five Archetypes produce. Test it against that list as literals, since the core has no Laravel.
- `itemId(string $itemRef): string`: `itm-` removed, then upper case.
- `posOrderId(string $orderRef): string`: the `order_ref` unchanged.
- Move the rule out of `apps/cdp/database/seeders/DemoTenantSeeder.php:414-418` and its item counterpart. The CDP seeder calls `GenieIds`. Its feature tests must pass unchanged.

**`Check\HourlyOrderCounts`** (`core/src/Check/HourlyOrderCounts.php`): reads a verified `Reader` and returns `array<string, int>` keyed `"{outlet_id}|{business_date}|{hour}"`. The hour is 0–23, in the order's own `+08:00` offset, never the machine's timezone.
- `byPlacedHour(Reader $r): array`: completed orders, by the hour of `placed_at` (else `completed_at`). This is the Dashboard's rule (slice 3, decision 2).
- `byCompletedHour(Reader $r, bool $customersOnly, ?string $throughDate): array`: completed orders, by the hour of `completed_at`. With `$customersOnly`, only orders with a `customer_ref`. With `$throughDate`, only `business_date ≤` that date. This is the CDP's rule (§5).
- `compare(array $expected, array $actual): Comparison`, a small value object:
  - `cells`, `expectedTotal` and `actualTotal`;
  - `mismatches`: a list of `[key, expected, actual]`, sorted by key, missing cells counted as 0;
  - `passed()`: no mismatches and `expectedTotal > 0`, so an empty mart against an empty expectation never passes.
- **Pest:**
  - a tiny hand-written Demo directory, or one generated in the test with a 2-day kopitiam;
  - an order whose placed and completed hours differ lands in different cells under the two rules;
  - voided orders are excluded;
  - the per-day totals of `byPlacedHour` equal `expected.json`'s `orders`;
  - `compare` on equal, missing and extra cells.

## B. The CDP

- **`App\DemoTenants\CheckDemoTenant`**, `php artisan demo-tenant:check {name}`, beside `ResetDemoTenant`. It reads the Registry entry and the directory, and refuses a directory whose manifest doesn't match the entry, as the seeder does. Then it makes two comparisons. Both are read-only.
  1. **`pos_orders` against the files:**
     - actual: on connection `customer`, `count(*)` per `outlet_id`, `business_date` and `extract(hour from completed_at at time zone 'Asia/Kuala_Lumpur')`, with `voided_at is null`, for the Tenant;
     - expected: `byCompletedHour($r, false, null)`.
  2. **Ordering Habits:**
     - actual: through `OrderHabits` / `WarehouseDatabase::forTenant('cdp_member_orders_hourly', $id)`, `sum(member_orders)` per `outlet_id`, `business_date` and `hour`;
     - expected: `byCompletedHour($r, true, $asOf)`, where `$asOf` is the as-of date the CDP's last build used (`FactsAsOf`, from `cdp_refresh`).
  - **Output:** per comparison, the cells and totals, then the first 20 mismatches as `date hour outlet expected actual`. Exit `FAILURE` on any mismatch, or when the Tenant has no rows.
  - Pattern: `rhythms:check` (`apps/cdp/app/Automations/CheckRhythms.php:26-38`).
- **`demo-tenant:reset --sql`**: prints only the `raw_cdp` delete statements, one per line, with no `docker exec` wrapper, so `bin/demo-tenant` can pipe them into psql. Without the flag, the output stays as it is today.
- **Feature tests**, extending the existing `DemoTenantSeeder` tests:
  - seed a small fixture, then `demo-tenant:check` passes on `pos_orders`;
  - delete one order, then it fails and names the cell;
  - Ordering Habits: stub `cdp_member_orders_hourly` in the test warehouse, the way the existing Habits tests do. Check how they do it before writing a new stub.

## C. The Dashboard

**`composer.json`**: add the path repository `../../tools/tenant-generator/core` beside `genie-auth`'s, and `require-dev` `genie/tenant-generator-core: ^0.1` and `symfony/yaml: ^8.1`, as `apps/cdp/composer.json:8-39` does. Run `composer update genie/tenant-generator-core symfony/yaml` only, and commit `composer.lock`.

**`Database\Seeders\DemoTenantSeeder`** (`apps/dashboard/database/seeders/DemoTenantSeeder.php`):
- **Run with** `php artisan db:seed --class=DemoTenantSeeder` for every Registry entry; `seedEntry(RegistryEntry $entry)` seeds one. It isn't called from `DatabaseSeeder`.
- **Refuses** in production, without the core (with the composer message the CDP uses), and below Tenant 9001.
- **The `tenants` row:** `Tenant::query()->forceFill(['id' => $id, 'tenant_name' => <Archetype brand name>, 'tenant_status' => 'active'])->save()` when missing. The sequence is never touched (§2).
  - An existing row with the same name is left as it is.
  - A different name is refused, and the seeder changes nothing.
  - The brand name comes from the Archetype through the core, as the Portal's seeder gets it, so the seeder needs no generated files.
- **The user:** email `demo-<name>@genie.test`, name `"<Brand> Demo"`, `tenant_id` = the Tenant, `Hash::make('password')` (the Keycloak password, so one login works in both modes), and `email_verified_at` = now.
  - An existing user with that email in the same Tenant is left as it is; its password isn't reset.
  - In another Tenant, the seeder refuses.
  - Use the `User` model, not the factory: the factory is for tests.
- **Placement:** if `TenantFilePlacements` doesn't place the Tenant, warn: `data-pipeline/tenants/<slug>.toml` is missing from this checkout (slice 3 commits the kopitiam's), or the Dashboard needs a restart.
- **Prints at the end:** the sign-in (`http://localhost:8000`, the email, `password`) and the pipeline steps still to do (`bin/demo-tenant up <name>`, or the runner requests from slice 5).
- One transaction per entry.

**`App\Console\Commands\CheckDemoTenant`**, `php artisan demo-tenant:check {name}`. It uses attribute `#[Signature]` / `#[Description]`, as `IssueAiGrant` does.
- It reads the entry and the directory, and checks the manifest against the entry (shared code: see "Shared" below).
- **Actual:** `HourlySalesByOutlet::forTenant($id)`, then `sum(total_orders)` grouped by `outlet_id`, `business_date` and `hour`. It runs on the read-only `dashboard_reader` connection, through the existing placement.
- **Expected:** `byPlacedHour($r)`.
- If the Tenant isn't placed, it exits `FAILURE` with the placement message above, not a stack trace.
- Output and exit code are as the CDP's.

**Shared:** the manifest-against-entry check now lives in the CDP seeder.
- If it is app-free, move it into the core as `Registry\RegistryEntry::assertMatches(Manifest $m)`, so the CDP seeder, both checks and the Dashboard share one rule.
- If it isn't, copy it into the Dashboard and say so in the notes file.

**Feature tests** (`apps/dashboard/tests/Feature/DemoTenantTest.php`), on the app's existing helpers and factories:
- **Seeder:**
  - creates the Tenant and the user;
  - running it twice changes nothing;
  - refuses a 9001 held under another name, and the email in another Tenant;
  - the `tenants` sequence is unchanged.
- **Check:**
  - generate a 2-day fixture with the core in the test (as the CDP's tests do);
  - `placeTenant(9001)` (`tests/Support/Pipeline.php:53`);
  - seed the hourly mart from `byPlacedHour` with `seedHourlySalesRows` (`tests/Support/MartRebuild.php`), splitting a cell across two channels to prove the sum;
  - then: passes; fails on one changed cell; fails on an empty mart; fails cleanly when unplaced.
- The `Sso` suite isn't touched.

## D. The realm

`infra/keycloak/realm-genie.json`, matching the login made by hand on 2026-12-02 (the user's machine already has it, so nothing on this machine changes):
- **`users[]`:** `demo-kopitiam@genie.test`, with:
  - `firstName` "Kopi Lane", `lastName` "Demo", `emailVerified: true`, `enabled: true`;
  - password `password` (`temporary: false`);
  - `clientRoles` `{dashboard: [admin], cdp: [admin]}`. No `tenant-portal` role: the portal is a mock.
- **`organizations[]`:**
  - alias `tenant-9001`, name `Kopi Lane (#9001)` (the portal's `KeycloakSync` naming, so a later portal seed finds it by `tenant_id` and agrees);
  - attributes `tenant_id ["9001"]`, `tenant_name ["Kopi Lane"]`, `entitlements ["dashboard","cdp","mobile_app"]`;
  - `members [{username: demo-kopitiam@genie.test}]`, and no domains, as today.
- **`infra/keycloak/README.md`:**
  - a row in "Dev users";
  - a line under Organizations;
  - one sentence: a machine whose realm was imported before this change doesn't get the login. `bin/demo-tenant up` reports it missing and points to the re-import steps already in the README.
- Nothing parses the realm file's users or Organizations (only comments and `ensure_clients.py`'s clients), so no other code changes.

## E. The CLI

- **`php tools/tenant-generator/tenant-generator registry {name}`** prints the entry as `KEY=value` lines for bash:
  - `NAME`, `TENANT_ID`, `ARCHETYPE`, `SEED`, `DAYS`;
  - `ANCHOR` (as written: `yesterday` or a date);
  - `RESOLVED_ANCHOR` (yesterday in the Archetype's timezone, or the date);
  - `DIRECTORY` (`.demo-tenants/<name>`), `SLUG` (the pipeline's: underscores);
  - `EMAIL` (`demo-<name>@genie.test`).
  - With `--generate-command`, it prints the exact `generate` line the seeders already print.
  - An unknown name exits 1 and lists the entries.
- **The Registry–realm test:** for every Registry entry, `realm-genie.json` has the user `demo-<name>@genie.test` and an Organization with `tenant_id` = the entry's, `tenant_name` = the Archetype's brand name, and `members` containing the user. The test fails with the entry to add.

## Out of scope

- Running anything against the shared databases or Keycloak. Tests run on the worktree's own test databases.
- The pipeline (slice 3) and `bin/demo-tenant` (slice 5).
- The Dashboard's performance targets and display aliases for 9001 (§2): cards that need them stay empty.

## Done when

- **Core:** Pest is green, with the new tests.
- **CDP:** feature tests are green, the existing `DemoTenantSeeder` ones unchanged.
- **Dashboard:** Feature is green, including `DemoTenantTest`.
- **CLI:** tests are green.
- `realm-genie.json` is valid JSON, and the Registry–realm test passes.
- `composer validate` passes in `apps/dashboard`.
- The verifier checks A–E against this map. The end-to-end run is slice 5's.

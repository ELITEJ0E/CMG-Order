# Slice 2 notes (worker)

Read with [slice-2-cdp-seeder.md](slice-2-cdp-seeder.md) and [slice-2-cdp-map.md](slice-2-cdp-map.md) after a
compaction, before any code.

## Coordinator change (mid-slice)
- The Registry reader lives in the core, not the CDP: `Genie\TenantGenerator\Core\Registry\Registry` and
  `RegistryEntry`, Pest tests in `tools/tenant-generator/core/tests/RegistryTest.php`. Framework-free; the raw anchor
  string is kept (`yesterday` or a date), `hasFixedAnchor()` says which. Default path: walk up from a start dir to
  the one holding `demo-tenants.yaml`, or an explicit path.

## Findings against the map
- CDP commands are registered by list in `apps/cdp/bootstrap/app.php` `withCommands([...])` (line 74), with no
  discovery, so `demo-tenant:reset` needs one entry there (the only existing CDP file touched besides composer.*).
- Arch rule (tests/Arch/CustomerApiTest.php): `App\Customer` may be used only in App\Customer, App\Providers,
  Database, Tests. So the code that deletes Customer rows lives in the Database namespace (the seeder), and the
  command in App\ calls it.
- Tests' databases: phpunit.xml sets DB_DATABASE=genie_cdp_testing, DB_CUSTOMER_DATABASE=genie_cdp_customer_testing,
  WAREHOUSE_DATABASE=genie_cdp_warehouse_testing, user postgres (`<env>` without force, so a shell env var wins).

## Public API (slices 2b, 4 and 5 call these)

Core, `tools/tenant-generator/core/src/Registry/` (framework-free; tests `core/tests/RegistryTest.php`):
- `Registry::FILE = 'demo-tenants.yaml'`, `DIRECTORY = '.demo-tenants'`, `FIRST_TENANT_ID = 9001`, `YESTERDAY = 'yesterday'`.
- `Registry::find(string $startDirectory): Registry` (walks up to the dir holding demo-tenants.yaml),
  `Registry::locate(string $startDirectory): string` (that file's path), `Registry::fromFile(string $path): Registry`.
- `->path(): string`, `->root(): string` (repo root = the file's dir), `->entries(): array<string, RegistryEntry>`,
  `->has(string $name): bool`, `->entry(string $name): RegistryEntry` (throws InvalidRegistry, listing the names),
  `->forTenant(int $tenantId): ?RegistryEntry`.
- `RegistryEntry` (readonly): `name`, `archetype`, `randomSeed`, `anchor` (raw: "yesterday" or YYYY-MM-DD), `days`,
  `tenantId`, `directory` (absolute `<root>/.demo-tenants/<name>`); `hasFixedAnchor(): bool`,
  `relativeDirectory(): string`, `generateCommand(): string` (from the repo root, with `--out=.demo-tenants/<name> --force`),
  `differencesFrom(Manifest): list<string>` (archetype, random_seed, days; anchor_date only when fixed).
- `InvalidRegistry extends \InvalidArgumentException`. Validation: entry name `^[a-z0-9][a-z0-9-]*$`; keys exactly
  archetype, random_seed, anchor, days, tenant_id; archetype a bundled name (`Archetype::available()`); seed int ≥ 0;
  anchor "yesterday" or a real date (unquoted YAML dates are parsed with PARSE_DATETIME and accepted); days ≥ 1;
  tenant_id ≥ 9001 and unique.

CDP:
- `Database\Seeders\DemoTenantSeeder` (database/seeders/DemoTenantSeeder.php):
  - `run(): void`: every Registry entry (`Registry::find(base_path())`); each directory must exist, match the entry
    (checked before verify) and verify, else RuntimeException with `generateCommand()`.
  - `seedTenant(string $directory, int $tenantId): bool`: true when seeded; false, changing nothing, when the Tenant
    already has Members or orders (warns through `$this->command` if set). Throws RuntimeException in production,
    without the core, for a Tenant ID < 9001, or for a directory that does not verify (first 3 problems + `verify` command).
  - `resetTenant(int $tenantId): array<string,int>`: rows deleted by table. Customer DB, one transaction, in order:
    pos_order_payments, pos_order_lines, pos_orders, member_rhythms, member_current_consents, member_consents,
    member_audits, member_addresses, members, member_numbers; then cdp_app segment_memberships (Tenant-scoped).
    Refuses (nothing deleted) when point_entries, point_lot_spends or member_moments hold the Tenant's rows; an FK
    violation from any other table rolls back and is reported.
  - `static warehouseResetSql(int $tenantId): string`: deletes from raw_cdp.members, member_consents, pos_orders,
    pos_order_lines, segment_memberships.
  - `static refuseUnlessAvailable(): void`: production, and `class_exists(Reader::class)`.
- `App\DemoTenants\ResetDemoTenant`: `demo-tenant:reset {name} {--registry= : default demo-tenants.yaml at the repo root}`.
  Registered in bootstrap/app.php `withCommands([... ResetDemoTenant::class])`. Prints rows deleted, then the
  `docker exec genie-postgres psql -U postgres -d genie_cdp_warehouse -c "<sql>"` line.

## Decisions where the map left a choice, or the code disagreed
- bootstrap/app.php: one import and one entry in `withCommands` (no command discovery in the CDP). Not in the map's
  file list; the only way to register the command without a new provider (which would need bootstrap/providers.php).
- Reset logic lives in the seeder (Database namespace) because the arch test lets only App\Customer, App\Providers,
  Database and Tests use App\Customer; the command in App\DemoTenants only calls it.
- Append-only check covers the three customer tables that reference Members (point_entries, point_lot_spends,
  member_moments). change_log, member_list_exports and the loyalty programme tables are staff or Tenant records with no
  FK to members, so they don't block a reset; refusing on them would make a Tenant with a loyalty programme
  unresettable for good.
- Reset also deletes segment_memberships (map §7: deletable by tenant_id), since they name Members that are gone.
- `category_id` = `category_ref` without `cat-`, upper-case (MAINS), like item_id; map §3 named the source.
- Phone through `MalaysianPhone::mobile()` (normalise + check), failing loudly if a Demo phone isn't a mobile.
- First order per customer compared by timestamp (outlets could differ in offset).
- Member `created_at` = joined_on 12:00 Asia/Kuala_Lumpur as a UTC Carbon (the model formats without offset; app tz UTC).
  Bulk rows carry ISO 8601 strings with offset, so timestamptz never depends on the session time zone.
- Inserts: all orders first, then all lines, then all payments (each streamed from orders.jsonl, chunks of 500).
  Interleaving chunk by chunk took 70 s for the kopitiam's 182 days on a new Tenant, 47 s of it in lines' and 18 s in
  payments' inserts (FK checks; probably a plan made while pos_orders was nearly empty). Now 6.6 s.
- The Tenant is created (name = brand name) and `SyncPrebuiltSegments::forTenant()` run only when it is missing.
- Registry tests (duplicate id, id < 9001, unknown key) are in the core's RegistryTest, since the Registry moved there.

## Tests and the databases they used
- CDP: `apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php`, 6 tests, 2324 assertions. The fixture is
  generated in the test: kopitiam seed 42, 3 days to 2026-11-30, `customers.count` 30 (bundled YAML via
  `InstalledVersions::getInstallPath('genie/tenant-generator-core')`, edited into a temp file).
- Run on private databases (phpunit.xml's `<env>` has no force, so shell variables win), created and dropped by hand:
  ```sh
  for db in genie_cdp_testing_demo_tenant genie_cdp_customer_testing_demo_tenant genie_cdp_warehouse_testing_demo_tenant; do
    docker exec genie-postgres psql -U postgres -d postgres -tAc "create database $db"; done
  cd apps/cdp && DB_DATABASE=genie_cdp_testing_demo_tenant DB_CUSTOMER_DATABASE=genie_cdp_customer_testing_demo_tenant \
    WAREHOUSE_DATABASE=genie_cdp_warehouse_testing_demo_tenant php artisan test --filter=DemoTenant
  # then: drop database ... with (force), the same three
  ```
  Without the variables they use phpunit.xml's genie_cdp_testing / genie_cdp_customer_testing, shared with other agents.
- CDP arch tests (tests/Arch): 26 passed. Core: 183 passed (21 new). CLI: 13 passed. Pint passed on every new file.
- The kopitiam's 182 days (400 customers, 26,140 orders, 67,288 lines, 25,605 payments) seeded on the private
  database as a new Tenant: 6.6 s with rhythms (396 rhythms); reset deletes them all.

## To see the data (in order, from the repo root; the coordinator runs these with the user)
1. `php tools/tenant-generator/tenant-generator generate --archetype=kopitiam --seed=42 --anchor=yesterday --days=182 --out=.demo-tenants/kopitiam --force`
   (`.demo-tenants/kopitiam` holds a stale 7-day run today: the seeder refuses it, "days is 7, not 182").
2. `cd apps/cdp && composer install` (once, for the core's path package), then `php artisan db:seed --class=DemoTenantSeeder`
   (creates Tenant 9001 "Kopi Lane", Members, orders, rhythms; writes the shared dev databases).
3. `cd data-pipeline && uv run python -m runner request cdp build --wait` (or `uv run python -m sync.cdp` without a runner).
4. PENDING: sign in to Tenant 9001 through Keycloak (an Organization with tenant_id 9001 and entitlements cdp,
   mobile_app, and a user of its own with a cdp role): an open decision (slice 2b).
5. Open the CDP (:8002), Ordering Habits; All Members and All Orders show the data without step 3.
To redo: `php artisan demo-tenant:reset kopitiam` in apps/cdp, then the printed raw_cdp SQL, then steps 2–3.

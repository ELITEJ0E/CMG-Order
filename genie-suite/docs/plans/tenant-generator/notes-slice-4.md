# Slice 4 notes (worker)

Re-read this and slice-4-dashboard-seeder.md after a compaction, before code.

## Found before building
- The CDP's reset tests were already failing (3 of 6) before this slice: `demoRegistry()` in
  `apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php` writes `anchor: 2026-11-30` unquoted, which the Registry
  refuses since 11bb0e46. Fixed in the helper only (quoted), no test body changed.
- The manifest-against-entry rule was already app-free in the core (`RegistryEntry::differencesFrom(Manifest)`); only
  the CDP seeder's `openFor()` wrapper (directory missing, mismatch, verify, messages with the generate command) lived
  in the app.

## Decisions
- Core: `RegistryEntry::assertMatches(Manifest)` (throws InvalidDemoTenant) and `RegistryEntry::open(): Reader` (the
  CDP's old `openFor`, messages unchanged), plus `InvalidDemoTenant::summary($directory)` (the CDP's old `invalid()`).
  The CDP seeder, both checks share them: moved, not copied.
- `GenieIds::outletId` refuses a non-ASCII name (InvalidArgumentException) rather than transliterate: Str::slug's ascii
  table is not available in the core, and the Python loader copies the rule. Every bundled brand and area is ASCII.
  Also `categoryId` (the CDP's `cat-` rule), so the CDP seeder has no ID rule of its own.
- `HourlyOrderCounts::key()` builds the `"{outlet_id}|{business_date}|{hour}"` key; apps build their actual keys
  through it. Mismatches sort in natural order (hour 9 before 10).
- `Comparison::cells` = keys in expected ∪ actual.

## Commands
- core: `cd tools/tenant-generator/core && vendor/bin/pest`
- CLI: `cd tools/tenant-generator && vendor/bin/pest`
- CDP: `cd apps/cdp && php artisan test --compact tests/Feature/DemoTenants`
- Dashboard: `cd apps/dashboard && php artisan test --compact tests/Feature/DemoTenantTest.php`

## Progress (resumed worker)
- A (core) was complete on resume: core Pest 202 green. Kept as is.
- B (CDP) done: `App\DemoTenants\CheckDemoTenant` (registered in bootstrap/app.php withCommands), `--sql` on reset,
  `DemoTenantSeeder::warehouseResetStatements()` (warehouseResetSql implodes it). Tests added to
  DemoTenantSeederTest.php (helpers `demoRegistryWithFixture()`, `demoHourlyMart($asOf)` over `WarehouseMarts`).
- Decision: `reset --sql` prints the SQL only and resets nothing (slice 5 runs the plain reset first, then `--sql | psql`);
  errors go to stderr with --sql so nothing but SQL reaches the pipe.
- Found: the CDP's symfony/yaml 8.1.9 drops all but the first word of an inline mapping key (`{ Milk Tea: 6 }` reads
  `Milk`), so `Archetype::named('cafe'|'bubble-tea')` throws in the CDP; core (8.2.0) is fine. Not fixed (CDP composer
  update not in scope; quoting the keys changes those Archetypes' sha256). The CDP slug test lists brands as literals.
  The Dashboard must resolve symfony/yaml ≥ 8.2 or the same applies there.
- Laravel's `expectsOutputToContain`: one output line satisfies only one expectation; put one per line.
- Core: `Comparison::report($what, $limit)` (summary line, indented mismatches, "(and N more)"), used by both checks.
- C (Dashboard) done: composer path repo + require-dev (lock: core 0.1.0 added, symfony/yaml 8.1.1 → 8.1.13, which
  parses the spaced keys fine). `Database\Seeders\DemoTenantSeeder` (ctor-injected Placements; static
  `refuseUnlessAvailable()`, `placementProblem()` shared with the check), `App\Console\Commands\CheckDemoTenant`
  (auto-discovered). Tests `tests/Feature/DemoTenantTest.php` 9 green; a `max()` mutation fails the pass test.
- Core: `RegistryEntry::slug()` (name with `_` for `-`), used by the Dashboard seeder's placement message and the CLI.
- D done: realm user `demo-kopitiam@genie.test` (after admin@genie.test) and Organization `tenant-9001` (no domains, as
  `genie`); README: Organizations line, Dev users row, the re-import sentence. JSON valid.
- E done: `App\Commands\RegistryCommand` (`registry {name} {--generate-command} {--registry=}`), values shell-quoted only
  when needed; unknown name → stderr + exit 1. Tests `RegistryCommandTest.php`, `RegistryRealmTest.php` (fails with
  the full entry to add, via `$this->fail`; mutation-checked). CLI 18 green.
- Dashboard `--parallel` fails on this worktree (`pipeline.runs` missing in genie_testing_tenant_sim_test_N): run the
  Feature suite serially.
- Full suites: Dashboard Feature must run as `php -d memory_limit=2G vendor/bin/pest --compact tests/Feature` (artisan
  test's subprocess keeps 128M and dies in WorkbookPayload; Export alone passes): 391 passed. CDP Feature 1473 passed,
  2 skipped. Dashboard test cleanup uses `new Filesystem`, not the facade (gone at shutdown).
- Status: slice 4 built; awaiting coordinator review.

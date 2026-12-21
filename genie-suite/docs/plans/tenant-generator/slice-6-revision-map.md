# Slice 6 revision map: the CDP loads whole days

Requirement: slice-6-today.md, section "Revision: the CDP loads whole days". Everything else in slice 6 stays as built.

## Files and lines (uncommitted slice 6 state)

- `apps/cdp/app/DemoTenants/CatchUpDemoTenant.php`: delete (untracked).
- `apps/cdp/bootstrap/app.php`: restore to HEAD (`git checkout -- apps/cdp/bootstrap/app.php`). The only change was the command's import and registration.
- `apps/cdp/database/seeders/DemoTenantSeeder.php`:
  - class docblock (~:38-40): replace the cutoff and catch-up wording with the whole-days extension;
  - `run()` :69-73 and `seedTenant()` :83-95: drop `$completedThrough`;
  - `catchUpTenant()` ~:97-127: remove; fold "extend" into `seedReader()` (~:216-250): with orders, insert those whose `business_date` is after `max(business_date)` of the Tenant's `pos_orders`, Members from `membersOf()` (~:307-322, keep), `rhythms:rebuild` only if any were added; with Members but no orders, refuse as now; with neither, seed as at HEAD;
  - keep `latestCompletedAt()` only if something still calls it (bin/demo-tenant reads the Dashboard, not this);
  - `insertOrders()` ~:328-352: filter on business_date (`$afterDate`, null = all) instead of completed_at.
- `apps/cdp/app/DemoTenants/CheckDemoTenant.php`: remove `$loadedThrough` and its message part (~:58-60) and the 4th argument of both `byCompletedHour` calls (~:63, ~:79); keep both `whereBetween('business_date', $period)` lines and the docblock's period sentence (drop its cutoff sentences).
- `tools/tenant-generator/core/src/Check/HourlyOrderCounts.php`: `byCompletedHour` loses `$completedThrough` if no caller remains (grep apps/ and tools/); remove its Pest cases in `core/tests/HourlyOrderCountsTest.php`; keep `byPlacedHour`'s.
- `bin/demo-tenant`:
  - `plan_loads()` ~:374-383: CDP branch `seed` (no orders: Members and every order in the files) or `extend` (has orders: the seeder adds the files' days after its latest loaded day; none on the same day);
  - `confirm_up()` ~:399-404 wording to match;
  - `load_cdp()` ~:428-438: always `php artisan db:seed --class=DemoTenantSeeder --force`, then the CDP build;
  - the final message: the Dashboard's orders run up to the latest loaded completed_at (Sync adds the rest); the CDP holds the files' days in full, today included.
- `tools/tenant-generator/README.md` ~:80 and ~:110: same wording; no catch-up command.
- `docs/plans/tenant-generator/notes-slice-6.md`: add a "Revision" section; mark D's catch-up items superseded.

## Tests: `apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php`

- Helpers `demoTenantFixture()` :41, `demoRegistryWithFixture()` :87, `demoCounts()` :66, `demoHourlyMart()` :96.
- Change :165 "a Tenant that already has Members or orders is not seeded again": Members without orders refuse; orders extend.
- Remove :347-445 (the cutoff helpers and tests, catch-up tests); keep :446 (the period test).
- Add: seed the fixture (anchor D), then seed from the same Archetype and seed regenerated with anchor D+1 (same days): exactly day D+1's orders are added, with lines and payments; a third run adds nothing; `demo-tenant:check` passes after each (with `demoHourlyMart`). See how `demoTenantFixture()` generates the fixture and generate the D+1 one the same way.

## Runs

- `cd apps/cdp && php artisan test --compact tests/Feature/DemoTenants`
- `cd tools/tenant-generator/core && vendor/bin/pest`
- `bash -n bin/demo-tenant`, then `bin/demo-tenant up kopitiam --dry-run` (read-only).

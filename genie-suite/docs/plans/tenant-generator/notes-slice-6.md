# Slice 6 notes (worker)

Re-read this and slice-6-today.md after a compaction, before code.

## Progress
- [x] A today (CLI, Registry, yaml, registry command)
- [x] B HourlyOrderCounts cutoff
- [x] C loader cutoff
- [x] D CDP seeder cutoff, catch-up, check
- [x] E Dashboard check cutoff
- [x] F bin/demo-tenant, README

## Decisions
- Core `Registry::TODAY`, `RELATIVE_ANCHORS`, `Registry::resolveAnchor(string $anchor, DateTimeImmutable $now, string $tz)`:
  shared by GenerateCommand and RegistryCommand (both had their own `yesterday` resolution; one place now).
- `HourlyOrderCounts::byPlacedHour(Reader, ?DateTimeImmutable $completedThrough = null)`,
  `byCompletedHour(Reader, bool, ?string, ?DateTimeImmutable $completedThrough = null)`. core 207, CLI 20 green.
- Loader: `build_genie_source(dir, tid, dsid, ingested_at=None, completed_through=None)`; one `run_now`; filter
  `datetime.fromisoformat(order["completed_at"]) > cutoff` skips. `load_genie(..., completed_through=None)` passes it
  positionally. test_genie_source 35 (3 new, mutation-checked).

## Map change (coordinator, mid-build)
- A new day EXTENDS the Demo: `up` on a behind Demo regenerates ending today (same days, period slides), no reset, no
  prompt of its own; then CDP catch-up (T0 < completed_at <= now, over any gap), Dashboard Sync, batch build because
  the watermark is behind yesterday. The old reset-and-regenerate prompt goes. Files not matching the entry
  (open() refuses): stop, tell the user `bin/demo-tenant reset <name>` then `up`.
- New G: core Pest anchor D vs D+1 byte-identical shared outlet-days; both checks filter actual counts to the
  manifest's period from..to (CDP Ordering Habits starts at from too); a feature test per app (row before from passes).
- Done-when dry run: behind branch and first-load branch (+ catch-up via stand-ins).
- [x] G core: StreamIndependenceTest extended with a slid period (anchor D+1, same days).
- [x] D CDP (SUPERSEDED by the Revision below: catch-up command, seeder cutoff and check cutoff removed): seeder `seedTenant($dir, $tid, ?DateTimeImmutable $completedThrough = null)`; `catchUpTenant(Reader, tid,
  ?DateTimeImmutable = null): array{added, after, latest}`; `static latestCompletedAt(tid): ?CarbonImmutable`;
  shared `insertOrders(reader, tid, members, ?after, through)` (orders generator closure fed to orderRows/lineRows/
  paymentRows); `membersOf()` maps customer_ref -> Member by phone (customers.jsonl is period-independent).
  `App\DemoTenants\CatchUpDemoTenant` registered in bootstrap/app.php. Check: cutoff = latestCompletedAt, actual
  filtered whereBetween business_date [from,to] for pos_orders AND Habits; Habits expected ALSO gets the cutoff
  (deviation from "unchanged": harmless, more correct when a load was before yesterday's last order).
  CDP DemoTenants 17 green. Voided orders have no payments (test gotcha).
- [x] E Dashboard: check's cutoff = max(completed_at) over core.fct_orders (via FctOrder table name) and
  core.fct_speed_orders (no model; DB::connection(warehouses->connectionFor)) parsed as naive local in
  config('dashboard.business_timezone'); mart filtered whereBetween [from,to]; no core rows -> report then fail
  "core holds no orders for Tenant N". Test stub `resetCoreCompletedAtFixtures()` in tests/Support/MartRebuild.php
  (ALTER fct_orders ADD completed_at; CREATE fct_speed_orders minimal; TRUNCATE). DemoTenantTest 12 green.
  Dev probe: genie_analytics core.*.completed_at = timestamp without tz; watermark 9001 = 2026-12-02.
- [x] F: registry command also prints YESTERDAY (Archetype tz). bin/demo-tenant: files() -> FILES generate|extend|current
  (manifest archetype.name/random_seed/period.days/fixed anchor compared in bash; mismatch -> fail "reset then up");
  plan_loads() -> CDP_STEP seed|extend (was catch-up; superseded by the Revision), CLOSED, BATCH (watermark missing or < YESTERDAY); confirm_up lists only what
  runs; regenerate() after the prompt; load_cdp(); Sync; batch build only if BATCH; final message with latest loaded
  completed_at from core. Old reset-and-regenerate prompt and RESET_RAN removed. README "Running a Demo" + Registry.
- Dry runs: real (extend + catch-up + no batch), stand-ins in a /tmp tree with PATH shims for docker (reads) and php
  (registry --registry=tree yaml): first load (generate + seed + batch), same day with watermark behind (batch),
  mismatch (days 90: stops).
- Final: core 207, CLI 20, pipeline 408 passed / 5 known failures, CDP DemoTenants 17, Dashboard DemoTenantTest 12
  (full Dashboard Feature 394 green).

## Revision: the CDP loads whole days (2026-12-03)
User: no app logic for mock data; the CDP shows today in full. Map: slice-6-revision-map.md.
- [x] `CatchUpDemoTenant.php` deleted; `apps/cdp/bootstrap/app.php` restored to HEAD.
- [x] Seeder: `seedTenant($dir, $tid)` (no cutoff). `seedReader()`: max(business_date) of pos_orders not null ->
  `extend(Reader, Tenant, int $tid, string $latestDay): bool` (membersOf, insertOrders after the day, rhythms:rebuild
  only if added; false + "Nothing was added" when 0); else Members exist -> warn, false; else seed as at HEAD.
  `insertOrders(reader, tid, members, ?string $afterDate)` filters `business_date > $afterDate`.
  `catchUpTenant()`, `latestCompletedAt()` and the BusinessDay import removed (no caller left).
- [x] CDP check: no `$loadedThrough`; period filters and the period docblock sentence kept.
- [x] `HourlyOrderCounts::byCompletedHour(Reader, bool, ?string)` (cutoff gone; `count()` still takes one for
  `byPlacedHour`). Its cutoff Pest assertions removed, byPlacedHour's kept. Core 207 green.
- [x] Tests: `demoTenantFixture(string $anchor = '2026-11-30')` cached per anchor; `demoRows`, `demoRegistry`,
  `demoRegistryWithFixture`, `demoHourlyMart` take the anchor. Cutoff/catch-up tests replaced by one extend test
  (D seed, D+1 adds exactly 1 Dec's orders with lines and payments, rerun adds nothing, check after each; the mart is
  re-made with WarehouseMarts::fresh() before the D+1 check, as a build would). :165 test: orders -> nothing more from
  the same files; Members without orders -> refused. CDP DemoTenants 14 green.
- [x] bin/demo-tenant: CDP_STEP seed|extend, always `db:seed --class=DemoTenantSeeder --force` (with a fail hint),
  prompt/plan/final message/header reworded; files() extend line "then the new days are loaded below". README same.

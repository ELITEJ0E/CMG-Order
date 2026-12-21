# Slice 6: today, loaded up to now

**Status:** built 2026-12-03, revised the same day (the CDP loads whole days). Follows slices 1–5 (all built, and the end-to-end run passed).

**User's decisions (2026-12-03):**
- **The Demo runs through today, the full day, in its files.** But each load into an app takes only the orders completed by the time it runs.
- **Later loads pick up what has "happened" since:** the Dashboard's Sync button, and `bin/demo-tenant up`, which also catches up the CDP. No separate command.
- **A new day extends the Demo; it doesn't reset it** (user, 2026-12-03). `up` on the next day regenerates the files ending today and loads only what's new. Each outlet-day's orders come from their own stream (`orders:{outlet}:{date}`), so the days shared with the old files are identical, and today's orders are the only new ones. The period stays `days` long, so it slides. The day that falls out stays in the databases, harmlessly older than the period.

**Calls made for this slice:**
- **"Happened" means `completed_at ≤ cutoff`.** An order reaches POS's outputs when it completes (`OrderCompleted`). The cutoff is the load's own clock: `now`, injectable for tests.
- **A voided order appears with its final status** when it completes. It doesn't show as completed first and flip 20 minutes later (2% of orders, invisible in the hourly graphs).
- **No new storage for the cutoff.** Orders load in time order, so the latest loaded `completed_at` *is* the effective cutoff: no order exists between it and the load's clock, or it would have loaded. Each check derives its cutoff that way. No migration, no new table.
- **The batch build runs only when the Tenant's watermark is behind yesterday:** a first load, or after a reset. A same-day `up` doesn't rebuild `pool_1`. Today stays in the speed layer, which Live Updates reads.
- **The core still never reads the clock.** The CLI resolves `today`, as it resolves `yesterday`. Cutoffs are passed in.

## Revision: the CDP loads whole days (user, 2026-12-03)

**User:** "i dont think we should change app logic to make this mock data works. if cdp going to show today's data in full (even we at the half day), so be it."

So the CDP loads whole days, today included, and gets no new command. The Dashboard keeps the cutoff: it lives in the Demo's own loader (`data-pipeline/genie/`) and in its demo-only check, not in app logic. This revision replaces D below, and the CDP parts of B and F:

- **Gone:** `App\DemoTenants\CatchUpDemoTenant`, its registration in `apps/cdp/bootstrap/app.php` (restore it to HEAD), `DemoTenantSeeder::catchUpTenant()`, the seeder's `$completedThrough`, and the CDP check's cutoff on both POS Orders and Ordering Habits.
- **The seeder extends by whole days.** For a Tenant with orders, it inserts the Demo's orders whose `business_date` is after the Tenant's latest loaded `business_date`, with their lines and payments, through the same `insertOrders()`. It reuses the Members (`membersOf()`) and runs `rhythms:rebuild` only if it added any. On the same day it adds nothing, so a rerun changes nothing. With Members but no orders, it still refuses. With neither, it seeds everything as at HEAD. `run()` and `seedTenant()` both behave this way; the messages say which happened.
- **The CDP check** keeps the period filter (part G) and compares every order in the files' period, as at HEAD.
- **`HourlyOrderCounts::byCompletedHour`** loses its cutoff if nothing calls it with one. `byPlacedHour` keeps it, for the Dashboard.
- **`bin/demo-tenant up`'s CDP step** always runs the seeder (it seeds or extends), then the CDP build. The prompt, the dry run, the final message and the README say the CDP holds the files' days in full, today included. The Dashboard holds the orders completed by its last load, and its Sync adds the rest.
- **Tests (CDP):**
  - drop the cutoff and catch-up tests;
  - seed the fixture, then seed again from the same fixture regenerated one day later (same seed and `days`), and get exactly the new day's orders; a third run adds nothing;
  - the check passes after each;
  - Members without orders still refuse.

## Scope

| # | Where | What |
|---|---|---|
| A | `tools/tenant-generator` (CLI and core) | `--anchor=today`; the Registry accepts `anchor: today`; the kopitiam set to `today`; `registry` resolves it |
| B | `tools/tenant-generator/core` | `HourlyOrderCounts` takes a cutoff |
| C | `data-pipeline/genie/` | the loader's cutoff |
| D | `apps/cdp` | the seeder's cutoff, `demo-tenant:catch-up`, the check's cutoff |
| E | `apps/dashboard` | the check's cutoff |
| F | `bin/demo-tenant`, README | `up` extends and catches up; the batch build only when needed |
| G | `tools/tenant-generator/core` | a test that a later anchor keeps the shared days byte-identical |

## A. `today`

- **CLI** (`tools/tenant-generator/app/Commands/GenerateCommand.php:22,72-79`): `--anchor` accepts `today` (today in the Archetype's timezone) beside `yesterday` and a date. The help text and the docblock say so.
- **Registry** (`core/src/Registry/Registry.php`, `RegistryEntry.php:18,25,31-34`):
  - `anchor` may be `today`. Add a `Registry::TODAY` constant beside `YESTERDAY`.
  - `hasFixedAnchor()` is false for both words.
  - Tests in `RegistryTest`.
- **`demo-tenants.yaml`:** the kopitiam's `anchor: today`, with the `days` unchanged (182).
- **`registry <name>`:** `RESOLVED_ANCHOR` is today's date for `today`. Tests in `RegistryCommandTest`.
- **The format is unchanged**, and the generator too: a period ending today is just another anchor date.

## B. Counts with a cutoff

`Check\HourlyOrderCounts` (`core/src/Check/HourlyOrderCounts.php`):
- `byPlacedHour` and `byCompletedHour` gain an optional `?DateTimeImmutable $completedThrough`. An order counts only if its `completed_at` (with its offset) is ≤ that instant. Voided orders stay excluded, as now. `null` means every order, today's behaviour.
- Pest:
  - a cutoff mid-day keeps only the orders completed by then;
  - an order placed before the cutoff but completed after is excluded, under both rules;
  - `null` is unchanged.

## C. The loader

`data-pipeline/genie/source.py` (`build_genie_source`, `:173-212`) and `pipeline.py` (`load_genie`, `:62-86`):
- **The parameter:** `completed_through: pendulum.DateTime | None`. `None` means now, in UTC, taken once per run (as `ingested_at` is). Orders with `completed_at` after it aren't yielded. Outlets are always loaded in full.
- **`ingestion/run.py:57-58`** passes nothing, so a Sync or a runner run uses the load's own now.
- **Merge** (on `pos_order_id`) makes the next load add the newly completed orders. Rows already loaded are rewritten unchanged.
- **pytest** (`tests/test_genie_source.py`):
  - a cutoff mid-day loads only the orders completed by then;
  - a second load with a later cutoff adds exactly the orders in between, with no duplicates;
  - the default takes now (patch the clock as the existing tests patch `ingested_at`).

## D. The CDP

- **`DemoTenantSeeder`** (`apps/cdp/database/seeders/DemoTenantSeeder.php:63-79`):
  - `seedTenant($directory, $tenantId, ?DateTimeImmutable $completedThrough = null)`, where `null` means now;
  - inserts only the orders completed by then, with their lines and payments;
  - Members are all inserted, as now: they joined before the period.
  - Still refuses a Tenant with orders (`:188`), but its message now names `demo-tenant:catch-up`.
- **`demo-tenant:catch-up {name}`** (new, `App\DemoTenants\CatchUpDemoTenant`, beside `ResetDemoTenant`):
  - reads the entry and the directory through `RegistryEntry::open()`;
  - takes `T0` = the Tenant's latest `completed_at` in `pos_orders`. With none, it refuses and names the seeder.
  - bulk-inserts the orders with `T0 < completed_at ≤ now`, with their lines and payments, the same way the seeder does (shared code, not a copy), `updated_at = now()`;
  - then runs `rhythms:rebuild --tenant=`, as the seeder does;
  - prints how many it added and the new latest `completed_at`;
  - running it twice adds nothing the second time;
  - refuses in production, and below 9001.
  - **Pick the minimal shared code:** extract the seeder's order-insert into a method both call.
- **`demo-tenant:check`** (`app/DemoTenants/CheckDemoTenant.php`):
  - `pos_orders`: expected = `byCompletedHour($r, false, null, $T)`, where `$T` = the Tenant's latest `completed_at` in `pos_orders`.
  - Ordering Habits is unchanged: as of the last build's as-of date, which is yesterday at the latest, so the cutoff doesn't matter there.
- **Feature tests:**
  - seed with a cutoff mid-day on the fixture's last day;
  - catch up with a later clock (`Carbon::setTestNow` or a parameter) and get exactly the orders in between;
  - catch up twice and add nothing;
  - the check passes after each.

## E. The Dashboard

`app/Console/Commands/CheckDemoTenant.php`:
- **The cutoff:** `$T` = the Tenant's latest `completed_at` across `core.fct_orders` and `core.fct_speed_orders`. Both have `completed_at` (naive local time, `business_timezone()`) and `tenant_id`.
  - Read them through the app's existing core models (`App\Models\Core\FctOrder`, and a speed counterpart if one exists; if not, a query on the same warehouse connection), on the read-only connection.
  - Expected = `byPlacedHour($r, $T at +08:00)`.
- **No Demo rows in core:** fail as an empty mart does now.
- **Feature test:** seed core rows and the hourly mart from a fixture cut mid-day, then the check passes. Add one more order to core only, then it fails. Use the existing stub helpers (`tests/Support/MartRebuild.php`); if `fct_speed_orders` has no stub helper, add the smallest one beside the others.

## F. `bin/demo-tenant up`

In `bin/demo-tenant`:
- **Behind:** the manifest's anchor is before `RESOLVED_ANCHOR` (today for the kopitiam).
  - `up` regenerates the files (`registry --generate-command`, which already has `--force`) **without a reset or a prompt of its own**: it's part of `up`'s listed writes.
  - Then it catches up as below.
  - The old reset-and-regenerate prompt goes. A reset stays available as `bin/demo-tenant reset`.
- **Doesn't match the entry** (Archetype, seed, days or a fixed anchor changed, `RegistryEntry::open()` refuses): stop, and tell the user to run `bin/demo-tenant reset <name>`, then `up`. The loaded data would no longer be a prefix of the files.
- **The CDP step:**
  - no orders for the Tenant: the seeder, as now (it loads up to now);
  - otherwise: `php artisan demo-tenant:catch-up $NAME`, replacing today's skip. It inserts every order with `T0 < completed_at ≤ now`. After a new day that is the rest of the last loaded day plus today so far, over any gap of days.
  - Then the CDP build, as now.
- **The Dashboard:**
  - the seeder and the raw schema's grants run as now (idempotent);
  - then the Sync;
  - then the batch build **only if** `core.batch_watermark` has no row for the Tenant, or its `closed_through_date` is before yesterday (read with `psql_query` as now).
  - Otherwise print "Batch build skipped: Tenant N is built through <date>".
- **The prompt** lists the batch build, and its "rebuilds every Tenant in `pool_1`" warning, only when it will run. A catch-up `up` lists the CDP catch-up and the Sync.
- **`--dry-run`** shows which branch each step takes.
- **The final message:** the Demo's orders run up to `<the latest completed_at loaded>`. Press Sync in the Dashboard, or run `up` again, to load the orders completed since.
- **README** (`tools/tenant-generator/README.md`, "Running a Demo"): today up to now, the Sync button, and `up` as catch-up.

## G. The period slides

- **Core Pest:** generate the same Archetype and seed with anchor D and with anchor D+1 (same `days`). For every outlet-day in both periods, the orders are byte-identical; D+1 adds exactly one new day. If an existing test already proves this, extend it rather than add another.
- **Both checks compare only inside the manifest's period:** the actual counts are filtered to `business_date` between the period's `from` and `to`. So a day that slid out of the files, but is still in the databases, never counts as a mismatch. The CDP's Ordering Habits also starts at `from`. A feature test in each app: a row dated before `from` doesn't fail the check.

## Out of scope

- Live flipping of voided orders (above).
- A scheduler.
- Changing the CDP's as-of rule.
- Running anything against the shared databases: the coordinator re-runs `up` with the user.

## Done when

- The core, CLI, pipeline pytest (the 5 HEAD failures excepted), CDP DemoTenants and Dashboard `DemoTenantTest` suites are green, with the new tests.
- `bin/demo-tenant up kopitiam --dry-run` shows the behind branch (regenerate, then catch up) and the first-load branch. Trigger the catch-up branch with stand-ins, as slice 5's verifier did.
- The verifier checks A–F against this map.

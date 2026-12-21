# tenant-generator

Generates a **Demo Tenant**: one mock Tenant's outlets, menu, customers, orders and expected daily totals, as files, from an
**Archetype** (a YAML file of business parameters). The same Archetype, seed, anchor date and generator version always
give byte-identical files. It touches no database; each app's `DemoTenantSeeder` loads the files through that
app's own ingestion path. The plan and the format are in
[docs/plans/tenant-generator/plan.md](../../docs/plans/tenant-generator/plan.md).

Two parts:
- `core/`: the Composer package `genie/tenant-generator-core`, framework-free. The format (writer, reader,
  verification), the Archetype loader, and generation. Apps that read a Demo Tenant require only this, through a
  path repository.
- this directory: a Laravel Zero CLI with its own `vendor/`, requiring `core/` through the path repository `./core`.

## Set up

```sh
cd tools/tenant-generator && composer install
cd core && composer install   # only to run the core's tests
```

## Generate

```sh
php tools/tenant-generator/tenant-generator generate --seed=42 --anchor=2026-11-30 --days=7
php tools/tenant-generator/tenant-generator generate --archetype=mamak --seed=42 --anchor=2026-11-30 --days=7
```

| Option | Default | |
|---|---|---|
| `--archetype` | `kopitiam` | A name in `core/resources/archetypes/`, or the path of a YAML file |
| `--seed` | `42` | The `random_seed` |
| `--anchor` | `yesterday` | The period's last business day: `YYYY-MM-DD`, or `today` or `yesterday`, resolved in the Archetype's time zone |
| `--days` | `7` | The period's length, ending on the anchor |
| `--out` | `<repo root>/.demo-tenants/<archetype>` | Git-ignored. A directory that is not empty is refused |
| `--force` | | Overwrite the Demo Tenant's files in a directory that is not empty |

It prints the manifest's summary: the period, row counts, the orders that carry a customer, and the collected totals.

The period must start on 2025-01-01 or later: customers join on or before 2024-12-31, so that none orders before
joining, and `generate` refuses an earlier start.

## Verify

```sh
php tools/tenant-generator/tenant-generator verify .demo-tenants/kopitiam
```

Exits 0 when valid. Otherwise exits 1 and lists every problem: a hash or row count that does not match the manifest,
a customer whose `customer_ref` or phone is used twice, an order that breaks an invariant, lies outside its outlet's
trading window for its `business_date` or names a customer who is unknown or had not yet joined, or an
`expected.json` that differs from the sums of `orders.jsonl`.

## The Registry

`demo-tenants.yaml` at the repo root names each Demo Tenant the apps seed, with what generates it and the Tenant ID
it is seeded as:

```yaml
kopitiam:
  archetype: kopitiam      # a bundled Archetype's name
  random_seed: 42
  anchor: today            # or yesterday, or a quoted date, "YYYY-MM-DD"
  days: 182
  tenant_id: 9001          # reserved: Demo Tenants use 9001 and up, each once
```

There are two: `kopitiam` (Kopi Lane, 9001) and `hungry-house` (Hungry House, 9003, modelled on the real Tenant 3). A new
entry also needs its `data-pipeline/tenants/<name with underscores>.toml` and its login in both realm files; the
pipeline's and the generator's tests fail without them.

Each entry is generated into `.demo-tenants/<name>/`. Every app's `DemoTenantSeeder` reads it through the core's
`Registry\Registry`: `Registry::find($startDirectory)` walks up to the directory holding `demo-tenants.yaml` (or
`Registry::fromFile($path)`), and `entry($name)` gives a `RegistryEntry` with the entry's fields, its absolute
`directory`, `hasFixedAnchor()`, `generateCommand()` (the line that generates it, from the repo root) and
`differencesFrom(Manifest)` (how a generated Demo Tenant differs from it: its parameters, and whether the bundled
Archetype changed since, by `archetype.sha256`; `open()`, which seeders and checks read through, compares only the
parameters, since the files agree with themselves). An unknown key, a missing key, a bad value
or a Tenant ID below 9001 or used twice fails with the key's path. The core keeps the anchor as written: only the CLI
resolves `today` and `yesterday` (`Registry::resolveAnchor($anchor, $now, $timezone)`, with the clock passed in), and
`registry <name>` prints the resolved date as `RESOLVED_ANCHOR`. `registry --names` prints every name, one a line, in the
file's order. `registry <name> --differences=<directory>` prints
`differencesFrom()` for the Demo Tenant generated there, one line each, nothing when it matches: `bin/demo-tenant`
asks it, so it compares nothing itself.

**A Demo runs through today.** With `anchor: today`, its files hold the whole of today. The Dashboard loads only the
orders that have "happened": its `genie` load takes those whose `completed_at` is at or before the load's clock (a
voided order arrives with its final status), and its Sync button loads the orders completed since the last load. Its
check counts the files' orders up to the latest `completed_at` the Dashboard holds, so it passes at any time of day.
The CDP has no such cutoff, since that would be app logic for mock data: its seeder loads whole days, today's in full,
even at midday. On a new day it extends the Tenant by the files' days after its latest loaded one (no new command:
`php artisan demo-tenant:seed <name>` seeds or extends). The CDP's check compares every order in the period.

## Running a Demo

`bin/demo-tenant`, from the repo root, runs a Registry entry end to end on this checkout's stack:

```sh
bin/demo-tenant up kopitiam [-y] [--dry-run] [--before-nightly]   # files, the CDP's days, the Dashboard up to now, then both checks
bin/demo-tenant up --all {-y|--dry-run} [--before-nightly]         # the same for every Demo the Registry names
bin/demo-tenant reset kopitiam [-y] [--dry-run]                    # data only
bin/demo-tenant check kopitiam                                     # only reads
bin/demo-tenant login kopitiam [-y] [--dry-run]                    # its Keycloak login, if a running Keycloak lacks it
```

Each takes `--stack dev` (the default: this checkout's `bin/dev` stack, below) or `--stack compose` (staging: "On
staging", below). `--before-nightly` makes `up` load nothing into the Dashboard: its Sync and the batch build of `pool_1`
are left to the runner's nightly, which loads the same orders (on dev, there is one only if `data-pipeline/.env` sets
`PIPELINE_NIGHTLY_AT`), and dev's check of the Dashboard is skipped; the question and the summary say so. The CDP's
build after seeding stays, since the CDP's check reads its marts.

`up --all` runs each Demo in a process of its own, in the Registry's order. One that fails doesn't stop the next; it ends
with a line per Demo, `ok` or `failed`, and exits 1 if any failed. It asks nothing, so it needs `-y` or `--dry-run`.

What `up` and `reset` need, and refuse to run without:
- **This checkout's `bin/dev`, running.** Its runner runs the Demo's builds. Another checkout's runner can't run the
  Demo's Tenant, and its batch build would run that checkout's dbt project. A runner started before
  `data-pipeline/tenants/<name>.toml` existed needs a restart: it reads the Tenants' files only when it starts.
- **Your own `apps/dashboard/.env` and `apps/cdp/.env`.** The script never writes one.
- **None of the Demo's runs queued or running:** a Sync or a reset of its Tenant, a batch build, or a CDP build.
- **For `reset`, both run queues migrated** with this checkout's `data-pipeline/runner/migrations/` (the reset's runs
  need `0003_reset_tenant`). Its runner applies them when it starts: restart `bin/dev` after pulling a new one.
- **For `up`, the Demo's login in Keycloak** (`demo-<name>@genie.test`, in an Organization of its Tenant). It is
  described in `infra/keycloak/realm-genie.json`, which Keycloak reads only when it first imports the realm.
  `bin/demo-tenant login <name>` adds what a running Keycloak lacks of it, and changes nothing that exists. On staging
  it also gives the Dashboard the same login ("On staging", below).

**`up`** generates the files when they're missing, and verifies them when they're not. **A new day extends the Demo;
it doesn't reset it.** Files that end before today (the entry's resolved anchor) are regenerated ending today, with
the same `days`, so the period slides. Each outlet-day's orders come from their own stream, so the days the old files
had are unchanged and only today's orders are new. The day that falls out stays in the databases, older than the
period, and the checks leave it out. Files generated for other parameters (Archetype, `random_seed`, `days` or a fixed anchor changed,
or the bundled Archetype's file edited since) are replaced by freshly generated ones when nothing of the Tenant is
loaded (no CDP orders, no `raw_cdp` POS Orders, no tables in `raw_<name>_genie`: what a `reset` leaves; the question
lists it as a write). When something is loaded they stop `up`: run `bin/demo-tenant reset <name>`, then `up`. Then, after one question listing every write:
1. it loads the CDP with the seeder: every Member and every order in the files when the Tenant has no orders, else
   the files' days after its latest loaded day (over any gap of days; none on the same day), today's in full either
   way; then a CDP build;
2. it seeds the Dashboard's Tenant and its local login (`password`);
3. it creates `raw_<name>_genie` with its grants to `dashboard_transform`;
4. it runs a Sync of the Tenant, which loads the orders completed by now. Then, **only when the Tenant's batch
   watermark is missing or before yesterday** (a first load, after a reset, or the first `up` of a day), a **batch
   build of `pool_1`, which rebuilds every Tenant in that warehouse**. Otherwise today stays in the speed layer;
5. it runs both apps' `demo-tenant:check`.

Press Sync in the Dashboard to load the orders completed since. Run `up` again on a new day to extend both apps.

Every run goes through the runner's queue (`python -m runner request … --wait`). So the Dashboard shows "Updated",
and the queue's one-running-build rule holds. A run that fails stops the command, except one that failed only at its
last step, `demo data` (another Demo Tenant's test, say): its data is built, so the runner exits 3 for it
(`EXIT_DEMO_DATA_FAILED`), and `up` and `reset` print a warning, go on and list it again at the end.

**`reset`** deletes the Demo's Members, orders and Segment memberships from the CDP (`php artisan demo-tenant:reset`),
then empties both warehouses through two runs of this checkout's runner, with no superuser deletes
([data-pipeline/README.md](../../data-pipeline/README.md), "The runner"):
1. `cdp reset_tenant` deletes the Tenant's `raw_cdp` rows as `cdp_raw_loader`, then builds the CDP, which drops it
   from every mart;
2. `dashboard reset_tenant` deletes its rows from every core, marts and staging table with a `tenant_id`, and its
   finished runs, as the transform; drops its raw datasets as the loader; and removes dlt's local folder for its
   pipeline.

Each step is safe to repeat, so a reset that stops part-way is finished by running `bin/demo-tenant reset` again. It
keeps the Keycloak login, the Tenant rows in both apps, the Dashboard's user, the CDP's Segments and the generated
files. `bin/demo-tenant up` brings it back.

`--dry-run` runs only the checks that read. It prints which branch each step takes (generate, extend or current files;
seed or extend the CDP; a batch build or not) and every other step and SQL statement, answering yes to every
question, then lists any check that would stop a real run. For each of a reset's runs it prints the statements the run
would run, from the runner's own `request --dry-run`, which only reads; a run that would refuse counts as such a check.

A checkout with `data-pipeline/tenants/<name>.toml` but no `.demo-tenants/<name>/` can't Sync that Tenant: its genie
load finds no files. `up` generates them before it requests anything.

### On staging

`bin/demo-tenant … --stack compose`, from the host's checkout, runs the same steps, branches and checks against the
Compose stack (`infra/docker/docker-compose.yml`), each in its container: `up` and `reset` build the Demo image first
(`docker compose build demo`, mostly cached; a dry run and `check` only read, so they use it as it is), then run the
generator and the CDP's commands in `demo` (the files are in its volume `demo_tenants`, which the runner reads), the
runs through `docker compose exec runner`, and every SQL read in `postgres` or `cdp-postgres` as that server's own
superuser, so the script reads no password on the host. It needs the stack up, `infra/docker/.env` and
`apps/cdp/.env.staging`, the runner loading the Tenant (`PIPELINE_TENANTS`), and the Demo login. `login` adds it to realm
genie, then, as staging's Dashboard signs in locally and its image can't run the seeder, makes the Dashboard's Tenant and
user through `php artisan demo-tenant:user`, with the password on standard input. `up` skips the Dashboard's seeder
(`login` did its part), the raw schema's grants (`warehouse.sql` makes them on each deploy) and the Dashboard's check
(the pipeline's data tests check it there), saying so. A timer runs `bin/demo-tenant
up --all -y --stack compose --before-nightly` at 02:00, before the 03:00 nightly. The host's setup, the timer
(`infra/staging/host/systemd/demo-tenant.{service,timer}`) and what to do when its run fails are in the runbook's
[Demo Tenants](../../infra/staging/README.md#demo-tenants).

## Archetypes, catalogues and areas

`php tenant-generator archetypes` shows every bundled Archetype side by side: its parameters, the orders a day
they give, and the shape of the day.

Seven are bundled. Five are one per `restaurant_type`, each named after its type: `kopitiam` (the default), `cafe`,
`bubble-tea`, `family-restaurant` (5 Outlets) and `mamak` (open 24 hours from 06:00). `kopitiam-chain` is a large
variant, named after its type and a suffix: Thong Kee Kopitiam, 25 kopitiam Outlets, about 10,000 orders a day, 40,000 customers. Their
brands are fictional. `hungry-house` is named after the suite's demo company: 78 Outlets listed by name, about 10,000
orders a day, 40,000 customers. Its stores, its catalogue (61 items at Hungry House's
prices) and its measured fields come from HH's EIOS data in `raw_hh_eios`, written by
`data-pipeline/scripts/hh_eios_archetype.py`; rerun the script rather than edit either file. Every bundled Archetype runs through the core's tests (`BundledArchetypesTest`, four weeks each),
which is why the Registry names only bundled ones.

Trading hours may run past midnight: a `closes` earlier than or equal to `opens` is the next day (equal: open 24
hours), and so is a peak `at` earlier than `opens`. An order's `business_date` is the trading day, the date its
hours began, so a mamak order at 01:30 on 25 November carries `business_date` 2026-11-24.

Customers: `customers.count` customers across the Tenant's Outlets (`customers.jsonl`: a Faker `ms_MY` name, a
unique Malaysian mobile in E.164 form, a unique `safeEmail` at example.com, .org or .net, a `date_of_birth` from
1960-01-01 to 2008-12-31, and `joined_on` between the first Outlet's opening and 2024-12-31), and
`customers.order_share` of completed orders carry a `customer_ref`; the rest, and every voided order, are Walk-ins
(`null`). A delivery platform's order never names a customer, so `order_share` is of the other orders (`archetypes`
shows the share of all). Who orders follows a weight that falls by a factor e every 30% of a shuffle of the customers
(`Customers::DECAY`), so a few regulars order often: the top tenth place about 30% of the customer orders. A customer
orders at most once per outlet-day (a repeat is redrawn up to 5 times, then left a Walk-in), and the busiest orders
about 3 to 4 times a week at one Outlet.

All in `core/resources/`:
- `archetypes/{name}.yaml`: the plan's "Archetype" section. Unknown keys and bad values fail with the key's path.
  `business.restaurant_type` is one of `kopitiam`, `cafe`, `bubble_tea`, `family_restaurant`, `mamak`.
  `business.outlets` is a count, placed in the areas below, or a list of stores, each with all of `code`, `name`,
  `store_type`, `city`, `state`, `postcode` (five digits, quoted) and `volume`. A listed store's `outlet_ref` is its
  place in the list, so add new ones at the end; its name is used as written, with no brand in front, and no two may give
  the same outlet ID or have the same `code`. At most 999. `volume` is its orders against the mean store's: the list's must average 1 (within 0.01), so
  `monthly_revenue_per_outlet` stays the mean. `store_type` is a record only: no generated file carries it.
  `business.order_type_mix` shares orders between `dine_in`, `takeaway` and `delivery`. `business.channel_mix` is one mix
  for all of them, or one for each order type the Archetype has. Its channels are `pos`, `mini_program`, `app`, `qr` and
  `kiosk`, and under `delivery` also the platforms `grabfood`, `shopeefood` and `foodpanda`. `business.payment_mix`
  (`card`, `ewallet`, `cash`) takes the same two forms.
- `catalogues/{name}.yaml`: menu items per category, `{name, price_min, price_max}` in major units, multiples of
  10 sen. Each category must hold at least as many items as an Archetype asks for; the bundled ones hold at least
  1.5 times as many, so the menu varies with the seed.
- `areas/klang-valley.yaml`: where Outlets stand (name, 3-letter code, city, state, postcode). Each Outlet takes a
  different area, so the list caps an Archetype's `outlets` when that is a count.

## Test

```sh
cd tools/tenant-generator/core && vendor/bin/pest   # format, generation, distributions, determinism, every Archetype
cd tools/tenant-generator && vendor/bin/pest        # the commands
```

`core/tests/snapshots/<archetype>-42-2026-11-30-7.manifest.json` pins the whole of a Demo Tenant of each bundled
Archetype through its file hashes, plus `kopitiam-pos-only-…`, the kopitiam with `channel_mix: { pos: 1.0 }`, which
pins that a pos-only mix leaves the files as they were before channels were drawn. A change that alters generated output on purpose (the generator, the Archetype, the catalogue, the
areas, or the Faker version) fails it: regenerate the snapshot, review the diff, and bump `Generator::VERSION` when
existing Demo Tenants change. It is 0.2.0 since every draw moved to Faker.

```sh
php tools/tenant-generator/tenant-generator generate --seed=42 --anchor=2026-11-30 --days=7 --out=/tmp/snapshot --force
cp /tmp/snapshot/manifest.json tools/tenant-generator/core/tests/snapshots/kopitiam-42-2026-11-30-7.manifest.json
```

## Rules the core keeps

- No clock and no randomness of its own: every draw is Faker's (`ms_MY`), from a stream keyed by
  `(random_seed, key)` (`menu`, `outlet:{ref}`, `customer:{ref}`, `customers`, `orders:{outlet_ref}:{date}`,
  `customers:{outlet_ref}:{date}`, `channels:{outlet_ref}:{date}`), so adding a day or an Outlet changes no other
  stream, and which orders carry a customer, or which channel each came through, changes no other field of an order,
  with one exception: a delivery platform's order carries no customer. So a day's orders get their channels (drawn for
  the order type each already has) before their customers. A Pest `arch()` test guards the one source of randomness. An
  order type with one channel above 0 draws nothing, so pos-only Archetypes' files are byte for byte what they were
  before channels were drawn.
- One stream at a time: Faker seeds PHP's global Mersenne Twister, so `RandomStreams::stream()` reseeds the one Faker
  from `sha256("{random_seed}|{key}")`, and each stream is drawn to its end before the next is seeded. Nothing may
  interleave two streams.
- Faker is pinned to `~1.24.1` in `core/composer.json`: a Faker release can change which values a seed gives, so
  moving it changes every Demo Tenant (regenerate the snapshot and bump `Generator::VERSION`).
- Hand-written, because Faker has no data or call for them: the brands, the menu catalogues and areas, and the
  weighted pick for mixes (`Draw::weighted`).
- Integer money only, in minor units.
- Orders are written one outlet-day at a time: 20 outlets × 365 days (about a million orders) runs in flat memory.

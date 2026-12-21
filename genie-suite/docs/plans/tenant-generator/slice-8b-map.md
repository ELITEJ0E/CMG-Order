# Slice 8b map: named outlets, Hungry House's 78 stores

Plan: [plan.md](plan.md), "Hungry House Demo (slices 8a–8g)", row 8b and "Answered". Read also
[hh-eios-map.md](hh-eios-map.md) ("Stores") and [notes-slice-8a.md](notes-slice-8a.md). Branch `feature/hungry-house-demo`,
main checkout. Notes go in `notes-slice-8b.md` beside this file. 8b lands before 8c and 8d ([slice-8cd-map.md](slice-8cd-map.md)).

Line numbers are HEAD `6b6f5a7e`. `core/` is `tools/tenant-generator/core/`, `dbt/` is `data-pipeline/dbt/dashboard/`.
"Queried": read from dev's warehouse on 2026-12-16, read-only. "Tried": run on a scratch copy of `core/` with a rough
version of this slice, outside the repo. "Inferred": neither read nor run.

## Goal

An Archetype's `outlets` is a count, as today, or a list of named Outlets. `hungry-house.yaml` lists HH's 78 stores (name,
city, type), at about 10,000 orders a day in all. Every other bundled Archetype's files stay byte-identical.

**Small:** six source files in the core, the extractor, tests and one snapshot. The Demo format, both apps' code and dbt don't
change. Not in this slice: `delivery` and the channels (8c, 8d), the Registry entry (8e), regions (decision B).

## 1. What reads outlets in the generator

| Where | What it does today | Change |
|---|---|---|
| `core/src/Archetype/Archetype.php:125` | `$business->int('outlets', 1, $areas->count())`: a count, at most 26 | take the list form too |
| `Archetype.php:47`, `:206`, `:263` | `private readonly int $outlets`, `outlets(): int` | keep as the count; add `namedOutlets()` |
| `Archetype.php:18`, `:65`, `:124`, `:369` | `AREAS = 'klang-valley'`, `areas(): Areas` | none; a named list ignores the areas (reword :17's comment) |
| `core/src/Archetype/Areas.php:39–50` | an area's keys; `code` is three capitals, unique | none: the pattern is the areas file's only, so a store's `code` may be `140001` |
| `core/src/Archetype/Node.php:53` `listOfMaps`, `:106` `int`, `:186` `required` | strict readers. No optional keys, and no way to ask a key's shape | add `isList(string $key): bool` |
| `core/src/Generation/Outlets.php:22–62` | per Outlet, from stream `outlet:{ref}`: area pick (:31), `opened_on` (:34), `line1` (:35), `phone` (:36). Name is `"{brand} {area}"` (:41), ref is `ot-%03d` (:28) | a named Outlet skips the area pick |
| `core/src/Generation/Generator.php:34–40` | generates them, refuses a period that starts before one opened, passes the earliest `opened_on` to `Customers::generate` | none |
| `Generator.php:56–62` | per outlet-day streams `orders:`, `customers:` and `channels:{ref}:{date}` | pass the Outlet's volume to `DayOrders` |
| `core/src/Generation/DayOrders.php:36`, `:41`, `:49–52` | one `ordersPerDay` for every Outlet; each day's count is uniform within ±10% | `mean()` and `generate()` take a volume |
| `core/src/Generation/Customers.php:53`, `:98` | customers join from the earliest opening; at most one order a customer per outlet-day | none |
| `core/src/Format/Schema.php:27`, `:29` | `OUTLET` and `ADDRESS`, the exact keys | **none: no `store_type` in the file** (section 2) |
| `core/src/Format/Verification.php:103–129` | keys, `outlet_ref` unique, hours, timezone, currency. Doesn't look at `code`, `name`, the address values or `opened_on` | none |
| `Verification.php:274–276` | orders must be in `(outlet_ref, placed_at)` order by `strcmp` | none, because refs stay `ot-001`…`ot-078` in list order |
| `core/src/Format/ExpectedTotals.php:23–30` | one row per Outlet and day | none |
| `core/src/Format/GenieIds.php:21` `outletId(string $name)` | an Outlet's ID in both apps, from its **name**. Refuses non-ASCII | none; the list is checked with it on load |
| `core/src/Check/HourlyOrderCounts.php:96–98` | the same ID, for both `demo-tenant:check`s | none |
| `app/Commands/ArchetypesCommand.php:54–57` | `outlets()` as a number; revenue and orders per Outlet | none: the figures are the mean |
| `core/src/Registry/RegistryEntry.php:76–90` `differencesFrom` | compares the Archetype file's sha256 | none, **if the stores are in the Archetype file** |

**Keep the list inside `hungry-house.yaml`.** `differencesFrom` hashes only the Archetype file (`Archetype.php:201`), not the
catalogue or the areas it names. Stores in a file of their own could change without `bin/demo-tenant up` noticing.

### The list form

```yaml
  outlets:                             # mst_store; volume by hand: a store's orders against the mean store's
    - { code: "140001", name: Suria KLCC, store_type: Premium Flagship, city: Kuala Lumpur, state: Kuala Lumpur, postcode: "50088", volume: 1.39 }
```

- **All seven keys are required**, as every key the loader reads is. `code`, `name`, `store_type`, `city`, `state`: non-empty
  strings. `postcode`: five digits, quoted. `volume`: a number above 0.
- **No `ref`** (the plan's row has one): the ref is the place in the list, as in the count form. EIOS's store code goes in `code`,
  which is where Tenant 3 has it (`stg_eios_hh_outlets.sql:7`). Consequence: append new stores at the end.
- **No `opened_on`** (the plan's row has one): it is drawn from `outlet:{ref}`, as in the count form. EIOS has no opening dates:
  `mst_store.created_at` is the mock's load on 2026-08-10, after the Demo's period starts (queried), and Tenant 3's 2020-01-01
  is a placeholder (`int_outlet_display_aliases.sql:31`).
- **`volume`** multiplies `monthly_revenue_per_outlet`. The list's volumes must average 1 (within 0.01), so that figure stays
  the mean and the total is known; fail otherwise, as a mix that misses 1 does. Don't normalise in the core: then one store's
  volume changes no other store's orders.
- **Refused, with the key's path:** an empty list, a name `GenieIds::outletId` refuses, two names or two codes the same (names
  compared by outlet ID). Today a clash only fails later, in each reader (`genie/source.py:150`, the CDP's seeder `:456`).
- No cap of 26: that is the areas list's.

### Signatures

```php
// core/src/Archetype/NamedOutlet.php (new), beside Area.php
final readonly class NamedOutlet {
    public function __construct(
        public string $code, public string $name, public string $storeType, public string $city,
        public string $state, public string $postcode, public float $volume,
    ) {}
}

Node::isList(string $key): bool
Archetype::outlets(): int                                  // unchanged: the count in either form
Archetype::namedOutlets(): array                           // list<NamedOutlet>; [] for the count form
Outlets::generate(Archetype, RandomStreams): array         // unchanged
Outlets::volume(Archetype $archetype, int $index): float   // 1.0 for the count form
DayOrders::mean(string $date, float $volume = 1.0): float
DayOrders::generate(string $outletRef, \DateTimeZone $timezone, string $date, Faker $faker, float $volume = 1.0): array
```

**Why the others stay byte-identical:** the count form makes the same draws in the same order, and a volume of 1.0 leaves the
mean the same float. Tried: every snapshot but hungry-house's passed unchanged. `Generator::VERSION` (`Generator.php:21`)
stays 0.2.0: no registered Demo's files change.

**The name has no brand prefix:** `Suria KLCC`, not `Hungry House Suria KLCC`. Tenant 3's is `Suria KLCC` (queried), and the
user wants the Demo's charts to read as Tenant 3's do.

## 2. What reads the outlets file

| Reader | Fields it uses |
|---|---|
| CDP `apps/cdp/database/seeders/DemoTenantSeeder.php:450–460` | `outlet_ref` and `name`, to make the outlet ID. Nothing else |
| Dashboard `DemoTenantSeeder.php:58` | none: only the Archetype's brand name |
| Both `demo-tenant:check`s | `outlet_ref` and `name`, through `HourlyOrderCounts` |
| Pipeline `data-pipeline/genie/source.py:70–86` `outlet_document` | `name`, `code`, `address` (`line1`, `city`, `state`, `postcode`, `country`), `phone`, `timezone`, `opened_on`. Ignores `trading_hours` and any key it doesn't know |
| dbt `stg_genie_outlets.sql` → `int_outlets_canonical.sql` → `core.dim_outlets` | the same; `source_region_id` is null (:19) |

| | Tenant 3 (EIOS) | The Demo after 8b | On a screen today? |
|---|---|---|---|
| Store name | `mst_store.store_name` | `name`, the same text | **Dashboard: yes.** The CDP shows the ID, `SURIA-KLCC`: it has no outlet names for any Tenant (`OrderNames.php:18`) |
| City, state | `outlet_city`, `outlet_state` in `dim_outlets` | the same columns, the same text | **No**, for either: nothing in `apps/dashboard` outside tests and the schema dump reads them |
| Store type | stops at `stg_eios_hh_transaction_stores.sql:8`; not in `dim_outlets` | stays in the Archetype | **No**, for either. It would need a format key, the genie payload, the outlet staging contract, `dim_outlets` and a screen |
| Region | `seed_eios_hh_outlets.csv`, joined by store name (`int_outlet_display_aliases.sql:26–37`): Central 45, South 12, East Malaysia 10, North 8, East Coast 3 | **null** | **Yes, and the Demo lacks it:** "Unassigned" (`OutletDirectory.php:20`, `:45`) or "Other" (`outlet-regions.ts`) |

So city and state already flow to the warehouse with no format change, and store type has nowhere to go even for Tenant 3.

**Region is the visible gap.** The outlet filter, same-store growth, sales per outlet and the mix pages group by region. With 78
stores the Demo would show one group where Tenant 3 shows five. The fix is dbt only: a third branch in
`int_outlet_display_aliases.sql` joining the same seed to `stg_genie_outlets` by name. It works only because the names match
Tenant 3's. Do it in 8d, before the first load (decision B).

## 3. The extractor

`data-pipeline/eios_hh/archetype.py` (pure) and `scripts/hh_eios_archetype.py` (reads, writes).

- **Query** (beside `MENU_SQL`, script line 53): `select store_code, store_name, store_type, city, state from
  raw_hh_eios.mst_store where is_active order by store_code`. Queried: 78 rows, all active, names and codes unique and ASCII.
- **Postcodes** aren't in `mst_store`. Read them, by store name, from `dbt/seeds/seed_eios_hh_outlets.csv` (all 78 present, all
  five digits). A store with no postcode there is an error.
- **`Standalone Restauran`** is EIOS's spelling, cut at 20 characters (8 stores). Write `Standalone Restaurant`.
- **Pure logic:** `StoreRow` (frozen dataclass) and `build_outlets(rows, postcodes) -> list[Outlet]`, sorted by `store_code`.
  An unknown `store_type` is an error, as an unmapped channel is (`mapped`, line 197). Pass the outlets to `render_archetype`
  (line 294), which writes one aligned flow map a store. Use `_scalar` (line 362) for names; always quote `code` and `postcode`.
- **Constants (lines 46–50):** remove `OUTLETS = 8`; `ORDERS_A_DAY_PER_OUTLET = 128`; add `CUSTOMERS = 40_000`.
- **Comments:** `brand_name`, `outlets`, `monthly_revenue_per_outlet` and the customers are answered: drop "provisional" from
  them in the header (lines 307–308) and on their lines. The mixes stay provisional until 8c.

### Volume: the arithmetic

10,000 completed orders ÷ 78 stores = 128.2 a store a day.

    monthly_revenue_per_outlet = 128 × RM 82.13 × 365 / 12 = RM 319,759 → 320000
    check: 320,000 × 12 / 365 / 82.13 = 128.1 a store × 78 = 9,992 completed a day, 10,092 with the 1% voided

Tried, 28 days, seed 42: 9,989 completed a day, mean ticket RM 82.13. `average_ticket` doesn't change, in 8c either (its map keeps one
ticket for every channel).

### Should stores differ by type?

**Yes. The generator can't do it today** (`DayOrders.php:36`: one figure for every Outlet). Without it each store's average over
a month lands within a few percent of every other's, so every outlet ranking is flat: `kopitiam-chain`'s 25 Outlets average
394 to 408 orders a day over 28 days (tried). EIOS has no signal to copy: each type's stores sold 1,159 to 1,178 orders each over the
months before September 2026 (queried).

**Recommended, the simplest that looks real:** one `volume` a store in the YAML, written by the extractor from a by-hand table
of types and a small fixed spread, so stores of one type differ too. In the core it is one multiplication.

| Type | Stores | Factor | Type | Stores | Factor |
|---|---|---|---|---|---|
| Premium Flagship | 5 | 1.6 | Standalone Restaurant | 8 | 0.9 |
| Airport Terminal | 2 | 1.5 | Shoplot | 7 | 0.8 |
| Drive-Thru | 10 | 1.3 | Food Court Kiosk | 8 | 0.7 |
| Transit Hub | 3 | 1.2 | Campus Outlet | 2 | 0.7 |
| Mall Inline | 26 | 1.0 | Office Tower | 1 | 0.6 |
| Tourist / Resort | 5 | 1.0 | Cloud Kitchen | 1 | 0.6 |

- Spread: ±15%, from `sha256(store_code)`, so a rerun writes the same bytes:
  `1 + (int(sha256(code).hexdigest()[:8], 16) % 31 - 15) / 100`.
- Then divide by the mean of all 78 and round to 2 decimals, so they average 1.00.
- Tried: stores run from 73 (Cloud Kitchen) to 224 orders a day (a Premium Flagship).

**Known limits, for the notes:** every store keeps the same hours, day shape and mixes, so a food court kiosk opens at 08:00 and
the Cloud Kitchen has dine-in orders.

## 4. Customers

About 3,000 customer orders a day now (9,992 × 0.30), and about 1,990 after 8c, when platform orders (33.7% of food
orders) stop carrying a customer.

| `count` | Orders a customer in 4 weeks: now | After 8c | Tried, 28 days |
|---|---|---|---|
| 500 (EIOS) | 167 | 111 | the busiest orders 533 times, 19 a day |
| 26,000 (8c/8d map, decision B) | 3.2 | 2.1 | not tried |
| **40,000** (`kopitiam-chain`) | 2.1 | **1.4** | the busiest 18; 98% have ordered within 182 days |
| 60,000 | 1.4 | 0.9 | the busiest 13; 95% within 182 days |

**Recommended: 40,000.** At RM 82 a burger chain is visited less often than a kopitiam at RM 42, so 1.4 orders in four weeks after
8c reads better than 2.1, and it is about 513 customers a store. It is also a size already loaded on dev. The 8c/8d map suggests
26,000, to match `kopitiam-chain`'s rhythm after platforms leave. Set it once, here. `order_share` stays 0.30.

Comment in the file: by hand, EIOS's 500 is mock. Keep the measured 500 in the script's summary only.

## 5. The tests at this size

**How `kopitiam-chain` was bundled.** Line 30 of [warehouse-indexes/notes.md](../warehouse-indexes/notes.md) gives three failing tests,
5 s → 22 s, and 2 GB. Commit 58e455ad bundled it by:
- adding its name to the tests that pin the list of Archetypes: `ArchetypeTest`, `GenieIdsTest`, `ArchetypesCommandTest`;
- setting `memory_limit` 256M in `core/phpunit.xml`, raised to 512M in 7h (4bafedb7);
- accepting the time. `BundledArchetypesTest` already streamed the orders and ran each Archetype once (`:13`, `:19–20`).

The 2 GB doesn't reproduce: the suite peaks at 206 MB with `kopitiam-chain` in it. Where that figure came from isn't recorded.

| Core suite (tried) | Time | Peak memory (limit 512M) |
|---|---|---|
| Today | 20 s | 206 MB |
| 78 stores, 40,000 customers | 36 s | 231 MB |
| 78 stores, 60,000 customers | 38 s | 254 MB |

**Recommended: the same as `kopitiam-chain`.** Keep hungry-house in `BundledArchetypesTest` with no exception, no shorter period and
no new memory limit. It is the Archetype staging will run, so it needs the four-week checks most. All 12 of its cases passed as
written; the per-outlet-day one (`:76–84`) holds because volumes average 1. The snapshot test (7 days) takes about 4 s.

**For 8e:** 182 days is 1.84 million orders: 40 s to generate, 25 s to verify, 118 MiB of PHP memory, and **1.47 GB of files**
(tried, 60,000 customers; 40,000 gives the same size). Check staging's disk for it, beside the CDP seed and the first build.

## 6. Tests

| File | Add or change |
|---|---|
| `core/tests/ArchetypeTest.php` | loads a list (count, fields, order). Refusals beside `:54`, which stays: empty list, unknown key, missing `volume`, volume 0, volumes that don't average 1, two names with one outlet ID, two equal codes, a non-ASCII name, a postcode of four digits |
| `core/tests/NamedOutletsTest.php` (new), on an edited kopitiam with 3 named Outlets | `outlets.jsonl` has the names, codes, cities and states in list order, refs `ot-001`…; it verifies; a volume of 2 gives about twice a volume of 1; changing two stores' volumes leaves the third's orders byte-identical |
| `core/tests/GenieIdsTest.php:60` | every named Outlet of a bundled Archetype has an ID, unique in its Archetype |
| `core/tests/SnapshotTest.php:18` | no change to the test; **regenerate only** `hungry-house-42-2026-11-30-7.manifest.json` |
| `core/tests/BundledArchetypesTest.php` | no change |
| `apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php:248–259` | "every outlet the bundled Archetypes can name" builds brand × area: add the named Outlets |
| `data-pipeline/tests/test_eios_hh_archetype.py` | `:150` (128 a day, 320000), `:176–196` (the list, 40,000, which lines are still provisional), `:199` (store order doesn't matter). New: `Restauran` corrected, unknown type refused, missing postcode refused, volumes average 1.00, the same volumes on a second run |

Docs: `tools/tenant-generator/README.md` (`:182–188` the bundled list, `:209–210` the areas cap, the list form) and the Archetype section of
`plan.md`.

## 7. Checks before handing back

Bound every command's output.

1. `cd data-pipeline && uv run pytest tests/test_eios_hh_archetype.py -q | tail -n 20`.
2. `uv run python scripts/hh_eios_archetype.py` twice: the second run changes nothing, and `catalogues/hungry-house.yaml` has no diff.
3. Regenerate the snapshot (README, "Test", with `--archetype=hungry-house`). `git status --short core/tests/snapshots` lists that file only.
4. `cd tools/tenant-generator/core && vendor/bin/pest | tail -n 25`, then `cd .. && vendor/bin/pest | tail -n 15`.
5. `php tenant-generator archetypes | head -n 40`: hungry-house shows 78 Outlets and about 129 orders each (voided included).
6. The CDP's `DemoTenantSeederTest`: it uses the CDP's test database, so tell the user first in the main checkout.

Don't commit; the coordinator reviews and commits.

## 8. Size

One slice, about an hour; no split. The rough version needed about 90 lines in the core. If it runs over, cut at the language
line: the core with its tests first, then the extractor, the YAML and the snapshot.

## 9. Open decisions

**For the user: one, and the build doesn't wait for it.**

**A. Store volumes**
- **Decision:** whether Hungry House's stores sell different amounts.
- **Options:** (a) by store type, with a small spread: flagships about 1.6 times the average, kiosks about 0.7; (b) all the same.
- **Recommendation:** (a): with (b), every outlet ranking is flat.
- **If you don't answer:** (a); the factors are one table in the extractor.
- **Details:** section 3, "Should stores differ by type?".

**For the coordinator, each with its default:**

| | Decision | Default |
|---|---|---|
| B | Regions: the Demo has none, Tenant 3 has five | **decided: 8d adds the dbt branch** |
| C | `customers.count` | **decided: 40,000** |
| D | `ref` and `opened_on`, which the plan's row lists | leave both out (section 1) |
| E | `store_type`: no file or screen carries it | keep it in the Archetype, as the goal asks and as the record of where `volume` comes from; don't add it to the format |
| F | The brand in store names | no prefix, as Tenant 3's |

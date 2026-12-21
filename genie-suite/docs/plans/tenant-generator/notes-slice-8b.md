# Slice 8b notes: named outlets, Hungry House's 78 stores

Map: [slice-8b-map.md](slice-8b-map.md). **State: built, uncommitted** (2026-12-16, on `361445f4`). Test output:
[notes-slice-8b-output.txt](notes-slice-8b-output.txt). `core/` is `tools/tenant-generator/core/`.

## Results

- **Other Archetypes byte-identical:** 72 of 72 files match the baseline. With the core changed and the YAML not yet, all 84 did,
  hungry-house's included. `Generator::VERSION` stays 0.2.0.
- **Suites:** core 268 passed (39 s, 209 MB resident, limit 512M), CLI 23 passed, the extractor's pytest file 29 passed.
- **Extractor:** run twice, the second changed nothing; the catalogue has no diff. Only hungry-house's snapshot was regenerated.

hungry-house, seed 42, anchor 2026-11-30:

| | 7 days | 28 days |
|---|---|---|
| Completed orders a day, all stores (with voided) | 9,961 (10,066) | 9,993 (10,093) |
| Mean store, completed a day | 127.7 | 128.1 |
| Highest: The Gardens Mall, volume 1.70 | 226.9 | 224.2 |
| Lowest: Kitchen Hub Cheras, volume 0.57 | 76.9 | 72.7 |
| Mean ticket | RM 81.93 | RM 82.16 |
| Customers with orders, of 40,000 | 13,960 | 27,779 |
| Orders per such customer: mean, busiest | 1.49, 7 | 3.02, 18 |
| Completed orders with a customer | 29.8% | 29.9% |
| Time; PHP peak memory; files | 3.9 s; 89 MiB; 61 MB | 7.9 s; 91 MiB; 232 MB |

Each store's 28-day orders are within 4% of its volume × 128.1, at seeds 42 and 7.

**Not done:** the map's change to the CDP's `DemoTenantSeederTest.php:248` (the named Outlets beside brand × area), and that test's
run: the coordinator kept the apps out of this slice. Until it is added, that test doesn't cover the 78 names against `Str::slug`.
ruff isn't installed in data-pipeline's environment, so the Python wasn't linted.

**Known limits, from the map:** every store keeps the same hours, day shape and mixes, so a food court kiosk opens at 08:00 and the
Cloud Kitchen has dine-in orders.

## Baseline: the files before this slice

Generated with the unmodified generator (`git rev-parse HEAD:tools/tenant-generator` = `f5241c30`, nothing uncommitted under `tools/`).

- Folder: `/private/tmp/claude-502/s/451156139277/scratchpad/slice-8b-before/`. `generate.sh` is the script,
  `before/SHA256SUMS` the 84 hashes (7 Archetypes × 2 runs × 6 files); each run's `manifest.json` and `expected.json` are kept.
- Runs: every bundled Archetype at `--seed=42 --anchor=2026-11-30 --days=7` (the snapshots' run) and at
  `--seed=7 --anchor=2026-12-10 --days=28`. 16 s in all.
- The six Archetypes that have a snapshot (all but `kopitiam-chain`) match it.

```sh
B=/private/tmp/claude-502/s/451156139277/scratchpad/slice-8b-before
$B/generate.sh $B/before                                  # done, before any edit
$B/generate.sh $B/after                                   # after the build
diff <(grep -v hungry-house $B/before/SHA256SUMS) <(grep -v hungry-house $B/after/SHA256SUMS) | head -n 20   # must print nothing
```

The folder is temporary, so the manifests' hashes are here too (a manifest holds the hash of every other file):

| Archetype | `manifest.json`, seed 42, 7 days | seed 7, 28 days |
|---|---|---|
| bubble-tea | `76772b0c47934b11` | `e6a3c822b42bab4f` |
| cafe | `c05fcf46bc73fe8a` | `a30e37a8c661bd8b` |
| family-restaurant | `fd928c9b9ce3b3d1` | `4ed11d608854ee1e` |
| kopitiam | `7aa5bc7ee8ff8148` | `8329e92cf5463bc1` |
| kopitiam-chain | `c683aec94c267d2b` | `ced056a92f69e337` |
| mamak | `bf0fb2c5d30022a5` | `d62af7e5c034db81` |

(First 16 digits of each sha256.)

## Problems with the map

1. **No source for a named store's `country`.** `outlets.jsonl`'s address needs it (`Outlets.php:49` takes `$area->country`),
   and neither the list's seven keys nor the map's `NamedOutlet` has one. Built as `NamedOutlet::COUNTRY = 'MY'`. The loader
   already accepts MYR only and the postcode is Malaysia's five digits, so an eighth key would hold one possible value.
2. **`kopitiam-chain` has no snapshot**, so "every snapshot but hungry-house's passed" doesn't cover it, and the README's
   "each bundled Archetype" (`:219`) is wrong. The baseline above covers it for this slice. A permanent snapshot is one
   manifest and one dataset row in `SnapshotTest` (its mix is pos only). Not planned, since the map says that test doesn't
   change: the coordinator's call.
3. **Section 7 has no before-and-after hash check**, only the snapshots (check 3). The commands above add it.
4. **The test "a volume of 2 gives about twice a volume of 1" can't load with 3 stores:** volumes must average 1, which leaves
   the third 0. Use 1.2, 0.6 and 1.2: the first has about twice the second's orders.
5. **"Append new stores at the end" isn't what the extractor does:** it sorts by `store_code`, so a new store with a lower code
   shifts every later ref, and any new store changes the mean the volumes are divided by. Harmless while EIOS's 78 are fixed;
   noted in `build_outlets`' docstring.
6. Small: the YAML's header also lists `customers.count` as measured (`archetype.py:306`), so it moved to "By hand".

Checked and right, read-only on dev: 78 stores, all active; codes, names and outlet IDs unique; every field ASCII, filled and
unpadded; the type counts; a five-digit postcode for each in the seed. With the factors and spread, the volumes run from 0.57 to 1.70 and
average 0.9995; Suria KLCC's is 1.39, as in the map's example. Before the build, the extractor's dry run gave the committed files exactly.

## Signatures

As the map's section 1, plus the constant:

```php
final readonly class NamedOutlet {          // core/src/Archetype/NamedOutlet.php, new
    public const COUNTRY = 'MY';
    public function __construct(public string $code, public string $name, public string $storeType, public string $city,
        public string $state, public string $postcode, public float $volume) {}
}
Node::isList(string $key): bool                             // fails as missing when the key isn't there
Archetype::outlets(): int                                   // unchanged: the count in either form
Archetype::namedOutlets(): array                            // list<NamedOutlet>; [] for the count form
Outlets::volume(Archetype $archetype, int $index): float    // index from 0; 1.0 for the count form
DayOrders::mean(string $date, float $volume = 1.0): float
DayOrders::generate(string $outletRef, \DateTimeZone $timezone, string $date, Faker $faker, float $volume = 1.0): array
```

```python
STORE_TYPES: dict[str, tuple[str, Decimal]]                 # EIOS's store_type -> the name written, its volume factor
@dataclass(frozen=True) class StoreRow: code, name, store_type, city, state
@dataclass(frozen=True) class Outlet: code, name, store_type, city, state, postcode, volume: Decimal
def build_outlets(rows: Iterable[StoreRow], postcodes: Mapping[str, str]) -> list[Outlet]
def render_archetype(menu: Menu, measures: Measures, outlets: Sequence[Outlet]) -> str
# script: STORES_SQL, read_stores(connection) -> list[StoreRow], read_postcodes() -> dict[str, str]
```

Volumes are computed in `Decimal`, rounded half up, so a rerun writes the same bytes.

## Order of the edits

1. **Core tests, failing first** (below).
2. `Node::isList`, `NamedOutlet`, then `Archetype`: the list branch in a private method of its own, the new constructor field, `namedOutlets()`
   and `AREAS`' comment (`:17`).
3. `Outlets::generate`: only the count form picks an area; both then draw `opened_on`, `line1` and `phone` in today's order.
   Add `Outlets::volume`.
4. `DayOrders::mean` and `generate` take the volume; `Generator`'s loop passes it. `Generator::VERSION` stays 0.2.0.
5. **Run `generate.sh` and the diff now**, before any YAML changes: `hungry-house` must match too at this point.
6. Extractor tests, failing first; then `archetype.py` and the script.
7. Run the script twice (the second changes nothing, and the catalogue has no diff); regenerate hungry-house's snapshot only.
8. The CDP test's named outlets; `tools/tenant-generator/README.md`; the Archetype section of `plan.md`.
9. `generate.sh` and the diff again, then the map's section 7.

Left alone: `delivery`, the channels and their mixes (8c), regions and dbt (8d), the Registry (8e).

Step 8's CDP test was left out (see Results).

## Tests written first

- **`core/tests/ArchetypeTest.php`:** loads a list (count, every field, order); the count form has no named outlets. Refusals,
  each with its path: an empty list; an unknown key; a missing `volume`; volume 0; volumes that don't average 1; two names
  with one outlet ID (`Suria KLCC`, `Suria  Klcc`); two equal codes; a name that isn't ASCII; a four-digit postcode; an unquoted one.
- **`core/tests/NamedOutletsTest.php`** (new), an edited kopitiam with 3 stores: names, codes, addresses and country in list order,
  refs `ot-001` to `ot-003`; it verifies; 1.2 gives about twice 0.6; changing two stores' volumes leaves the third's
  orders byte-identical.
- **`core/tests/GenieIdsTest.php`:** every bundled named Outlet has an ID, unique in its Archetype; hungry-house has 78.
- **`data-pipeline/tests/test_eios_hh_archetype.py`:** 128 a day gives 320000; `Restauran` corrected; an unknown type and a missing
  postcode refused; volumes average 1.00 within 0.01 and repeat; store order doesn't matter; the rendered list loads as YAML with
  `code` and `postcode` as strings; 40,000 customers; only the channel and order type mixes still say provisional.
- **The CDP's `DemoTenantSeederTest.php:248`:** the named Outlets beside brand × area. It runs on the CDP's test database, so the user is
  told first. **Not done** (see Results).

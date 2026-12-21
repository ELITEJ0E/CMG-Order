# Slice 8a map: the extractor and Hungry House's catalogue

Plan: [plan.md](plan.md), "Hungry House Demo (slices 8a–8g)", row 8a. What `raw_hh_eios` holds: [hh-eios-map.md](hh-eios-map.md)
(read it first: tables, columns, measured mixes). Branch `feature/hungry-house-demo`, main checkout. Notes go in
`notes-slice-8a.md` beside this file.

## Goal

A one-off, rerunnable script reads `raw_hh_eios` in dev's warehouse and writes two committed files the generator
bundles:

- `tools/tenant-generator/core/resources/catalogues/hungry-house.yaml`: HH's menu.
- `tools/tenant-generator/core/resources/archetypes/hungry-house.yaml`: HH's Archetype, its measured fields from the data,
  the rest set by hand (below).

No generator code changes. Named outlets (8b), `delivery` (8c), HH's own channels (8d) and the Registry entry (8e) are
later slices: don't start them.

## Where things go

| What | Path | Pattern to follow |
|---|---|---|
| Pure logic: rows in, catalogue and Archetype YAML text out | `data-pipeline/eios_hh/archetype.py` (new) | `eios_hh/standin.py`, `eios_hh/live_orders.py`: pure functions, tested without a database |
| The script: connect, query, call the logic, write the files | `data-pipeline/scripts/hh_eios_archetype.py` (new) | `scripts/hh_eios_standin.py` (its header docstring, argparse, `_warehouse_engine`, lines 84–90) |
| Tests | `data-pipeline/tests/test_eios_hh_archetype.py` (new) | `tests/test_hh_eios_standin.py` |
| The two YAML files | `tools/tenant-generator/core/resources/{catalogues,archetypes}/hungry-house.yaml` | `archetypes/family-restaurant.yaml`, `catalogues/malaysian-kopitiam.yaml` (comment header, one flow map per item, aligned) |
| Snapshot | `tools/tenant-generator/core/tests/snapshots/hungry-house-42-2026-11-30-7.manifest.json` and a test beside kopitiam's in `core/tests/SnapshotTest.php` (lines 9–13) | kopitiam's snapshot test |

**Warehouse access:** `ingestion.destination.warehouse_engine(tenant_warehouse("hh"))` (`ingestion/destination.py:54`,
`ingestion/tenant_config.py`): the HH Tenant's warehouse (`pool_1`, dev database `genie_analytics`) as its loader, read-only.
Run from `data-pipeline` with `uv run python scripts/hh_eios_archetype.py` (it writes the two files; `--dry-run` prints
them). The output YAML is written as text by the logic (templates), not `yaml.dump`, so it reads like the bundled files.

## The rules the files must pass (`tools/tenant-generator/core/src/Archetype`)

- **Catalogue** (`Catalogue.php:37–70`): keys `catalogue`, `currency`, `categories` only; each item `{ name, price_min,
  price_max }` only; prices in major units, **multiples of 10 sen**; `price_min ≤ price_max`; an item's ref is
  `itm-<slug(name)>` and must be unique (`Catalogue::slug`). Every category has at least one item.
- **Archetype** (`Archetype.php`): `business.restaurant_type` one of `RESTAURANT_TYPES` (line 23); `channel_mix` keys
  from `CHANNELS` = `pos`, `mini_program`, `app` (line 26); `order_type_mix` keys `dine_in`, `takeaway` (line 126);
  `menu.categories` name catalogue categories, each count ≤ its items, summing to `menu.items` (lines 176–196);
  `outlets` capped by the Klang Valley areas list (26 areas, `resources/areas/klang-valley.yaml`; `Archetype::AREAS`).
  Rates are whole percents (plan, "Archetype").
- `BundledArchetypesTest.php` runs **every** bundled Archetype for four weeks (seed 42, 2026-11-03 to 2026-11-30) and
  checks distributions, among them the mean ticket within ±10% of `average_ticket`: the new Archetype must pass it with
  no change to the test.

## The catalogue

- **Items:** every `mst_item` with a display name (`mst_item_content`, language `en`), at its **lowest price** in
  `item_variant_price` as `price_min` = `price_max`. Round to 10 sen only if a price isn't already a multiple (HH's are
  `x.90`, `x.50`): say in the notes if any was rounded.
- **Leave out** the gift card (`Gift Card RM50`, 22,804 lines): a stored-value sale, not food. Leave out anything else
  that isn't food or drink, and list it in the notes.
- **Categories:** EIOS's are two-level (`Burgers > Beef Burger`). Use the **top level** (`Burgers`, `Combo Meals`,
  `Grill`, `Breakfast`, `Appetizer`, `Coffee`, `Cake`, `Add-ons`, and the rest the data has), in `display_seq` order.
  Combos and add-ons stay, as items of their categories: EIOS sells them as lines.
- **Header comment:** where it came from (`raw_hh_eios`, the script's name, the date) and that prices are HH's lowest.

## The Archetype

**Measured** (the script computes them; the notes give each figure and its query):

| Field | From | Note |
|---|---|---|
| `average_ticket` | completed orders before 2026-09-01, **without the gift card's lines**: the food lines' total per order plus the order's service charge and tax | EIOS's RM 98.61 includes gift cards. The generator solves the basket size from the menu and this ticket, so a ticket inflated by gift cards would give baskets of 5 or 6 items, against EIOS's 2.57 lines. Report both tickets and the generator's resulting items per order |
| `payment_mix` | `txn_payment_line.method_code` by count | `EWALLET` → `ewallet`, `CARD` → `card`, `CASH` → `cash`; whole percents summing to 100 |
| `void_rate` | `VOID` / all orders | 0.9% in the map |
| `charges.service_charge`, `charges.tax` | `service_charge`, `tax_amount` against `taxable_amount`, **by service type** | find which order types carry the service charge and its percent; tax a whole percent (the map's 8%). Say what the profiles tables (`mst_service_charge_profile`, `mst_tax_profile`) hold |
| `customers.count` | `mst_customer` | 500 |
| `menu.items`, `menu.categories` | the catalogue | the whole menu: every catalogue item |

**Provisional until the user answers** (plan, "Questions for the user"; mark each with a comment in the file saying so):

| Field | Value | Why |
|---|---|---|
| `outlets` | **8** | the recommended subset; volume below |
| `monthly_revenue_per_outlet` | the figure giving **about 150 completed orders an outlet a day** at the measured ticket (≈ 150 × ticket × 365 / 12) | a burger chain's plausible day, about 1,200 orders a day in all |
| `order_type_mix` | `dine_in` = EIOS's `DINE_IN` share, `takeaway` = `TAKEAWAY` + `DELIVERY` | recommendation B: no `delivery` until 8c, if ever |
| `channel_mix` | `pos` = `POS` + `QR` + `KIOSK` + the three delivery platforms, `app` = `MOBILE`, `mini_program` 0 (leave it out) | recommendation B |
| `brand_name` | `Hungry House` | recommendation A |
| `customers.order_share` | 0.30 | EIOS's 100% is mock |

**By hand** (EIOS's hours and weekdays are flat, mock: hh-eios-map.md):

- `restaurant_type: family_restaurant`: an existing value. A new one would change `Format/Schema.php` and the
  Manifest, which the format's readers check; HH's menu (burgers, grill, pizza, breakfast, cakes) is a family
  restaurant's span.
- `timezone: Asia/Kuala_Lumpur`, `currency: MYR`.
- `trading.hours`: 08:00 to 22:00 (EIOS trades 08–21).
- `trading.peaks`: a breakfast bump about 08:45 (light), lunch about 12:30, dinner about 19:00 (the two largest);
  `base` and `weekday_weights` as `family-restaurant.yaml`'s.
- `menu.popularity.zipf_s`: about 1.0. Known limit, for the notes: the generator shuffles popularity ranks per seed,
  so HH's best seller (Classic Beef Burger) is not guaranteed to be the Demo's; a popularity order from EIOS is later
  work, not this slice's.

## Checks before handing back

Bound every command's output: `| tail -n 40` for test runs, `| head -n 40` for greps, `sed -n` over at most 60 lines.

1. `cd data-pipeline && uv run pytest tests/test_eios_hh_archetype.py -q | tail -n 20`, then the whole pipeline suite
   `uv run pytest -q | tail -n 15` (main fails 5 already: say whether the count changed).
2. `uv run python scripts/hh_eios_archetype.py` against dev's warehouse (it runs; the database is up) writes both files;
   a second run leaves them byte-identical.
3. `cd tools/tenant-generator/core && vendor/bin/pest | tail -n 25`: every test passes, `BundledArchetypesTest` with
   hungry-house among them, and the new snapshot test.
4. `cd tools/tenant-generator && vendor/bin/pest | tail -n 15` (the CLI suite, `ArchetypesCommandTest` lists bundled
   Archetypes), and `php tenant-generator archetypes | head -n 40` shows hungry-house beside the others.
5. `php tools/tenant-generator/tenant-generator generate --archetype=hungry-house --seed=42 --anchor=2026-11-30 --days=7
   --out=<a temp dir>` then `verify` on it; report orders a day, mean ticket, and items per order.

Don't commit; the coordinator reviews the diff and commits. Report in at most 15 lines, pointing to `notes-slice-8a.md`.

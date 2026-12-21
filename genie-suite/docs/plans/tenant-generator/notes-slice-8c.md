# Slice 8c notes: delivery and Hungry House's channels, in the generator

Map: [slice-8cd-map.md](slice-8cd-map.md), the 8c parts. **State: built, uncommitted** (2026-12-16, on `11ded010`, slice 8b). Test
output: [notes-slice-8c-output.txt](notes-slice-8c-output.txt). `core/` is `tools/tenant-generator/core/`.

## Results

- **Other Archetypes byte-identical:** 72 of 72 hashes match the baseline, and `kopitiam-chain`'s new snapshot equals 8b's manifest. With
  the core changed and the YAML not yet, hungry-house's 12 matched too. `Generator::VERSION` stays 0.2.0.
- **Suites:** core 300 passed (39 s, 247 MiB resident, limit 512M), CLI 24, the extractor's file 35 (70 with `test_genie_source.py`).
- **Extractor:** run twice, the second changed nothing; the catalogue has no diff. Only the header, the two mixes and
  `order_share`'s comment moved in `hungry-house.yaml`. The header's "By hand" list now names `brand_name`.

hungry-house, seed 42, anchor 2026-11-30, 28 days; `verify` passes (282,591 orders). Shares are of all orders, voided too; EIOS's, in
brackets, are of its 84,093 completed food orders:

| Order type | Share | Channels, as shares of the order type | Placed to completed, minutes |
|---|---|---|---|
| `dine_in` | 52.90% (52.85%) | pos 64.11 (64.57), qr 16.94 (16.76), mini_program 11.02 (10.72), kiosk 7.94 (7.95) | 20 to 55, mean 37.5 |
| `takeaway` | 13.03% (13.48%) | pos 63.96 (64.20), qr 17.11 (17.05), mini_program 10.83 (10.88), kiosk 8.10 (7.88) | 5 to 15, mean 10.0 |
| `delivery` | 34.07% (33.67%) | grabfood 37.71 (38.40), shopeefood 41.17 (40.66), foodpanda 21.12 (20.95) | 20 to 45, mean 32.5 |

- Completed orders a day: 9,993 (10,093 with voided). Mean ticket RM 82.16. Both as in 8b: over the 2,184 outlet-days of `expected.json`
  only `customer_orders` changed.
- With a customer: 19.70% of completed orders, 29.87% of those not on a platform, none of the 95,298 completed platform orders. Every
  platform order is a delivery and every delivery a platform's.
- Generate: 7.8 s, 121 MiB resident at most. Verify: 3.7 s, 58 MiB.

**Different from the plan below:** `Archetype::readChannelMixes()` returns both the overall mix and the mixes by order type, in place of
`channelMixes()`. `Archetype::customerShareOfAllOrders()` is new, for the `archetypes` command. The delivery and customer tests are in a
new `core/tests/DeliveryTest.php`, not in `ChannelsTest` and `InvariantsTest`. `plan.md`'s log has no 8c entry yet: it
carries the verifier's result, so it is the coordinator's.

**Not done:** ruff isn't installed in data-pipeline's environment, so the Python wasn't linted. Nothing outside these files had to change.

## Baseline: the files before this slice

Folder: `/private/tmp/claude-502/s/451156139277/scratchpad/slice-8c-before/` (temporary, so the manifests' hashes are below).
Each run is, for the six Archetypes and seeds 42 and 7:

```sh
php tools/tenant-generator/tenant-generator generate --archetype=<name> --seed=<42|7> --anchor=2026-11-30 --days=28 --out=<dir>
```

`generate.sh <new dir> [archetype...]` runs them all and writes `SHA256SUMS` over every file:

```sh
B=/private/tmp/claude-502/s/451156139277/scratchpad/slice-8c-before
$B/generate.sh $B/before                                          # done: 72 hashes (6 Archetypes x 2 seeds x 6 files)
$B/generate.sh $B/before-hungry-house hungry-house                # done, with 8b's Archetype: for the checks in steps 7 and 9
$B/generate.sh $B/after
diff $B/before/SHA256SUMS $B/after/SHA256SUMS | head -n 20        # must print nothing
```

The baseline was taken with 8b in the tree. The generator at `361445f4`, without 8b, run from a copy in the same folder, gives
the same 72 hashes. If 8b changes before its commit, only `before-hungry-house` needs taking again.

| `manifest.json`, first 16 digits (it holds every other file's hash) | seed 42 | seed 7 |
|---|---|---|
| bubble-tea | `06f899ab8584ff5f` | `2b0152f1378a2d5c` |
| cafe | `d6ccbd412cb96e6b` | `06211e525f5e9154` |
| family-restaurant | `71c1ce9bd510bf4f` | `48da5b9dfb1aca29` |
| kopitiam | `017460842a3c0074` | `96c447c776ab0a15` |
| kopitiam-chain | `595b1a7396d30970` | `cd678fd7e3a72238` |
| mamak | `079b991af7f4c629` | `e86983f2ff981f26` |
| hungry-house (8b's, will change) | `6f20c05520082501` | `362927042fb3a325` |

## Order of the edits

1. **`kopitiam-chain`'s 7-day snapshot, before anything else:** its manifest in `core/tests/snapshots/` and a row in
   `SnapshotTest`'s pos-only dataset, whose comment then says that this one was taken in 8c. The manifest must hash to
   `c683aec94c267d2b…`, as 8b's baseline has it. Run `SnapshotTest`: it must pass on the untouched generator.
2. Core tests, failing first (below).
3. `Archetype`: the constants, `channelMixes()`, the two accessors, the docblocks (`CHANNELS` is no longer only what the CDP's
   `LoyaltyChannel` names).
4. `DayOrders::COMPLETION` gains `delivery`.
5. `Channels`: a mix per order type. Then `Generator`: channels before customers; `Customers::assign` skips platform orders.
   Docblocks of all three.
6. `ArchetypesCommand`'s Customers row (problem 1).
7. **Run `generate.sh` and the diff now**, before the YAML changes: the six, and `hungry-house` too, must match.
8. Extractor tests, failing first; then `archetype.py` and the script. `--dry-run`, then write twice: the second run changes nothing,
   the catalogue has no diff, and only the mixes and comments move in `archetypes/hungry-house.yaml`.
9. Regenerate hungry-house's snapshot only. Compare its 28-day `expected.json` with `before-hungry-house`: only
   `customer_orders` should differ, because dine-in keeps its 0.53 and the other draws keep their order (inferred; explain any other
   difference).
10. Docs: the README (customers, the two mix forms, "Rules the core keeps", the snapshot paragraph), `plan.md` (Archetype example,
    "Channels", "Customers", the 8c row and log), `hh-eios-map.md` (:42 and :82).
11. `generate.sh` and the diff again; the core, CLI and pipeline suites.

Left alone: dbt and the CDP (8d), the Registry (8e), the other six YAML files (comments included), `Generator::VERSION`,
`FormatVersion`, `Schema`, `Verification`.

## Signatures

```php
// Archetype
public const CHANNELS = ['pos', 'mini_program', 'app', 'qr', 'kiosk', 'grabfood', 'shopeefood', 'foodpanda'];
public const ORDER_TYPES = ['dine_in', 'takeaway', 'delivery'];
public const DELIVERY_PLATFORMS = ['grabfood', 'shopeefood', 'foodpanda'];
/** @return array<string, array<string, float>> order type => channel => share */
private static function channelMixes(Node $business, array $orderTypeMix): array
public function channelMix(): array                       // overall; a flat mix exactly as the file has it
public function channelMixOf(string $orderType): array    // one of order_type_mix's, else LogicException

// unchanged signatures, new behaviour
Channels::assign(array $orders, Faker $faker): array      // reads $order['order_type']
Customers::assign(array $orders, Faker $faker): array     // reads $order['channel']
```

- `channel_mix` is by order type when any of its keys is in `ORDER_TYPES`, else flat. A nested one is read with
  `only(array_keys($orderTypeMix))`, then `mix()` per order type, so each refusal names its path: `channel_mix.takeaway is missing`,
  `channel_mix.delivery is an unknown key`, `channel_mix.dine_in.grabfood is an unknown key`.
- A flat mix returns from `channelMix()` untouched: no multiplying and adding, which could move a float.

```python
DELIVERY_PLATFORMS = frozenset({"grabfood", "shopeefood", "foodpanda"})
Measures.channels: dict[str, dict[str, int]]              # EIOS service_type_id -> channel_id -> food orders
def channel_mixes(measures: Measures) -> dict[str, dict[str, Decimal]]   # generator order type -> channel -> share
```

`render_archetype` writes a channel mix only for the order types that `order_type_mix` kept: `whole_percents` drops one that rounds to 0, and
the loader refuses a mix for an order type that isn't there.

## Tests written first

- **`Pest.php`:** `deliveryKopitiam()`, the kopitiam with three order types and a nested mix with the three platforms.
- **`ArchetypeTest`:** the nested mix loads, with `channelMixOf` and the overall `channelMix`; a flat mix is the same for each order
  type. Refused, each with its path: a platform under `dine_in`; a platform in a flat mix; a missing order type; one that
  `order_type_mix` lacks; a nested mix that misses 1; a channel beside order types. "An unknown channel" uses `beep`.
- **`ChannelsTest`:** 20,000 orders per order type, each share within ±0.01; no platform outside `delivery`; a one-channel order
  type draws nothing while the others draw; the nested twin of a flat mix gives the same files, the manifest aside. The two
  hand-made samples gain `order_type`.
- **Customers** (in `ChannelsTest`, on `deliveryKopitiam`): no platform order has a `customer_ref`; `order_share` of the other completed
  orders do; the orders are otherwise the same at `order_share` 0.
- **`InvariantsTest`**, on `deliveryKopitiam`: a delivery completes in 20 to 45 minutes and has no service charge; the files verify.
- **`BundledArchetypesTest`:** `order_share` over completed orders not on a platform; each order type within ±0.02 of its share; every
  platform order is a delivery, with no customer.
- **`ArchetypesCommandTest`:** hungry-house's channels and customers.
- **`test_eios_hh_archetype.py`:** nested `Measures`; the mixes by order type, on EIOS's real counts, give the map's percents; a platform
  outside `DELIVERY` stops; an unmapped service type or channel stops; an order type that rounds to 0 gets no mix; the rendered YAML; nothing
  says provisional.

## Checked against dev's warehouse (read-only, 2026-12-16)

The map's joint counts are exact, all 11 of them (84,093 food orders). Over all 106,360 orders: 34,210 platform orders, all
`DELIVERY` and all with `customer_id` 0; 70,846 of the other 72,150 name a customer in `mst_customer`. The map's whole
percents follow from the counts by largest remainder. Not checked: EIOS's completion times, its tickets by channel.

## Problems with the map

None changes its design.

1. **`ArchetypesCommand.php`'s Customers row is missed.** It prints `order_share` as "30% of orders", which is wrong for hungry-house
   once platform orders carry none. Plan: print the share of all completed orders, `order_share × (1 − the platforms' share)`, 19.8%. The
   others' text doesn't change.
2. **An extractor test breaks that the map doesn't list.** `test_charges_refuses_a_service_charge_on_only_some_of_an_order_types_service_types`
   relies on `DELIVERY` and `TAKEAWAY` both being `takeaway`. With one EIOS type to each order type that guard can't fire. Plan: keep the guard
   for a future service type, and test it with `ORDER_TYPES` patched; add that a charge on `DELIVERY` alone names `delivery`.
3. **`InvariantsTest` (:42) treats any order that isn't dine-in as takeaway.** It runs the kopitiam only, so it passes and says nothing
   about delivery; hence the new case above.
4. **hh-eios-map.md has the "100% is mock" claim twice**, :42 and :82. EIOS's true figure is 98% of the orders that aren't a platform's,
   none of the platforms'.
5. **8b moved these:** in `Archetype.php`, `CHANNELS` :30, the order types :136, `channel_mix` :220, `channelMix()` :348; `DayOrders::COMPLETION` is still
   :23; `Generator.php`'s loop :56-68; in `archetype.py`, the maps :35-44, `CUSTOMER_ORDER_SHARE` :69, the keys :72-73, `Measures.channels` :164,
   `render_archetype` :377-435; in the script, the channels query :137 and the summary's line :196. In `archetype.py` 8b also left "PROVISIONAL until
   slice 8c", which a test pins.
6. **"The other six don't change" in `SnapshotTest`** becomes seven with `kopitiam-chain`'s new one (six files are there beside
   hungry-house's, `kopitiam-pos-only` among them).

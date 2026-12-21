# Slice 1c notes (worker)

Read with [slice-1c-customers.md](slice-1c-customers.md) after a compaction, before any code.

## Baseline
- 1b output (seed 42, anchor 2026-11-30, 28 days, all five Archetypes) saved before any change in the scratchpad
  `…/scratchpad/1b/<archetype>`, for the orders comparison.

## Renamed public API (slices 2–4 call these)
- `Format\InvalidSyntheticTenant` → `Format\InvalidDemoTenant` (file renamed; same `because()`, `withReasons()`, `reasons()`).
- `Format\FormatVersion::FORMAT` = `genie.demo-tenant` (was `genie.synthetic-tenant`). `CURRENT` stays `0.1`.
- No other public name changed. Messages: "is not a valid Demo Tenant", "Demo Tenant written to".
- CLI default `--out`: `<repo root>/.demo-tenants/<archetype>`.

## Rename side effects
- `composer.lock` (CLI): refreshed with `composer update genie/tenant-generator-core` for the core's new description
  (path dist reference changed too).
- Root `.gitignore`: the entry and its comment line both renamed (the comment said "Synthetic Tenants").
- A stale `/.synthetic-tenants/casual-dining-kl/` from slice 1 is at the repo root; no longer ignored. Not deleted
  (outside my scope): the coordinator should remove it.

## New public API
- `Archetype->customerCount(): int`, `Archetype->customerOrderShare(): float` (Archetype.php 301, 307; block read at 125).
- `Format\Reader->customers(): \Generator` (Reader.php 69), `Format\Writer->customer(array)` (Writer.php 56).
- `Manifest->rows('customers')`, `->path('customers')`, `->sha256('customers')`.
- `Generation\Customers` (new): `JOINED_TO = '2024-12-31'` (23), `ZIPF_S = 0.8` (30), `generate()` 45, `rows()` 84,
  `assign(orders, Randomizer)` 96, `pick()` 108 (binary search on cumulative weights).
- `Schema::FILES` gains `customers` after `menu_items`; `Schema::CUSTOMER` 45, `Schema::PHONE` 48 (E.164 regex);
  `EXPECTED_DAY` has `customer_orders` after `voided`.
- Verification: `checkCustomers()` 163, `checkCustomerRef()` 206.
- Generator: the period check 28 (GenerationFailed, before anything is written); customers 41; assign 60.

## Decisions where the map left a choice
- Draw order per customer: `joined_on` (getInt over the day span), then the Faker seed (getInt 0..0x7FFFFFFF), then
  `name()`, then `'+'.mobileNumber(true, false)` (Faker gives "60" + number without the trunk 0, so "+601…" is E.164).
  A clash redraws from the same reseeded Faker. One Faker instance is shared by Outlets and Customers (reseeded per entity).
- Only completed orders draw from `customers:{outlet_ref}:{date}` (nextFloat < order_share, then the Zipf pick);
  voided orders draw nothing and keep null.
- Zipf weight of rank r = r^-0.8 over `shuffleArray(all refs)` from the `customers` stream.
- The period check (`period.from <= 2024-12-31`) lives in the core's Generator (GenerationFailed), so the CLI's existing
  catch prints it; it runs before Outlets are generated.
- Verify also checks (beyond the map): `name` non-empty, `phone` E.164, a voided order with a customer_ref. A
  customer with a bad `joined_on` is still known (its orders are not reported as naming an unknown customer).
- If customers.jsonl is missing, orders' customer_refs are not checked against it (the missing file is reported).
- `Generator::VERSION` stays 0.1.0: the map expects only the hashes and archetype sha256 to move in the snapshot,
  and the format stays 0.1 because nothing reads it yet.
- CLI: `generate` prints `Customers` (count) and `Customer orders` (n, % of completed); `verify` adds "N customers";
  `archetypes` row `Customers`, e.g. `400 · 30% of orders` (counts with a thousands separator: `1,500`).
- ArchetypeTest's 'an unknown top-level key' case used `customers: 3`; it now uses `loyalty: 3`.

## Snapshot diff (kopitiam-42-2026-11-30-7.manifest.json, same name)
Moved: `format` (genie.demo-tenant), `archetype.sha256`, the new `files.customers`, `files.orders.sha256`,
`files.expected.sha256`. outlets and menu_items hashes, rows and everything else unchanged.

## 1b vs 1c orders (seed 42, anchor 2026-11-30, 28 days, all five Archetypes)
With every `"customer_ref":"cus-…"` set back to null, orders.jsonl is byte-identical to 1b's; expected.json too with
the `customer_orders` lines removed; outlets.jsonl and menu_items.jsonl identical. All five: same.

## Customers over 28 days (seed 42)
| Archetype | count | share of completed (target) | top 10% share | customers who ordered | top customer |
|---|---|---|---|---|---|
| kopitiam | 400 | 0.303 (0.30) | 0.525 | 318 | 108 orders, 3.9/day |
| cafe | 300 | 0.415 (0.40) | 0.510 | 250 | 98, 3.5/day |
| bubble-tea | 600 | 0.451 (0.45) | 0.535 | 469 | 144, 5.1/day |
| family-restaurant | 1500 | 0.353 (0.35) | 0.549 | 1295 | 369, 13.2/day (5 outlets) |
| mamak | 300 | 0.150 (0.15) | 0.497 | 269 | 147, 5.2/day |
Observation: with Zipf s = 0.8 the top customer orders several times a day. Harmless for the hour graphs (counts by
hour), implausible on a single Member's profile. Not changed (the map fixes s).

## generate + verify, seed 42, anchor 2026-11-30, 7 days (all verify: valid)
- kopitiam: 997 orders (980 completed, 17 voided), 400 customers, 329 customer orders (33.6%), collected MYR 40,919.19, MYR 5,845.60 per outlet-day, mean ticket MYR 41.75
- cafe: 634 orders (621 completed, 13 voided), 300 customers, 272 customer orders (43.8%), collected MYR 32,153.33, MYR 4,593.33 per outlet-day, mean ticket MYR 51.78
- bubble-tea: 1048 orders (1036 completed, 12 voided), 600 customers, 507 customer orders (48.9%), collected MYR 20,328.80, MYR 2,904.11 per outlet-day, mean ticket MYR 19.62
- family-restaurant: 4816 orders (4712 completed, 104 voided), 1500 customers, 1688 customer orders (35.8%), collected MYR 399,323.75, MYR 11,409.25 per outlet-day, mean ticket MYR 84.75
- mamak: 2674 orders (2630 completed, 44 voided), 300 customers, 413 customer orders (15.7%), collected MYR 57,828.96, MYR 8,261.28 per outlet-day, mean ticket MYR 21.99
(Order counts and money identical to 1b's notes.)

## Perf (20 outlets × 365 days; kopitiam copy with outlets: 20; anchor 2026-11-30)
- generate: 10.9 s wall, max RSS 57 MB; 1,047,739 orders, 307,996 customer orders (30.0%).
- same for 30 days: 0.9 s, 53 MB, so memory is flat in orders.
- verify on the 365-day run: 12.4 s, 53 MB.

## Results at hand-off
- core: 138 passed (74,524 assertions); CLI: 13 passed; no deprecation output. Pint (CLI's vendor/bin/pint over
  app, tests, core/src, core/tests): passed.
- `grep -rniE "synthetic" tools/tenant-generator --exclude-dir=vendor`: empty.

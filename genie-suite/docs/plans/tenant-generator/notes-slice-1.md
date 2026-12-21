# Slice 1 notes (worker)

Read with [slice-1-generator.md](slice-1-generator.md) after a compaction.

## Versions
- Laravel Zero skeleton: laravel-zero/framework 13.1.0, foundation 13.25.0 (illuminate 13.45), symfony/console 8.2. The skeleton shipped Pest 5.3.7 (needs PHP ^8.4); the CLI is pinned to Pest ^4.7 like the rest of the suite.
- Core: fakerphp/faker 1.24.1, symfony/yaml 8.2 (constraint `^7.4 || ^8.0`, so PHP 8.3 still resolves 7.4), Pest 4.7.8 / PHPUnit 12.5.
- Local PHP 8.5.12. Both packages declare `php ^8.3`; the locks were resolved on 8.5, so they hold Symfony 8 (PHP 8.4+). A PHP 8.3 machine needs `composer update`.

## Faker seeding (PHP 8.5)
- Faker 1.24 `Generator::seed($n)` calls `mt_srand($n, MT_RAND_MT19937)` on PHP ≥ 8.3 (MT_RAND_PHP only below 8.3): no deprecation on 8.5. Checked with `error_reporting=-1`, and the suite runs with failOnDeprecation.
- Reseeding gives identical output. Seed = `getInt(0, 0x7FFFFFFF)` from the `outlet:{ref}` stream, drawn after the area and opened_on.
- Side effect: it reseeds PHP's global mt_rand state (Faker's design). The core itself calls no mt_*.

## Core layout (namespace Genie\TenantGenerator\Core)
- `Resources` (resource paths). `Archetype\`: Archetype, Node (strict YAML reader, @internal), InvalidArchetype, Catalogue + CatalogueItem, Areas + Area, Peak.
- `Generation\`: GenerationRequest, Generator (NAME, VERSION = 0.1.0), GenerationFailed, RandomStreams::stream(key), Draw (poisson, weighted), Menu + MenuItem, Outlets, OrderTimes, Basket (λ), Pricing (percentOf, cashRounding), DayOrders.
- `Format\`: FormatVersion, Manifest, Reader, Verification (@internal, verify()'s checks), Writer + JsonlFile, ExpectedTotals (shared by Generator and verify), Json, Schema (key orders), InvalidSyntheticTenant (reasons()).

## Decisions where the slice map left a choice
- **Areas:** the Archetype format has no areas key, so `Archetype::AREAS = 'klang-valley'` (26 areas; outlets ≤ 26 is validated). Each Outlet picks an area not taken by a lower-numbered Outlet, from its own stream, so adding an Outlet leaves the others unchanged.
- **opened_on:** drawn in 2015-01-01 … 2022-12-31 from the outlet stream; it must not depend on the period (stream independence). Generation fails if the period starts before an Outlet opened.
- **Phone:** `+603` + 8 digits (Faker `numerify('+603%#######')`); line1 = Faker ms_MY `streetAddress()`; city/state/postcode from the area.
- **item_ref:** `itm-` + slug of the full catalogue name (`Nasi Lemak Ayam Goreng` → `itm-nasi-lemak-ayam-goreng`; the plan's example `itm-nasi-lemak-ayam` was illustrative). category_ref = `cat-` + slug.
- **Menu:** per Archetype category in file order, `pickArrayKeys` (catalogue order kept), price `getInt(min,max)` rounded half up to 10 sen; then ranks `shuffleArray(1..n)`, weight = rank^-s.
- **Duplicate item in a basket:** merged into one line, quantities added (keeps E[ticket], so the λ solve holds; quantity can exceed 3). Merges cut lines/order ~17% vs draws.
- **Intensity:** gauss(at, spread) is an unnormalised bump exp(−z²/2) (peak = weight). Tabled per second of trading hours; rejection against the table max (exact, since times are whole seconds).
- **Poisson:** Knuth in steps ≤ 500 (no exp underflow).
- **Voided orders:** keep lines, totals and completed_at (time it was closed); payments []; rounding 0 (no cash was taken).
- **expected.json rows:** every Outlet × every day of the period, zero rows included, sorted by date then outlet_ref.
- **Verify:** exact key order for format 0.1; for a later 0.x only the known keys, in order. Collects up to 50 reasons. Checks channel/order_type/method only as non-empty strings (forward-compatible); status strictly.
- **Currency:** MYR only (cash rounding is Malaysia's). Catalogue has a `currency` key that must match.

## λ (basket)
λ = average_ticket / (E[qty] × μ × (1 + sc% × share of SC order types) × (1 + tax%)) − 1, E[qty] = 1.21, μ = Zipf-weighted mean price.
kopitiam (renamed in slice 1b), seed 42: μ = RM 9.49, λ = 2.239. Across seeds 1/7/42/2026/99/123456: λ 1.16 – 3.19.

## Distributions (28 days to 2026-11-30)
seed 42 (verifier, after the fix): Sat 185 vs Mon–Wed ~126, top-3 49%, 20/20 items, ticket RM 41.62, RM 5,897.7 per outlet-day against 5,917.8 (−0.3%).
Coordinator fix: the daily count is now divided by (1 − void_rate), so completed orders carry the revenue target (it ran ~2% under before). Snapshot regenerated.

## Perf (20 outlets × 365 days, temporary Archetype copy with outlets: 20, anchor 2026-11-30)
- generate: 9.0 s wall, max RSS 62 MB; 1,026,805 orders, orders.jsonl 726 MB, expected.json 2.8 MB (7,300 rows).
- Same Archetype for 30 days: 0.8 s, 52 MB. The ~10 MB difference is the expected rows (outlets × days), not orders: memory is flat in orders.
- verify on the 365-day run: 10.9 s, 51 MB.

## Results at hand-off
- core: 69 tests pass (65,468 assertions); CLI: 10 pass. Both phpunit configs fail on deprecations, notices and warnings.
- `generate --seed=42 --anchor=2026-11-30 --days=7`: 997 orders (980 completed, 17 voided), collected RM 40,919.19, RM 5,845.60/day, mean ticket RM 41.75 (after the coordinator's void-rate fix below). Its manifest is the committed snapshot.
- Pint (Laravel preset, the CLI's vendor/bin/pint) was run over app/, tests/ and core/.

## Blocker for the coordinator
- The root `.gitignore` line 8 is `tools/`, which ignores all of tools/tenant-generator (git status shows nothing). I may not edit it. Tested in a scratch repo: replacing it with `/tools/*` and `!/tools/tenant-generator/` un-ignores the tool while the nested `.gitignore`s keep both `vendor/` dirs out.

## Deviations from the slice map
- CLI Pest pinned to ^4.7 (skeleton came with ^5, which needs PHP 8.4). Skeleton's `minimum-stability: dev` set to stable; its unused Database autoload entries dropped; config/app.php version = `Generator::VERSION` (not git describe).
- `GenerationFailed` (RuntimeException) added for a valid Archetype a run cannot meet (λ < 0, period before an Outlet opened, no intensity in trading hours).

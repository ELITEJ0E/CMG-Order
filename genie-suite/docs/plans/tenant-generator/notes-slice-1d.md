# Slice 1d notes (worker)

Read with [slice-1d-faker.md](slice-1d-faker.md) after a compaction, before any code.

## Line counts, core/src/Generation (wc -l)
Before: Basket 68, Customers 124, DayOrders 126, Draw 60, GenerationFailed 8, GenerationRequest 42, Generator 82,
Menu 95, MenuItem 31, OrderTimes 53, Outlets 73, Pricing 24, RandomStreams 24: **810**.
After: **833** (`wc -l src/Generation/*.php`, total), checked by the verifier.

## Customer skew (simulated before coding, Python, 5 seeds, 28 days, at most once per outlet-day)
Zipf cannot meet both rules: s 0.4 gives busiest 13–21 but top 10% only 0.22–0.26; s 0.5 gives top 10% ≥ 0.25 but
busiest 22–25. Zipf's head is too peaked. An exponential decay over the shuffled rank, w(r) = exp(−r / (0.3·n)),
has a flatter head: busiest per outlet kopitiam 13–15, cafe 12–17, bubble-tea 13–16, family 8–9, mamak 17–21; top
10% ≥ 0.30 except mamak 0.27; Walk-ins from redraws < 0.1%.
Mamak cannot meet ≤ 16 with ≥ 25% at its parameters: 300 customers, ~56 customer orders a day, so 5.2 orders per
customer in 28 days; the top tenth must average ≥ 13, and binomial spread puts the busiest of 30 near 18–20.

After: Basket 79, Customers 118, DayOrders 131, Draw 71, GenerationFailed 8, GenerationRequest 42, Generator 81,
Menu 92, MenuItem 31, OrderTimes 53, Outlets 68, Pricing 24, RandomStreams 35: **833** (+23). Poisson, the rejection
table and Zipf scans are gone; added: Draw::chance / biased / date (thin wrappers over Faker), the line-count rule's
comment, COUNT_SPREAD, the once-per-outlet-day loop, email and date of birth.

## Decisions
- `RandomStreams` keeps its name and keys; it owns the one `Faker\Generator` (ms_MY) and `stream($key)` reseeds it
  with `unpack('N', sha256("{seed}|{key}", raw))[1]` (32 bits: mt_srand truncates to 32 anyway) and returns it.
  Every caller draws a stream to its end before the next `stream()` call (Generator's order is unchanged: menu,
  outlets, customers, `customers` shuffle, then per outlet-day `orders:` fully, then `customers:` fully).
- `Draw` (@internal) is now: `chance(p)` and `weighted()` on `randomFloat(9, 0, 1)` (explicit decimals: the default
  draws a random number of decimals, possibly 0), `biased(weights)` = `biasedNumberBetween(0, n−1, fn)` with
  fn(x) = weights[floor(x·n)] (Faker's x can be exactly 1, giving n: clamped), and `date(from, to)` =
  `dateTimeBetween(new \DateTime("{from}T00:00:00Z"), new \DateTime("{to}T23:59:59Z"), 'UTC')` (absolute; the last
  day included). Faker's dateTimeBetween needs mutable `\DateTime` (it checks `instanceof \DateTime`).
- Order times: minute weights = intensity at each integer minute / max; `OrderTimes::intensity(Archetype, minute)` is
  public and the CLI's day shape calls it, so the two can no longer drift.
- Count per outlet-day: `numberBetween(round(mean·0.9), round(mean·1.1))`.
- Lines: `n = floor(2λ+1)`, +1 with probability frac(2λ+1), then `numberBetween(1, n)`: mean exactly 1 + λ.
- Menu: `randomElements(array_keys(candidates), count)` then `sort()` (catalogue order kept, as before); prices
  `numberBetween`; ranks `shuffleArray`.
- Outlets: area `numberBetween(0, free−1)`; opened_on `Draw::date(2015-01-01, 2022-12-31)`; then streetAddress and
  numerify from the same stream (no separate reseed any more).
- Customers: joined_on `Draw::date`, `name()`, `'+'.unique()->mobileNumber(true, false)`, `unique()->safeEmail()`,
  `Draw::date(1960-01-01, 2008-12-31)`. Keys: customer_ref, name, phone, email, date_of_birth, joined_on.
  `unique()` replaces the hand-written phone redraw loop (same draws when there is no clash).
- Customer skew: **not Zipf** (see the simulation above): weight of rank r (0-based) = exp(−r / (0.3·n)),
  `Customers::DECAY = 0.3`, `REDRAWS = 5`. Picks at most once per outlet-day.
- Verification: email must pass FILTER_VALIDATE_EMAIL and be unique ("email X is also cus-…'s"); date_of_birth a
  real date and before joined_on (skipped when joined_on is itself bad).
- Core package `version` in core/composer.json left at 0.1.0: bumping it to 0.2.0 breaks the CLI's `^0.1`
  constraint; only `Generator::VERSION` moved, as the map asks. Coordinator's call whether to bump both.
- Both composer.lock files refreshed (core: content-hash; CLI: `composer update genie/tenant-generator-core`, the
  core's require now `~1.24.1`). Faker stays 1.24.1.

## Tests
- InvariantsTest: customer key order; 400 unique emails, email shape, DOB within 1960-01-01 … 2008-12-31; 12000
  unique emails.
- ReaderTest: duplicate email, bad email, DOB on joining and DOB not a date.
- BundledArchetypesTest (all five): no customer twice on one outlet-day; busiest customer at one outlet ≤ 20 in 28
  days (5 a week; see mamak); every trading hour within 4σ (√expected) of the curve's expectation; each peak's hour
  above the mean hour, for the peaks whose curve is above the mean hour there (at least 2 per Archetype).
- Why the peak test is filtered: by the Archetype's own curve, the kopitiam's 08:45 breakfast (weight 0.35) and the
  cafe's 15:30 tea (0.45) hours are below the day's mean hour (kopitiam 08h: 184 orders vs mean 289; cafe 15h: 206 vs
  253, matching the curve's 212 and ~210). The per-hour 4σ test is the stronger check of "follows its curve".
  Max |z| per hour, seed 42: bubble 2.37, cafe 1.32, family 2.35, kopitiam 1.95, mamak 3.42 (16h: 91 vs 130; other
  seeds 1/7/2026 give mamak 1.31–1.83; 800k direct draws of the mamak's times are within ±2.2σ per hour).
- Snapshot regenerated: version 0.2.0, the five hashes, orders rows 997 → 1005; archetype sha256 unchanged.

## 28 days to 2026-11-30, seed 42
| Archetype | mean ticket vs target | collected / outlet-day vs target | lines/order | customer share (target) | top 10% | busiest at one outlet |
|---|---|---|---|---|---|---|
| kopitiam | RM 41.82 vs 42.00 (−0.4%) | RM 5,909.77 vs 5,917.81 (−0.1%) | 2.56 | 0.284 (0.30) | 0.319 | 14 |
| cafe | RM 55.08 vs 55.00 (+0.1%) | RM 4,864.83 vs 4,931.51 (−1.4%) | 2.62 | 0.374 (0.40) | 0.328 | 16 |
| bubble-tea | RM 19.94 vs 20.00 (−0.3%) | RM 2,902.51 vs 2,958.90 (−1.9%) | 1.45 | 0.435 (0.45) | 0.336 | 15 |
| family-restaurant | RM 85.30 vs 85.00 (+0.4%) | RM 11,487.96 vs 11,506.85 (−0.2%) | 3.30 | 0.348 (0.35) | 0.321 | 9 |
| mamak | RM 22.19 vs 22.00 (+0.9%) | RM 8,356.74 vs 8,219.18 (+1.7%) | 2.12 | 0.150 (0.15) | 0.265 | 20 |
- Walk-ins from redraws: none in 28 days (instrumented: kopitiam 1122 of 1122 customer draws placed, cafe 924/924,
  bubble-tea 1772/1772). The share's shortfall at seed 42 is noise, shared: the single-Outlet Archetypes use the same
  stream keys, so their `customers:ot-001:{date}` streams give the same uniforms. Seeds 1/7/2026: kopitiam
  0.284/0.312/0.300, cafe 0.380/0.409/0.401; 280 000 direct chance(0.3) draws: 0.2996.
- Busiest at one outlet, other seeds: kopitiam 12/16/12, cafe 15/14/14, bubble-tea 16/16/13/16 (seeds 1/7/2026/99),
  mamak 18/19/20/17.
- Kopitiam: 12:00–14:00 + 18:30–20:30 = 56.3% of orders (≥ 45%); top 3 items 49.0% of lines; 20/20 items sold;
  Saturday mean 178 orders vs Mon–Wed 125.
- Kopitiam orders per hour (all 4040, curve's expectation in brackets): 08 184 (212), 09 149 (153), 10 77 (88),
  11 281 (271), 12 584 (558), 13 460 (440), 14 150 (148), 15 49 (56), 16 79 (72), 17 210 (199), 18 468 (483),
  19 695 (668), 20 460 (488), 21 194 (203).

## Mamak's busiest customer
At 20 (17–20 over seeds) it is above the map's "about 16". Its parameters make ≤ 16 and top 10% ≥ 25% incompatible
(above). Archetypes left unchanged (business parameters are not this slice's call); the test bound is 20 (5 a week)
for all. If 16 is a hard line: raise the mamak's `customers.count` to about 500 (simulation, 8 seeds: busiest
13–17, top 10% ≥ 0.30; at 450: 15–17).

## generate + verify, seed 42, anchor 2026-11-30, 7 days (all verify: valid)
- kopitiam: 1005 orders (987 completed, 18 voided), 400 customers, 268 customer orders (27.2%), collected MYR 40,356.73, MYR 5,765.25 per outlet-day, mean ticket MYR 40.89
- cafe: 617 orders (603 completed, 14 voided), 300 customers, 211 customer orders (35.0%), collected MYR 32,005.99, MYR 4,572.28 per outlet-day, mean ticket MYR 53.08
- bubble-tea: 1024 orders (1010 completed, 14 voided), 600 customers, 426 customer orders (42.2%), collected MYR 20,277.90, MYR 2,896.84 per outlet-day, mean ticket MYR 20.08
- family-restaurant: 4851 orders (4747 completed, 104 voided), 1500 customers, 1620 customer orders (34.1%), collected MYR 407,311.53, MYR 11,637.47 per outlet-day, mean ticket MYR 85.80
- mamak: 2695 orders (2640 completed, 55 voided), 300 customers (since raised to 500 by the coordinator), 404 customer orders (15.3%), collected MYR 58,289.23, MYR 8,327.03 per outlet-day, mean ticket MYR 22.08

## Perf (20 outlets × 365 days; kopitiam copy with outlets: 20; anchor 2026-11-30)
- generate: 14.4 s wall, max RSS 70 MB; 1,047,248 orders, 307,848 customer orders (30.0%).
- 30 days 1.3 s / 58 MB; 120 days 4.9 s / 62 MB; 240 days 9.6 s / 66 MB. PHP peak: 7.2 MB at 30 days, 14.9 MB at 365;
  HEAD's (1c) generator, same machine: 8.0 and 15.7 MB, so the growth is the expected.json rows (outlet × day), as
  before, and memory is flat in orders. Time was 9.3 s in-process for HEAD: Faker's rejection draws (closures) cost
  about 50% more.
- verify on the 365-day run: 11.4 s, 63 MB, valid.

## Results at hand-off
- core: 162 passed (74,656 assertions); CLI: 13 passed; no deprecation output. Pint (CLI's vendor/bin/pint over the
  changed files in core/src, core/tests and app/Commands): passed.

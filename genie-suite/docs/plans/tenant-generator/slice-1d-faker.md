# Slice 1d: random draws through Faker (slice map)

Why: the user asked to "use php faker library, instead making up random data … whatever faker is good at providing" (2026-12-02). Data only needs to be plausible for the peak-hour graphs (plan.md, decision 8). Replace the core's own random-number code with Faker wherever Faker has a fitting call. Keep our own code only where Faker has none, and keep each of those parts small.

Scope: `tools/tenant-generator/` and this folder's docs only. Do not edit earlier slice maps, `findings.md` or earlier notes.

## What Faker does, and what stays ours

| Draw | Today | After |
|---|---|---|
| Uniform integers, floats, picking from a list, shuffles | `Random\Randomizer` over `Xoshiro256StarStar`, plus `Draw` helpers | Faker `numberBetween`, `randomFloat`, `randomElement`, `shuffleArray` |
| Order time in the trading day | `OrderTimes`: a table of per-second intensity, sampled by rejection | Faker `biasedNumberBetween(opens, closes, $intensity)`, where the closure gives the peak curve scaled to 0–1. Minute resolution plus a uniform second is fine |
| Orders per outlet-day | Poisson draw around the mean | `numberBetween` within ±10% of the mean × weekday weight (decision 8: plausible, not a Poisson) |
| Lines per order | Poisson λ from the analytic basket solve | Keep the solved λ, which keeps the mean ticket. Draw the line count as `numberBetween(1, n)` with n chosen so the mean is about λ + 1 (or the nearest simple rule that keeps the mean ticket within ±10%) |
| Item choice (bestsellers) | Zipf over a shuffled rank | `biasedNumberBetween(1, items, fn)` with fn = 1/rank^s normalised, over a Faker shuffle of the menu |
| Mixes (order type, payment) | `Draw` weighted pick | A small weighted pick on `randomFloat`. Faker has no weighted pick, so this stays ours, at about 10 lines |
| Customer pick (slice 1c, `Generation\Customers`) | Zipf (s 0.8) over a shuffle, with a binary search over running sums | Same as item choice. **Also make regulars plausible.** Today the busiest customer places 3.5–5 orders a day at one outlet, which looks wrong on a Member's page. Two rules fix it. First, a customer orders **at most once per outlet-day**: redraw on a repeat, and after 5 redraws leave the order a Walk-in. Second, lower the skew if needed, so the busiest customer averages no more than about 4 orders a week at an outlet. Keep the top 10% of customers at ≥ 25% of customer orders |
| Names, phones, addresses | Faker | Faker, unchanged |
| **Customers, new fields** | — | `email` (Faker `safeEmail`, unique in the file) and `date_of_birth` (Faker `dateTimeBetween` between **absolute** dates 1960-01-01 and 2008-12-31; never relative strings like "-18 years", which read the clock) in `customers.jsonl`, after `phone`. They are plausible Member data for the CDP |
| Brand names, menu catalogues, areas | Hand-written | **Unchanged.** Faker's `ms_MY` company names ("Pertanian Kunjiraman Sdn Bhd") aren't restaurant brands, and Faker has no menu items |

## Streams, with Faker's global state

Faker seeds PHP's global Mersenne Twister (`mt_srand`), so **all Faker instances share one generator**. The core's stream design survives only if a stream is drawn to its end before the next one is seeded. So:

- Keep the stream keys: `menu`, `outlet:{ref}`, `customer:{ref}`, `customers`, `orders:{outlet_ref}:{date}` and `customers:{outlet_ref}:{date}`.
- **Seeding:** seed Faker from `"{seed}|{key}"`. Turn it into an integer the same way the Faker reseeding already does (see `notes-slice-1.md`).
- **One stream at a time:** draw everything a stream gives before the next one is seeded. For example, all of an outlet-day's orders, then that outlet-day's customer picks.
- **No interleaving:** nothing may interleave two streams. Delete `RandomStreams` and `Draw` (or shrink them to the seeding helper and the weighted pick). Pass a seeded `Faker\Generator` where a `Randomizer` went.
- **Tests:** the stream-independence test (7 days ending 29 Nov versus 8 days ending 30 Nov) must still pass. It proves the streams don't leak into each other.
- **Arch test:** the "no global randomness" test stays. Faker is the one exception, and the core must not call `mt_rand`, `rand` or `random_int` itself.
- **Faker version:** pin it as `fakerphp/faker` `~1.24.1` in the core's composer.json, because a Faker release can change which values a seed gives. State this in the README.

## Format and plan

- Format stays 0.1. `customers.jsonl` gains `email` and `date_of_birth`. Update `Schema`, Verification (both present, email unique, date valid and before `joined_on`) and the plan's customers.jsonl example.
- In `plan.md`'s "How the generator derives the numbers" list, rewrite the order-count, order-time, basket and item bullets to match. Under "Calls the build has made", replace the Faker bullet: "Faker (`ms_MY`, pinned) supplies every random draw and the names, phones, addresses, emails and birth dates. Hand-written: the brands and menu catalogues, which Faker has no data for, and the weighted pick for mixes." Add one Log line.
- Regenerate the snapshot. Every output changes, which is expected.

## Tests

- **Every existing test** passes, with tolerances unchanged, including the peaks:
  - 12:00–14:00 plus 18:30–20:30 make up at least 45% of the kopitiam's day;
  - Saturday is above Monday to Wednesday;
  - the top 3 items are at least 40% of lines;
  - the mean ticket is within ±10% of the target;
  - the mamak's after-midnight hours behave as before;
  - the customers' share is as slice 1c set it.
- **Faker:** emails are unique; every date of birth is between 1960 and 2008.
- **Regulars:** no customer has two orders on one outlet-day. Over 28 days, the busiest customer places at most about 16 orders at one outlet. Each Archetype's customer share stays within ±0.03 of `order_share`. Redraws that end as Walk-ins may pull it down; if so, note by how much.
- **Shape:** each Archetype's hourly order shape still follows its curve. Use a test over `Archetype::available()`: the hour holding each peak has more orders than the trading day's mean hour.

## Done when

- `cd tools/tenant-generator/core && vendor/bin/pest` and `cd tools/tenant-generator && vendor/bin/pest` both pass, with no deprecation output.
- `generate` and `verify` pass for each Archetype, 7 days ending 2026-11-30.
- The line counts of `src/Generation` before and after are noted in `notes-slice-1d.md`.
- 20 outlets × 365 days still runs with flat memory. Note the time.

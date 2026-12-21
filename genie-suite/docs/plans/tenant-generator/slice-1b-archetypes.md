# Slice 1b: five Archetypes, one per restaurant type (slice map)

The user asked for Archetypes for `kopitiam`, `cafe`, `bubble_tea`, `family_restaurant` and `mamak` (2026-12-02). They also agreed that the file stays an **Archetype**, with a **`restaurant_type`** field inside it. Work only in `tools/tenant-generator/` and in this folder's docs. Slice 1's map ([slice-1-generator.md](slice-1-generator.md)) still holds for everything not changed here: the API names, the rules, the tests and the snapshot.

## 1. `restaurant_type`

- Archetype: required key `business.restaurant_type`, one of `kopitiam`, `cafe`, `bubble_tea`, `family_restaurant`, `mamak`. The list is a constant in the core; any other value fails with the key's path. Getter: `Archetype->restaurantType(): string`.
- Manifest: `tenant.restaurant_type`, placed after `brand_name`. Format stays **0.1**, because nothing reads it yet. Update `Schema`'s key order, the Reader's checks and the plan's manifest example.
- The `archetypes` command shows `Restaurant type` as its first row.

## 2. Rename `casual-dining-kl` to `kopitiam`

Each Archetype is named after its type, in kebab case: `kopitiam`, `cafe`, `bubble-tea`, `family-restaurant`, `mamak`. Rename the file, the `archetype:` key, the CLI's default `--archetype`, the tests, the README and `plan.md`. The snapshot becomes `tests/snapshots/kopitiam-42-2026-11-30-7.manifest.json`: regenerate it, and keep the kopitiam's parameters unchanged. `Generator::VERSION` stays `0.1.0`, since nothing has been released.

## 3. Trading past midnight

- **Archetype:** `trading.hours.closes` earlier than or equal to `opens` means the next day. Equal means open 24 hours. A trading day is at most 24 hours. Validation still fails for a missing or badly formed time. `closesMinute()` now returns minutes after the trading day's midnight, and can be up to `opensMinute() + 1440`; update its docblock.
- **Peaks:** a peak's `at` earlier than `opens` is on the trading day's next calendar day (+1440). So `00:30` in a mamak opening at 06:00 is minute 1470. This holds wherever `at` is used: the intensity table, validation that a peak lies inside trading hours (if there is any), and the `archetypes` display, which prints clock times modulo 24 h.
- **Orders:** `business_date` is the **trading day**, the date the outlet opened for that day's trading. `placed_at` is that date's midnight in the outlet's timezone plus the drawn seconds, so it can fall on the next calendar date. `order_ref` keeps using `business_date`. Stream keys are unchanged (`orders:{outlet_ref}:{business_date}`), and the weekday weight is the trading day's.
- **outlets.jsonl:** `trading_hours[].closes` is written as a clock time (`"06:00"`). A `closes` earlier than or equal to `opens` means the next day. State this in the plan's format section.
- **Verification:** replace "business_date equals placed_at's local date" with "placed_at lies inside the outlet's trading window that starts on business_date": from `opens` on `business_date` to `closes` (+1 day when `closes ≤ opens`). `opens`/`closes` come from the outlet's `trading_hours` for that weekday. It must still reject an order whose `business_date` doesn't match its window.
- **Plan wording** (`plan.md`, orders.jsonl bullets): "`business_date` is the outlet's trading day: the date its trading hours began. With hours that end after midnight, an order placed after midnight carries the previous date."

## 4. Four new Archetypes and their catalogues

The brands must be **fictional**: not the name of a real Malaysian chain. Check each one, and note in the notes file that you did. The catalogues are new files in `core/resources/catalogues/`. Each category needs at least 1.5× the items any Archetype asks of it, with realistic MYR price bands. Tune `average_ticket` so that the solved basket λ falls between about 0.3 and 3. Note the λ for each.

| Archetype | `restaurant_type` | Outlets | Revenue / outlet / month | Ticket | Hours | Peaks (at, weight) | Busier days | Order types | Payments | Service charge | Tax | Menu |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `kopitiam` (renamed) | kopitiam | 1 | unchanged | unchanged | unchanged | unchanged | unchanged | unchanged | unchanged | unchanged | unchanged | `malaysian-kopitiam`, unchanged |
| `cafe` | cafe | 1 | 150,000 | ~55 | 08:00–18:00 | 09:30 0.8, 12:30 1.0, 15:30 0.45 | Sat/Sun ~1.5, Mon ~0.7 | dine_in 0.8, takeaway 0.2 | card 0.6, ewallet 0.3, cash 0.1 | 10% dine_in | 6 | `cafe`: Brunch 6, Pastries 4, Coffee 6, Tea & Others 4 |
| `bubble-tea` | bubble_tea | 1 | 90,000 | ~20 | 10:00–22:00 | 13:00 0.7, 16:00 1.0, 20:30 0.8 | Fri–Sun ~1.2–1.3 | takeaway 1.0 | ewallet 0.6, card 0.25, cash 0.15 | none (percent 0, no order types) | 0 (below the SST threshold) | `bubble-tea`: Milk Tea 6, Fruit Tea 5, Brown Sugar 3, Snacks 2 |
| `family-restaurant` | family_restaurant | 5 | 350,000 | ~85 | 10:00–22:00 | 12:30 0.9, 19:30 1.3 | Sat/Sun ~1.35 | dine_in 0.85, takeaway 0.15 | card 0.55, ewallet 0.3, cash 0.15 | 10% dine_in | 6 | `family-restaurant`: Rice 7, Noodles 6, Western 5, Sides 5, Drinks 5, Desserts 2 |
| `mamak` | mamak | 1 | 250,000 | ~22 | 06:00–06:00 (24 h) | 07:30 0.6, 13:00 0.9, 20:30 1.0, 00:30 1.0; base ~0.15 | Fri/Sat ~1.2–1.3 | dine_in 0.75, takeaway 0.25 | cash 0.45, ewallet 0.35, card 0.2 | none | 6 | `mamak`: Roti 6, Rice 5, Noodles 4, Tandoori 2, Drinks 7 |

If a value here makes λ fall outside about 0.3–3, or breaks validation, adjust the ticket and note why. Don't change the format to fit.

## Tests

- Rename the existing tests to `kopitiam`. They must still pass, the snapshot test included.
- **Every bundled Archetype:**
  - 28 days ending 2026-11-30, seed 42;
  - `Reader->verify()` passes;
  - the mean collected ticket is within ±10% of `average_ticket`;
  - revenue per outlet-day is within ±10% of `monthly × 12 / 365`;
  - every menu item sells at least once.
  
  Use a dataset over `Archetype::available()`, so the next Archetype is covered without a new test.
- **Mamak:**
  - some orders are placed between 00:00 and 06:00 local, and each carries the previous calendar date as `business_date`;
  - the hours 00:00–02:00 have more orders than 03:00–05:00;
  - `verify` rejects an order whose `business_date` is moved to `placed_at`'s calendar date (re-hash the file, so only the window check catches it).
- **Archetype validation:**
  - `restaurant_type` missing, or an unknown value;
  - hours with `closes == opens` are accepted as 24 h;
  - a peak before `opens` maps to the next day.
- **`archetypes` command:** lists all five, with `Restaurant type` and the mamak's hours shown as `06:00–06:00`.

## Done when

- `cd tools/tenant-generator/core && vendor/bin/pest` and `cd tools/tenant-generator && vendor/bin/pest` both pass, with no deprecation output.
- `php tools/tenant-generator/tenant-generator archetypes` shows five columns that fit a 200-column terminal. If they don't fit, note it rather than truncate the values.
- `generate` and `verify` pass for each Archetype, 7 days, anchor 2026-11-30. Note each run's summary line in the notes file.
- `plan.md`, the README and the notes file all use the new names, with no `casual-dining-kl` left (`grep -r casual-dining-kl tools docs/plans/tenant-generator` is empty, except the log and slice 1's historical map).

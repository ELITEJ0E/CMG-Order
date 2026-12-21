# Slice 1b notes (worker)

Read with [slice-1b-archetypes.md](slice-1b-archetypes.md) after a compaction, before any code.

## Decisions
- `Archetype::RESTAURANT_TYPES` holds the five types. The Reader (Manifest::fromArray) requires `tenant.restaurant_type` as a lower-case snake_case string but does not check it against that list, so a later 0.x with more types stays readable.
- `Schema::TENANT` gives the manifest tenant key order; Manifest::fromArray builds `tenant` from it.
- Hours: `closes <= opens` → closes + 1440 (equal = 24 h). Peak `at < opens` → at + 1440. Added: a peak must lie inside trading hours after that mapping (it used to be unchecked); otherwise a peak before opening would silently land outside the day.
- placed_at = business date's local midnight + drawn seconds, as elapsed time (setTimestamp), per the slice map. Verification's window is measured the same way (midnight + opens / closes minutes). Same as clock time in any zone without a DST change; elapsed time keeps placed_at monotonic in the drawn seconds.
- outlets.jsonl `closes` written modulo 24 h.
- `archetypes` command: 'Restaurant type' first row; mixes print whole percents with `%` in the row label (`Payments %`); `Menu` split into `Catalogue` and `Menu items`; `Categories` one per line (multi-line cell); `Busiest day` lists every tied day (`Sat, Sun`); clock times modulo 24 h; a footnote explains closes ≤ opens. Widest line 193 characters (was ~252 before these changes).
- Kopitiam: parameters unchanged. Its regenerated manifest differs from slice 1's only in archetype name/sha256, tenant_ref and restaurant_type: the four data files hash exactly as before.
- Core has no Pint of its own: ran the CLI's `vendor/bin/pint` over core/src and core/tests (as slice 1 did).
- notes-slice-1.md line 36: the old Archetype name replaced with "kopitiam (renamed in slice 1b)", so the done-when grep is clean.

## Brand names (fictional; checked 2026-12-02)
Web search for each name with "Malaysia" and its restaurant type: no Malaysian chain or restaurant of that name found.
- cafe: **Tiga Daun Coffee** (nearest hit: Tigabatu, a Bukit Damansara restaurant; different name).
- bubble-tea: **Boba Lagoon** (nearest: a "Blue Lagoon" flavour at Like Tea).
- family-restaurant: **Meja Panjang** (nearest: Meja @ Sunway Velocity; different name).
- mamak: **Restoran Sri Lampu** (none).
- Rejected: "Lantern & Loaf" (too close to The Loaf, a real Malaysian bakery chain), "Dapur Lima Saudara" (Dapur Minang Lima Saudara exists in Bandung).

## λ per Archetype (seed 42; seeds 1/7/42/99/2026/123456 range)
No ticket needed adjusting.
- bubble-tea: λ 0.55, μ RM 10.68 (0.40 – 0.62)
- cafe: λ 1.70, μ RM 14.70 (0.99 – 1.81)
- family-restaurant: λ 1.66, μ RM 22.94 (1.66 – 2.65)
- kopitiam: λ 2.24, μ RM 9.49 (1.16 – 3.19)
- mamak: λ 1.38, μ RM 7.19 (1.38 – 3.06)

## 28 days to 2026-11-30, seed 42
| Archetype | mean ticket vs target | collected / outlet-day vs target | items sold | lines/order |
|---|---|---|---|---|
| bubble-tea | RM 19.73 vs 20.00 (−1.3%) | RM 2,938.53 vs 2,958.90 (−0.7%) | 16/16 | 1.45 |
| cafe | RM 53.72 vs 55.00 (−2.3%) | RM 4,883.06 vs 4,931.51 (−1.0%) | 20/20 | 2.38 |
| family-restaurant | RM 85.16 vs 85.00 (+0.2%) | RM 11,421.02 vs 11,506.85 (−0.7%) | 30/30 | 2.50 |
| kopitiam | RM 41.62 vs 42.00 (−0.9%) | RM 5,897.72 vs 5,917.81 (−0.3%) | 20/20 | 2.74 |
| mamak | RM 21.91 vs 22.00 (−0.4%) | RM 8,246.11 vs 8,219.18 (+0.3%) | 24/24 | 2.10 |

## generate + verify, seed 42, anchor 2026-11-30, 7 days (all verify: valid)
- kopitiam: 997 orders (980 completed, 17 voided), collected MYR 40,919.19, MYR 5,845.60 per outlet-day, mean ticket MYR 41.75
- cafe: 634 orders (621 completed, 13 voided), collected MYR 32,153.33, MYR 4,593.33 per outlet-day, mean ticket MYR 51.78
- bubble-tea: 1048 orders (1036 completed, 12 voided), collected MYR 20,328.80, MYR 2,904.11 per outlet-day, mean ticket MYR 19.62
- family-restaurant: 4816 orders (4712 completed, 104 voided), collected MYR 399,323.75, MYR 11,409.25 per outlet-day, mean ticket MYR 84.75
- mamak: 2674 orders (2630 completed, 44 voided), collected MYR 57,828.96, MYR 8,261.28 per outlet-day, mean ticket MYR 21.99

## Line numbers (after Pint)
- core/src/Archetype/Archetype.php: RESTAURANT_TYPES 23; closes + DAY_MINUTES 138; peak at + DAY_MINUTES 145; restaurantType() 239; closesMinute() 321.
- core/src/Format/Verification.php: tradingHours() 224; checkTradingWindow() 270.
- core/src/Format/Schema.php: TENANT 24, WEEKDAYS 33, CLOCK_TIME 36. Manifest.php: restaurantType() 173, tenant() 226.
- core/src/Generation/DayOrders.php: placed_at = midnight + seconds, 74–75.

## Tests added
- core/tests/BundledArchetypesTest.php: dataset over Archetype::available(); 28 days streamed through the Reader (decoding every order of all five at once ran out of 128 MB).
- core/tests/TradingPastMidnightTest.php: the mamak.
- ArchetypeTest: restaurant_type missing/unknown, badly formed or missing closes, peaks outside hours, closes < opens, closes = opens, a peak before opens. `editedArchetype()` in tests/Pest.php now also takes an array of search => replace.
- ReaderTest: manifest tenant order, missing restaurant_type, bad trading_hours clock, an order outside the window.
- CLI ArchetypesCommandTest: all five, Restaurant type, `06:00–06:00`, `07:30 13:00 20:30 00:30`.

Final: core 110 passed, CLI 12 passed, no deprecation output.

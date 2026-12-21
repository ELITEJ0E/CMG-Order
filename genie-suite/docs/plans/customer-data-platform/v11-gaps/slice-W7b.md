# Slice W7b: Day Parts on v1.1's hours (slice map)

Plan: [plan.md](./plan.md), the log of 2026-12-08. The user (2026-12-08): "follow v1.1's hours". W7 renamed the Day Parts' labels to v1.1's (Evening, Late night; keys `dinner`, `supper` unchanged) and left the hours ours.

## The hours

| Day Part (key) | Ours now | v1.1 (`data.js` `behaviour.dayparts`) | To build |
|---|---|---|---|
| Breakfast (`breakfast`) | 05:00–11:00 | 07:00–11:00 | 07:00–11:00 |
| Lunch (`lunch`) | 11:00–15:00 | 11:30–15:00 | **11:00**–15:00 |
| Tea (`tea`) | 15:00–18:00 | 15:00–17:00 | 15:00–17:00 |
| Evening (`dinner`) | 18:00–22:00 | 17:00–21:00 | 17:00–21:00 |
| Late night (`supper`) | 22:00–05:00 | 21:00–close | 21:00–**07:00** |

v1.1 leaves two spans in no Day Part: 11:00–11:30, and from close to 07:00. Every order needs one, so the build gives 11:00–11:30 to Lunch and close to 07:00 to Late night (an order after midnight is the night's, as now). That departure gets a row in `../deviations.md` (call, W7b). Keys stay (`dinner`, `supper`): stored Segment rules and the warehouse use them.

The trading day starts when Breakfast starts: it moves from 05:00 to 07:00 wherever the CDP counts from it (the habits heatmap's first row, the order list's time-of-day sort, `hours.ts`).

## Where the hours live (change every one)

- **dbt:** `data-pipeline/dbt/cdp/macros/cdp.sql:50-65` `cdp_day_part` (the docblock too). The unit test of `cdp_member_daily` that splits visits by Day Part (`_cdp__unit_tests.yml`, `cdp_member_daily_splits_visits_by_day_part_in_malaysian_time`), and any other unit test with a time on a boundary. `data-pipeline/README.md` if it states the hours.
- **CDP, PHP:**
  - `apps/cdp/app/Segments/DayPart.php` (the docblock at :7-9, the SQL at :41-45);
  - `app/Customer/Orders/OrderColumn.php:129` (the time-of-day sort from 05:00);
  - `app/Analytics/OrderingHabits.php:41` (the trading day from 5am) and :284;
  - `PosOrder.php` and `OrderLedger.php` if they hold hours (grep `dayPart`).
- **CDP, JS:** `resources/js/hours.ts` (:5, :10, :19, :61: the bands, the day's first hour, the band tips) and `WeekdayHourHeat.vue` if it hard-codes 05.
- **Glossary:** `apps/cdp/CONTEXT.md`'s Day Part entry.
- **UI harness seed:** `apps/cdp/tests/ui/database.php:899-905`.
- **Tests:**
  - `tests/Feature/Transactions/TransactionsTest.php:224` (the boundary times);
  - `tests/Feature/Analytics/OrderingHabitsTest.php`;
  - `tests/Feature/Segments/SegmentFactsTest.php` (the day part tests);
  - any UI spec that reads an hour band or the heatmap's first row.

## Leave alone

- The Campaign builder's own day part windows (`app/Campaigns/Builder/CampaignPlan.php:25-29`, `resources/js/campaignBuilder.ts:370-374`). They are already v1.1's `campaigns-data.js` windows for sending, a separate list.
- Messaging Rules' quiet hours.

## Checks

- Pest, serially, for the touched files.
- The dbt unit tests against the harness warehouse: `DBT_CDP_WAREHOUSE_DATABASE=genie_cdp_warehouse_ui`, `--target-path` outside the repo, with main's `data-pipeline/.env` and `data-pipeline/dbt/.env` sourced.
- `pnpm types:check`, `pnpm lint:check`, Pint, and the full `pnpm test:ui`.

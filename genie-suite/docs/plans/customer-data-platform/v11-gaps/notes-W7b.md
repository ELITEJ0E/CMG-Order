# W7b notes (Day Parts on v1.1's hours)

Hours to build: Breakfast 07–11, Lunch 11–15, Tea 15–17, Evening (`dinner`) 17–21, Late night (`supper`) 21–07. Trading day starts 07:00.

## Places (status)
- dbt macro `cdp.sql:50-65` + `_cdp__models.yml:38-42` + README:211 + unit test `cdp_member_daily_splits_visits_by_day_part_in_malaysian_time` (~1288).
- PHP: DayPart.php (docblock, sql), OrderColumn.php:129-134 (comment misplaced above Member line: move it), OrderingHabits.php:41-42.
- PosOrder/OrderLedger: no hours (checked).
- JS: hours.ts. WeekdayHourHeat.vue: no hard-coded hour (checked).
- CONTEXT.md:128; tests/ui/database.php:899-905.
- Tests: TransactionsTest:222-233 (05:00/06:00 now Late night: re-time). Filter dataset (HH-200 20:00 dinner, MP_300 23:00 supper) unaffected. OrderingHabitsTest: no 5/6 hour cells; line 209 test (1am only) could move to 6am to pin the new start. SegmentFactsTest: no hours. dbt profile unit test (main_day_part lunch): unaffected (19:00/20:00 still dinner).

## Progress
- Done: dbt macro/docs/README/unit test; DayPart.php; OrderColumn sort (7 hours, comment moved under DayPart); OrderingHabits DAY_START 7; hours.ts; CONTEXT.md; ui seed.
- Tests: TransactionsTest sort test re-timed + new boundary test ('each Day Part starts on its hour...'); OrderingHabitsTest new test (6am closes the night, quietest 13 at OUT-4).
- Next: deviations row, then checks.
- Deviations row added. Checks so far: Pest (Members, Segments, Transactions, Analytics dirs: 483 passed), Pint, types, lint pass; dbt unit 36/36 PASS (target /tmp/w7b-dbt-target, db genie_cdp_warehouse_ui). Next: full pnpm test:ui.
- pnpm test:ui full: 564 passed, 27 skipped, exit 0. All checks done.

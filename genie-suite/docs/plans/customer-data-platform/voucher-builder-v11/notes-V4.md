# V4 notes (worker)

Read slice-V4.md and this after a compaction, before any code.

## Calls (mine, on top of the map)
- Holiday rule is per holiday, not per day: a holiday counts when its own states are 9+ of 16 (a national one, `states` [], is 16). Per day (union) would make 2026-02-01 count (Thaipusam 8 + Federal Territory Day 3 = 9 states), against the map's expectation and the decision's wording ("holidays kept in at least 9 of the 16 states").
- Migration: a draft with only one of starts_at / ends_at loses it (no window can be made of half).
- Contract: v0.26 (V11 took v0.25), not the map's v0.25.
- `times` cast is a custom `App\Customer\Vouchers\TimeWindows` (CastsAttributes + ComparesCastableAttributes): jsonb reorders keys (`ends_at` first), and the `array` cast compares with `===`, so a resave of the same times would log a change. Reads back `{starts_at, ends_at}`.
- `daysText` returns "Every day" for all 7 (v1.1 `dayText`); also affects the Change Log's weekdays text.
- A stored Voucher with times and no days shows Set with all 7 days chosen; with days and no times, one 12am–midnight window.
- Server: no "at least one day" rule (days empty = every day, as before); the client says v1.1's "Choose at least one day." under Set.
- The window overlap rule applies to drafts too (the builder always sends whole windows).
- TimeField gains `until` (no 12am, ends on 24:00 "midnight"), `short` (v1.1 `hm` labels) and `wide` (176px, v1.1 `w-s`).
- Layout: `.time-windows` / `.time-window` in components.css (v1.1 `.frow`, 14px gap, flex-end).
- Deviations: row 82 (one window, no holidays) replaced by a Not on Public Holidays row for the 9-of-16 rule. ADR-041 §1 amended 2026-12-12. plan.md Handoff: contract line says V4 made it v0.26.
- Journey: new V4 test (Add Time to 3, Remove, overlap error, midnight, holidays; Summary, Wallet, Review, Terms, Edit Terms); the Limits journey now uses `days-N` chips and expects `Mon, Tue, 2pm–5pm`.
- Migration file: `2026_12_12_000001_voucher_time_windows.php`; test in VouchersTest runs down()/up() inside the test transaction.

## Signatures
- `Terms::__construct(..., ?array $times = null, ..., bool $notOnPublicHolidays = false)` (times in place of startsAt/endsAt; notOnPublicHolidays last).
- `Terms::notApplicable(Order, CarbonInterface $at, PublicHolidays $holidays, bool $withPromotions = true)`.
- `PublicHolidays::isVoucherHoliday(CarbonInterface $day): bool`, const `VOUCHER_HOLIDAY_STATES = 9`; singleton in AppServiceProvider.
- `NotApplicable::PublicHoliday = 'public_holiday'` (after Expired).
- TS: `VoucherTimeWindow`; vouchers.ts `timeText`, `windowsText`, `hoursText`, `whenText(terms)` (days/times/not_on_public_holidays); voucherReview.ts `timesBad` (buildWhen removed).

## Status
- [x] PublicHolidays moved to App\Customer, isVoucherHoliday, singleton, arch ignoring, Events/EventsTest imports
- [x] migration (times, not_on_public_holidays)
- [x] Terms / Voucher / NotApplicable / Wallet / VoucherHolds
- [x] SaveVoucherRequest
- [x] consumer resources, controller doc, contract v0.26, openapi
- [x] frontend: types, vouchers.ts helpers, TimeField until, Edit.vue, BuilderSummary, Show, Index, Draft, voucherReview, changes.ts
- [x] docs: deviations, ADR-041 amendment, plan Handoff
- [x] tests: Pest (VouchersTest, Consumer VouchersTest, EventsTest, ChangeLogWritersTest, migration), Vitest, journey
- [x] runs: composer test, pint, pnpm test, types, lint, build, journeys

## Results (2026-12-12)
- composer test: 1848 tests, 1845 passed, only the 2 known CheckDemoTenant arch failures. First run also failed the migration test: Eloquent caches a model's columns for its guarded check, so after an earlier test a guarded create dropped `starts_at`; the test now creates its old-shape rows inside `Voucher::unguarded`.
- ContractTest 17/17 after `scramble:export --api=consumer`.
- Vitest 109/109; types, lint, build clean; journeys vouchers 23/23.

## Verifier follow-ups (2026-12-12)
- Invalid states as v1.1: the builder's preview has `days: []` (not null) under Set Days and Times with no day chosen. `hoursText` reads [] as the times alone (Summary, Review), null as every day. `walletTerms` leaves days and times out while days are [] or `timesBad` (v1.1 `wTerms`). `timesBad` moved from voucherReview.ts to vouchers.ts (walletTerms needs it; voucherReview imports vouchers).
- Save as Draft with times that overlap or end before they start saves (v1.1 `saveAsDraft`). `vouchers.times` keeps only a When a Voucher could have, so such a draft has days and times null and keeps `{days, times}` as sent in `vouchers.draft.when` (`SaveVoucherRequest::unfinishedWhen`, `draftState`; controller `draftState` passes `when`; TS `VoucherDraftState.when`). Edit.vue starts its form from `draft.when`, and Draft.vue reads its terms through it, so the Schedule row is missing and Step 3 shows the error. Create still refuses. A finished save clears it.
- No day chosen is not kept by a draft: the server can't tell it from no days (= every day), which the coordinator asked to keep; a reopened draft shows all 7 days, as a stored Voucher with times and no days does.
- Layout: `.time-window > .fld` 176px (v1.1 `w-s`); `.time-window` max-width 440px, so Remove wraps below the two fields at 1440 and sits beside Until on a phone (v1.1 screens). TimeField's `wide` prop is gone: `.dd-trig { width: 100% }` overrode its Tailwind width, so the field was content-sized.
- Locked Rules: v1.1 keeps When fixed after issue (not editable in `voucher-terms.html`), as the server does (D9). The When row stays in the rail; new deviation row "Edit Terms: Locked Rules" (our rail lists every term D9 fixes).
- Deviations' holiday row reworded: still applies on a holiday kept in fewer than 9 states.
- Pest: `tests/Feature/Vouchers/TermsWhenTest.php` (window edges, 24:00, next day; 9 vs 8 states and two holidays making 9, from a temp file; MYT is UTC+8, so Christmas runs 24 Dec 16:00Z to 25 Dec 16:00Z, and a Monday 00:00–01:00 window from Sunday 16:00Z). `VoucherDraftsTest`: the unfinished When test.
- Results: composer test 1852, 1849 passed, the 2 known arch failures only; pint clean; Vitest 110; types, lint, build clean; journeys vouchers 23/23.

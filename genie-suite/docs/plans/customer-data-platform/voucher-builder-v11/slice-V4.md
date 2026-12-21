# Slice V4 map: When It Can Be Used (Add Time, Not on Public Holidays)

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. Paths are under `apps/cdp/` unless they start with `docs/`. P/ is the read-only prototype (`docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`). Read `plan.md` (Handoff, Log) and `notes-V3.md` first. Keep `notes-V4.md` beside this file.

## Requirement

v1.1's When It Can Be Used: Any Time, or one set of days with up to three time windows (Add Time), plus Not on Public Holidays. These are terms, fixed after the first issue. `Terms::notApplicable` checks them when a copy is held, and the Wallet uses the same check. The holiday source is decided (plan.md Handoff): Malaysia's national public holidays, a list in the CDP's code, updated yearly.

## v1.1 (P/voucher-builder.html unless named)

- :52-54 `DAYS=['Mon'..'Sun']`, `TIMES` every 30 min from 0 to 1440. **One set of days shared by every window** (not days per window).
- :20 defaults when timed: `days:[0..4]` (Mon–Fri), `wins:[[840,1020]]` (2pm–5pm), `noPH:false`.
- :280 tabs `Any Time` / `Set Days and Times`.
- :281 day chips (`mpills`/`mchip`).
- :282-283 each window is a row: `From` (12am…11:30pm) and `Until` (12:30am…`midnight`), clock-icon dropdowns. Each row has a `Remove` button (`btn danger sm`), shown only when there are 2+ windows.
- :284 `Add Time` (`btn sec sm`, plus icon), shown while there are fewer than 3 windows. :558 a new window starts 60 min after the last one ends (at most 11pm) and lasts 2h (at most to midnight).
- :285 checkbox `Not on Public Holidays`. It sits **outside** the timed block, so it also shows under Any Time.
- :174 errors: `Choose at least one day.` (days); `End time must be after start time, and times can't overlap.` (wins).
- :55-68 texts:
  - `hm`: "2pm", "2:30pm", "midnight".
  - `dayText`: "Every day", or runs like "Mon–Fri", "Mon, Tue".
  - `winText`: "all day" for one 0–1440 window; otherwise the windows joined with " and ".
  - `whenText`: (`dayText`, `winText`) or "Any time", then ", not on public holidays".
- Where the texts appear:
  - :311 Review `Schedule` = `validText()+', '+whenText()`.
  - :469 Summary rail Schedule sub = `whenText()` (or "Any time").
  - :442 Wallet card terms: days and windows only. No holidays.
- `voucher-model.js:103,113` the voucher page's Terms row `When`, `x.when || 'Any time'`. `:155` All Vouchers column `Days and Times`.
- `voucher-terms.html:89` Edit Terms has no When row (a term, locked).
- `voucher-data.js:196-206` HOLIDAYS is a "national list" that includes Deepavali (15 of 16 states) and its Monday replacement ("in most states").
- Not built in v1.1: `blackout` (:585 has no UI) and `closedDuring` (:113 is unused). Leave both out.

## Ours today

- **Storage:** columns `days` jsonb (ISO 1–7), `starts_at` / `ends_at` `time` (`database/migrations/customer/2026_10_28_000004_create_voucher_tables.php:39-41`).
  - `Voucher.php`: `TERMS` :69, casts :106, `startsAt`/`endsAt`/`timeOfDay` accessors :112-140, `terms()` :147-170.
  - `Terms.php`: ctor :47-52, `withDays` :67-76, `notApplicable` :124-142, `toArray` :153-176, `inHours` :184-196.
- **Check:** callers of `notApplicable` at `Wallet.php:48,52` and `VoucherHolds.php:93,96`. Constructors at `Wallet.php:18` and `VoucherHolds.php:41`.
- **Request:** `Http/SaveVoucherRequest.php` rules :95-98, message :142, `voucherAttributes` :193-195.
- **Edit.vue** (`resources/js/pages/Vouchers/Edit.vue`):
  - form :129-131; `when` / `timed` :252-262; preview :368-370; summary `When` :423; `whenText` :445-451;
  - `STEP_OF` :487; step-2 checks :541-547; Review Schedule :652-658; transform :706-709;
  - template :970-990 (day checkboxes; `TimeField` From/Until with an "Any time" unset); `WalletPreview` :1106.
- **Duplicated hours text** (one window, "14:00–17:00"):
  - `vouchers.ts`: `walletTerms` :127-131, `daysText` :254, `whenText` :272-275, `termsText` :286;
  - `components/vouchers/BuilderSummary.vue:92-94`;
  - `pages/Vouchers/Show.vue:444-445,458`;
  - `pages/Vouchers/Index.vue:168` (uses `whenText`).
- **Types:** `resources/js/types/cdp.ts:717-721` `VoucherTerms`.
- **Time picker:** `components/form/TimeField.vue` lists 00:00–23:30 and has no midnight. `messaging.ts:36` `shortClockText` is v1.1's `hm` ("2pm").
- **Change Log:** `resources/js/changes.ts:180-182` (`voucher.days` / `starts_at` / `ends_at`). Written by `VouchersController::LOGGED` (= `Voucher::TERMS`), `Http/VouchersController.php:55`.
- **Consumer API:**
  - `Consumer/Http/WalletVoucherResource.php:74-79` and `ShopRewardResource.php:99-104` (`days`, `starts_at`, `ends_at`);
  - `Consumer/Http/VouchersController.php:68` (lists the reasons);
  - `NotApplicable.php:16-17` `OutsideHours`.
- **Holidays already exist:** `app/Home/PublicHolidays.php` reads `resources/holidays/my-2026.json` and `my-2027.json` (gazette, by state, `provisional`).
  - It is used by `app/Home/Events.php:24` (Home, Calendar).
  - `tests/Feature/Home/EventsTest.php:121-137` fails from 1 Oct when next year's file is missing. That is the yearly update.

## Calls made (the builder's; change only with a reason in notes)

1. **One holiday list.** Move `App\Home\PublicHolidays` to `App\Customer\PublicHolidays`, beside `BusinessDay`. The Customer API keeps its own code (ADR-025); Home reads it.
   - Add it to the `ignoring` list in `tests/Arch/CustomerApiTest.php:52-63`.
   - Update `Events.php` and `EventsTest.php` imports.
   - Add `public function isVoucherHoliday(CarbonInterface $day): bool`. It reads one year's file once per instance and is bound as a singleton.
   - A missing year means no holidays. EventsTest's yearly test guards that.
   - Do not write a second list.
2. **Which days count:** a day kept in most states, 9 or more of the 16. That matches v1.1's sample (Deepavali and its replacement count), and the rule is the same for every outlet (the CDP has no outlet states). See Q1.
3. **Storage** (a migration in `database/migrations/customer/`, dated after the newest file there):
   - add `times` jsonb, nullable: a list of `{starts_at, ends_at}` `HH:MM`, sorted by start. `ends_at` may be `24:00` (midnight). `null` means all day.
   - add `not_on_public_holidays` boolean, default false.
   - copy each Voucher's one window: `times = [{starts_at: to_char(starts_at,'HH24:MI'), ends_at: …}]` where both are set.
   - drop `starts_at` and `ends_at`.
   - add a check: `times is null or (jsonb_typeof(times)='array' and jsonb_array_length(times) between 1 and 3)`.
   - `down()` puts the first window back.
   - `days` is unchanged, and stays `null` for every day.
   - Run it on the test databases only, not on the dev database.
4. **Terms:**
   - replace `startsAt` / `endsAt` with `?array $times`; add `bool $notOnPublicHolidays = false`, in `withDays` and `toArray` too.
   - `notApplicable(Order $order, CarbonInterface $at, PublicHolidays $holidays, bool $withPromotions = true)`. The holidays argument is required, so no caller can skip the check. Wallet and VoucherHolds inject it.
   - Order of checks: NotYetValid, Expired, **PublicHoliday**, OutsideHours, …
   - `inHours`: the day matches, and the time is in any window, where `starts_at <= H:i < ends_at`.
   - Remove the `timeOfDay` accessors. Cast `times` as `array`.
5. **NotApplicable:** add `case PublicHoliday = 'public_holiday'` ("Not on public holidays, and today is one."). The customer is told why, rather than seeing `outside_hours`.
6. **SaveVoucherRequest:**
   - rules: `times` nullable|array|max:3; `times.*.starts_at` `date_format:H:i`; `times.*.ends_at` `regex:/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/`; `not_on_public_holidays` boolean.
   - `after()` adds `times`: "End time must be after start time, and times can't overlap." when a window ends at or before its start, or two windows overlap.
   - Saving sorts the windows, and turns a single 00:00–24:00 window into `null`.
   - Drop the `starts_at` / `ends_at` rules and the `ends_at.after` message.
7. **Edit.vue**, v1.1 :280-285:
   - Days become `ChoiceChips` (V3's tiers pattern), `test-id="days"`.
   - Each window is two `TimeField`s with no "Any time" unset, plus Remove (2+ windows) and Add Time (fewer than 3), using v1.1's defaults and add rule.
   - Switching to Set Days and Times starts on Mon–Fri and 2pm–5pm when nothing is stored.
   - A stored Voucher with days but no hours shows one 12am–midnight window.
   - `Not on Public Holidays` is a `.chk` checkbox outside the timed block.
   - Client errors use v1.1's two messages, under the keys `days` and `times`. Drop "Enter both times, or neither." and "Choose the days, the times or both…".
   - In `STEP_OF` and the Review `miss`, replace starts_at/ends_at with `times` and `not_on_public_holidays`.
   - `TimeField`: add an `until` prop that drops 00:00 and lists `24:00` as "midnight". Use labels with `shortClockText`, as v1.1's `hm`.
8. **One text helper** in `vouchers.ts`:
   - `windowsText(times)`: "2pm–5pm and 7pm–9pm", or "all day".
   - `whenText(terms)`: "Mon–Fri, 2pm–5pm", or "Any time", then ", not on public holidays".
   - `walletTerms` uses days and windows only, as v1.1 :442.
   - Use them in Edit.vue :445, BuilderSummary :92, Show.vue :444, Index.vue :168 and `termsText`. This replaces the 6 copies.
9. **Change Log** (`changes.ts`):
   - add `voucher.times` (a new `times` kind, formatted with `windowsText`; none means "All day");
   - add `voucher.not_on_public_holidays` (bool words "Not on public holidays" / "Public holidays too");
   - **keep** the `voucher.starts_at` / `ends_at` labels so old entries still read.
10. **Consumer API (contract v0.25):**
    - Wallet and shop terms keep `days`, replace `starts_at` / `ends_at` with `times` (list or null), and add `not_on_public_holidays`. New reason `public_holiday`.
    - This changes the shape the app reads (see Q2).
    - Update the PHPDoc on both resources and `Consumer/Http/VouchersController.php:68`.
    - Then run `php artisan scramble:export --api=consumer` (`tests/Feature/Api/ContractTest.php:71`).

## Docs

- `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`:
  - header :1 → v0.25;
  - a changelog line above :40, in its style ("A field replaced, a field and a reason added; breaking for a backend reading `starts_at`");
  - §3.5 :280-281;
  - §3.7, the shop's terms (grep `days`).
- The POS contract does not read Voucher hours: no change.
- `docs/plans/customer-data-platform/deviations.md:83`: remove the row (now as v1.1). If Q1 lands on another rule, add a short row for it.
- `docs/adr/041-discount-and-cash-vouchers.md`: a dated amendment line (2026-12-1x): up to three windows a day and not on public holidays, both checked at hold.
- `plan.md` Handoff: add V4's contract change to "the app team needs to know".

## Tests to extend

- `tests/Feature/Vouchers/VouchersTest.php`:
  - `teaTime()` :34-50 → `'times' => [['starts_at'=>'14:00','ends_at'=>'17:00']]`;
  - the saved and empty cases :91-127;
  - the error dataset :145-147: overlap, an end before its start, 4 windows, `24:00` accepted, all-day saved as null, `not_on_public_holidays` saved.
- `tests/Feature/Consumer/VouchersTest.php`:
  - the hold dataset :255-258 'another time' → `times`; add 'second window' (held in the 2nd window) and 'public holiday' → `public_holiday`.
  - Bind `PublicHolidays` to a temp folder as `EventsTest.php:38` does, or use the real file on 2026-12-25.
  - the Wallet test :181-244: `$afternoon` → `times`; assert `times` and `not_on_public_holidays` in the JSON.
- `tests/Feature/Home/EventsTest.php`: imports only, and a test for `isVoucherHoliday`: Deepavali 2026-11-08 is true, Thaipusam 2026-02-01 (8 states) is false.
- `tests/Feature/ChangeLog/ChangeLogWritersTest.php:56-80`: `loggedTeaTime` and the expected `times`.
- The migration: a stored one-window Voucher keeps its window. A test in `VouchersV2Test.php`, or with `artisan migrate` from before, as V3 did.
- `tests/ui/specs/journeys/vouchers.spec.ts`:
  - :181-183 and :203: day chips, so the Review now ends "Mon, Tue, 2pm–5pm".
  - a new journey: Add Time twice (Add Time hides at 3), Remove, an overlap error, Not on Public Holidays → Review Schedule, the Summary rail, the Wallet preview (no holidays), the saved Voucher's Terms `When`.
- Vitest, if a `vouchers.ts` spec exists: `windowsText` / `whenText`, including midnight and "all day".

## Checks

- Pint, `pnpm types:check`, `pnpm lint:check`, `pnpm test`, `composer test`. The 2 CheckDemoTenant arch failures are already on main.
- `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts`.
- The verifier: compare the Schedule step with v1.1 at 1440 and 390 (Any Time; Set with 3 windows; the error; the holiday box). The coordinator screenshots v1.1's Schedule step into `screens/` first.

## Open questions (default in force if unanswered)

- **Q1 (needs the user):** which days does "Not on Public Holidays" skip?
  - (a) days kept in every state (14 in 2026; misses Deepavali and New Year's Day);
  - (b) days kept in most states, 9+ of 16 (v1.1's sample: adds Deepavali, New Year's Day, Nuzul Al-Quran and the replacement days);
  - (c) by the outlet's state (no outlet states in the CDP yet).
  - Default **(b)**.
- **Q2 (tell the app team):** the Wallet's and shop's `starts_at` / `ends_at` become `times` in v0.25.
  - Keeping the old fields as the first window would mislead a backend about a Voucher with more than one window.
  - Default: replace them now, since the contract is a draft, as v0.21 did.

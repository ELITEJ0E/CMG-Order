# Feedback from the change tour

The user's decisions from reviewing the branch's changes in the CDP. Each item is decided and ready to build.

## 1. Remove Edit Details from the Member page

**Status:** built in 79760ff5. Its migration `2026_12_08_000001_drop_member_notes` is left pending on the shared `genie_cdp_customer` on purpose, because main still reads `members.notes`. Run it at MR !31's merge.

**Decision (user, 2026-12-08):** remove Edit Details and drop staff notes entirely.

**Why:** prototype v1.1 has no Edit Details. `member.html:276-284` shows Adjust Points and a More (⋯) menu with Change Tier, Do Not Direct Market, Replace Mobile Number and Anonymise. Name, Birthday and Email are read-only on the Profile card (`member.html:318-332`), and the prototype has no gender or notes field.

The page is left over from two decisions that no longer apply:
- Midfi decision M1, "Staff edit them in the CDP" (`archive/midfi-build/01-product.md:31`), which is archived.
- A hi-fi v1.0 row in `provisional.md`, which was removed on 2026-12-07.

In HITL 64 the user said "no edit member detail, if you check prototype" (`hitl-details.md:196`).

**Where each field goes now:**
- **Mobile number:** Replace Mobile Number, built in W6.
- **Name, email, birthday and gender:** members edit these themselves (`app/Customer/Members/SelfService.php:18`).
- **Staff notes:** dropped, because v1.1 has none.

**To change:**
- **The menu item:** remove Edit Details from the More menu (`resources/js/pages/Members/Show.vue:340-342`).
- **Routes and controller:** remove the `members.edit` and `members.update` routes (`routes/web.php:82-83`), and `MembersController::edit` and `update`.
- **Files to delete:** `pages/Members/Edit.vue`, `UpdateMember.php` and `Http/UpdateMemberRequest.php`. Only `MembersController` uses `UpdateMember`.
- **Staff notes:** take them off the Profile card (`Show.vue:433-435`). Also check where else they appear:
  - `Member.php`
  - `ExportMember.php`
  - `AnonymiseMember.php`
  - `MemberSeeder.php`
  - the `notes` column in `2026_10_21_000000_create_member_tables.php`, and its use in `2026_11_23_000003_anonymise_members.php`

  Dropping the column needs a migration on the shared database, so tell the user before you run it.
- **Tests:**
  - Remove `tests/Feature/Members/EditMemberTest.php`.
  - Update the references in `tests/ui/pages.ts`, `tests/ui/journeys/members.spec.ts` and `form-kit.spec.ts`.
- **Docs:**
  - `deviations.md`: remove row 17 (Edit Member's save bar) and the Edit Details wording in row 27.
  - `v11-gaps/members.md:76`: still says "Edit Details… stay as decided".
- **Keep the `members.edit` permission:** Do Not Direct Market, Replace Mobile Number and Add Member use it.
- **Check:** whether anything still needs the `#replace-phone` hash handling at `Show.vue:283-284`. It existed for the link on Edit Details.

Source: the tour's Ask Claude thread 4e32f964, on `/members/{id}/edit`.

## 2. One period filter and one date field for the Dashboard and the CDP

**Status:** built in W16 (b275e89b, ea498148, 2c24ebef, cf2cddde, c6cb8392, cce18b81), and W19 (84e6118b) checks the PHP and the TypeScript against one set of compare cases. DV-10 dropped.

**Decision (user, 2026-12-08):** the CDP uses the same Period and Compare filter as the Dashboard, shared through `@genie/ui`, and the same date field in table filters. The user found the CDP's "a lighter version" of both. This replaces the 2026-11-19 decision in `hifi-ui-plan.md:10` ("The Dashboard is not changed to share UI with the CDP") for these filters.

**Why:**
- **Prototype v1.1 already has the Dashboard's filter**, built from the Period and Comparison Guidelines:
  - `period-copy.js:61-72` lists the nine presets, with Last 28 Days as the default.
  - `shell.js:2576-2700` has Custom Range with From and To, Data available, Compare with Previous Period, Previous Year or Custom Range, and Match By.
  - Its page scopes: `live` shows both pills, `period` shows the dates only, and `state` and `fixed` show neither.
- **Where the gap came from:**
  - Midfi slice 12's D7: "The last 28, 91 or 364 days … No Month to date or custom range in this slice" (`archive/midfi-build/slices/12-customer-analytics.md:27`). It is archived.
  - The W2 notes (line 39): "the CDP has no custom range".
  - W14's proposed deviation DV-10 cites D7 and HITL 111. HITL 111's answer was "always follow prototype unless it is a deviation" (`hitl-details.md:679`), so DV-10 should be dropped.

**What the CDP lacks today:**
- **The period filter:** `components/analytics/PeriodPicker.vue`, two `ChoicePill`s over a copied `FilterPill`, used by 24 files. It offers Last 28, 91 and 364 Days, against the Dashboard's nine presets in groups. It has no Custom Range or From and To calendars, no Data available, no ‹ › stepping, and no draft with Cancel and Apply.
- **Compare:** Previous Period only. The Dashboard also has Previous Year, Custom Range and Match By (Day of Week or Exact Date).
- **The server:** `Period::of` accepts only `?period=28|91|364` (`DAYS`).
- **Table date filters:** `components/list/ColumnMenu.vue:150-170` and `@genie/ui` `ledger-table/LedgerFilterPopover.vue:86,96` still use a native `<input type="date">`, which W4 missed.

**To change:**
1. **Move the Dashboard's filter into `@genie/ui`** (e.g. `components/period-filter/`):
   - **What moves:** `PeriodFilter.vue`, `CompareFilter.vue`, `DateRangeFields.vue` and `FilterPill.vue`, and the libs `period-filter.ts`, `compare-filter.ts`, `date-range.ts` and `date-text.ts`, with their `*.test.ts`. All are under `apps/dashboard/resources/js/`.
   - **App-specific parts:** replace `@/i18n` and `usePeriodScope` with an injected scope: `today`, `earliest`, `todayTime`, `availableText`, `period`, `compare`, `mode`, `align`, `applyPeriod` and `applyCompare`.
   - **A compare-off option:** add a prop, for the `period` scope.
   - **CSS:** move the `.filter-period*` and `.filter-dates` rules from the Dashboard's `hifi.css:2935+` into the shared theme.
2. **The Dashboard:** point `components/page/PageFilters.vue:300-301` at the shared filter, through an adapter over `useDashboardFilters`. Nothing it does should change.
3. **The CDP's pages:**
   - Swap `PeriodPicker`'s pills for the shared filter, keeping its pinning, Export rows and notes.
   - Add a CDP scope composable. `today` is the as-of date, the last Closed Day (`FactsAsOf::latest`). `earliest` is the first POS Order (`firstOrderOn`, D12). Today's hover reads the sync time.
4. **The CDP's server:** take a start and end, plus compare and Match By, as the Dashboard does (ADR-008), in place of `?period=N` in `Period` and `AnalyticsPage`. Keep the cut at the first order. Intervals and trend points must handle a period of any length.
5. **The trading day:** the 07:00 start applies only where hours matter (Ordering Habits). Periods stay whole business days.
6. **Table date filters:** use `@genie/ui`'s `DateField` in `ColumnMenu.vue` and `LedgerFilterPopover.vue`.
7. **Docs:** drop DV-10 from W14's proposals and update `Period.php`'s D7 docblock.
8. **Tests:**
   - **CDP Feature:** `Analytics/*` (Lifecycle, MemberMeasures, MemberSlips, TrendPoints), `Vouchers/VoucherPerformance`, `VoucherPage`, `Loyalty/TierCounting` and `Export/WorkbookExport`.
   - **CDP UI:** `tests/ui/specs/measure.spec.ts`, for the period and compare test ids.
   - **The Dashboard:** the moved libs' tests, in their new place.

Source: the user, in the change tour (8 Dec).

## 3. A worker for the CDP's Excel exports on staging

**Status:** built in W15 (4820256f). Every CDP service also shares `storage/app/private` (`cdp_private_storage`), so the web container can serve an export the worker writes. It comes up with `docker compose up -d` at the next staging deploy. The Dashboard's `exports` has the same gap; the user, 2026-12-09: staging moves to object storage (MinIO) later.

**Decision (user, 2026-12-08):** add one.

**Why:** W3c (67a54d72) put the CDP's Excel export on its own `exports` queue connection (`apps/cdp/app/Export/BuildWorkbook.php:17`, `config/queue.php:61-65`). Dev starts a worker for it (`apps/cdp/composer.json:69`, `queue:listen exports`), but staging doesn't. `infra/docker/docker-compose.yml` runs only `cdp-queue` (default) and `cdp-customer-queue` for the CDP. The `exports` service there is the Dashboard's, with the Dashboard's `.env`. Once this branch deploys, a CDP Excel export would wait in the queue and never build.

**To change:**
- **The service:** add `cdp-exports` to `infra/docker/docker-compose.yml`, beside `cdp-queue` (`:519`).
  - **Base:** `<<: *cdp`, with `entrypoint: ["php", "artisan", "queue:work", "exports", "--sleep=1", "--tries=1"]` and the healthcheck disabled.
  - **Pattern:** the Dashboard's `exports` service (`:241-256`). The job sets its own timeout, under the connection's `retry_after` (`CDP_EXPORT_TIMEOUT` + 120).
- **The docs:** add it to the CDP's row in `infra/staging/README.md:9`, and to any list of the CDP's services there, such as the stop list in the schema-move section (`:107`).

## 4. The CDP's scheduler in dev

**Status:** built in W15 (4820256f). With no `onOneServer()`: :8002 is the lock, because `artisan serve --port` never moves and `--kill-others` stops a second checkout's group (`bin/dev` header; `slice-W15.md`).

**Decision (user, 2026-12-08):** start it with the CDP.

**Why:** `bin/dev cdp` starts the CDP's server, queue workers and Vite, but not Laravel's scheduler. Nothing timed runs in dev: `segments:evaluate` (every 15 minutes, `routes/console.php:58`), Broadcasts, Automations, points expiry and the rest of `routes/console.php`.

In this checkout, no Segment had run since 29 October. A new Segment showed no Members and no trend until `segments:evaluate` was run by hand on 8 Dec. Staging already runs it as `cdp-scheduler` (`schedule:work`).

**To change:**
- **The dev script:** add `php artisan schedule:work` to the CDP's `dev` script (`apps/cdp/composer.json:69`), named `scheduler`, with a colour of its own.
- **The docs:** mention it in `bin/dev`'s header comment (lines 2-4), next to the Dashboard's workers.
- **More than one checkout:** every checkout shares one `genie_cdp`, so two checkouts running `bin/dev cdp` would run two schedulers against the same data, each with its own branch's code. `withoutOverlapping()` only stops two copies of a command running at once; both still run it. The cache is the shared database (`CACHE_STORE=database`), so `->onOneServer()` on each entry in `routes/console.php` would let one scheduler take each run. Alternatively, `bin/dev` could start a scheduler only when none is running, as it already does for the runner (`bin/dev:13`).

## 5. Run a new Segment as soon as it's saved

**Status:** built in W15 (4820256f). It covers the builder, Duplicate and the hand-off from a Campaign or Automation; the trend says "First run in progress"; a save toasts v1.1's count. The open check is settled with no HITL: the Members list is read live, so an edited Segment shows its new rules' Members straight away (`slice-W15.md`, item 4).

**Decision (user, 2026-12-08):** queue a new Segment's first run when it's created, rather than waiting for the scheduler.

**Why:** a new Segment shows no Members and no Segment Trend until its first run. Runs are queued only by `segments:evaluate`, every 15 minutes (`routes/console.php:58`). It queues each Segment that has no run for the latest as-of date (`app/Segments/EvaluateSegments.php`), so a new Segment waits up to 15 minutes on staging. In dev, with no scheduler (item 4), it waits until someone runs the command by hand. The user hit this on 8 Dec with "small spender".

**To change:**
- **The trigger:** after `SaveSegment::create` in `SegmentsController::store` (`app/Segments/Http/SegmentsController.php:126-131`), dispatch `EvaluateSegment::dispatch($segment->tenant_id, $segment->id)`. Better still, dispatch it inside `SaveSegment::create`, after its transaction commits, so every way of creating a Segment gets it. That includes the W8 build from a Campaign or Automation builder.
- **Nothing else changes in the job:** `EvaluateSegment` is `ShouldBeUnique` on the Segment's id, so if the scheduler queues the same Segment, it runs once. It also skips when there are no facts yet (`FactsAsOf::latest()` is null), and it already waits when a dbt rebuild is in progress.
- **The page while it runs:** the new Segment's page (and its Members tab) should say its first run is in progress, rather than showing an empty trend and no Members, until the run lands.
- **Tests:** a Feature test that creating a Segment queues one `EvaluateSegment` for it (`Queue::fake()`), and none when the warehouse has no facts.

**For the builder to check, not decided:** an *edited* Segment, saved as a new version, doesn't run again for the same as-of date. `EvaluateSegment` returns when `MembershipHistory::hasRunSince` finds a run for that date, and runs are one per Segment and as-of date, which the database refuses to update. So after an edit, its Members stay those of the old rules until the next night's build. If prototype v1.1 shows the new rules' Members straight after saving, put it to the user as a decision.

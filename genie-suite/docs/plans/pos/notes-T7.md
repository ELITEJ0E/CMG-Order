# T7 notes: cash and the business day (drawer, end of day, Z-report)

*The worker's notes for slice T7 ([slice-T7.md](./slice-T7.md)). After a compaction: read this and the map before any
code.*

pos_rules runs against the contracts at 1187c728:
`POS_CONTRACTS=/private/tmp/claude-502/s/647048544139/scratchpad/contracts-1187c728/apps/pos/resources/contracts`.
The five user decisions: each default (1a, 2a, 3a, 4a, 5a).

## Progress

- [x] Part 1: pos_rules. 2414 pass / 12 skipped (catch-up: 2330 / 8). drawer.json 23 run + 4 skipped (T8 refunds),
  clock.json 13; the +4 skips are drawer.json's refund cases now that the file runs.
- [x] Part 2: app sync layer (T7a). App 439 pass (was 376), analyze clean.
- [x] Part 3: domain (T7a), with the domain and controller tests.
- [ ] Part 4: screens (T7b done: hub, rails, Current drawer, Drawer history; T7c done: the keypad card and the
  four drawer flows; T7d done: End of day, Day closed, the summary report; T7e done: Devices, Counter & modes, Clock
  in / out, Clock out staff)
- [ ] Part 5: wiring, strings (T7b done: `router.dart`, `app_shell.dart`, its strings; T7e done: lock, staff menu)
- [ ] Goldens + measurements (T7b: f06 = g11, g13 within 1 px; T7c: f07, g12 within 3, f08 within 2; T7d: g07, g02, g10 within 1, g03 2, g01/g08 1 on matched lines, g16/g19 3 (T3's card); T7e: g06 1, g09 2, a05 2 on matched lines, g04 1 but 中文 (test font), g15 exact)
- [ ] Checks (after T7c: analyze clean, app 478 pass)

## Remaining work, split by the coordinator (2026-12-15)

Resumed after the stop. At the start: pos_rules 2414 pass / 12 skipped (pinned), app 376 pass, with drift v4 and the
outbox refs in the working tree uncommitted. One worker per row, each from this file and the map; each screen worker
adds its own strings (EN, MS and ZH `x-review`), goldens, and a measuring script under the scratchpad that prints edge
and colour numbers against `reference/screens/` (open an image only, cropped, to settle a doubt; `pixel-rules.md`).

| Part | Scope (map) | Screens |
|---|---|---|
| T7a | Part 2 finished (outbox refs checked, the record-store watchers and providers) and Part 3 whole, with the domain and controller tests. No widgets. | none |
| T7b | The hub, sub-rail and dual rail; Current drawer; Drawer history; `router.dart` and `app_shell.dart` (Part 5) | f06 = g11, g13 |
| T7c | The keypad card and money keypad; Add float / Cash pickup, Open drawer, Count & close | f07, f08, g12 |
| T7d | End of day, the Day closed card, the summary report, g19 | g01, g07, g08, g02, g10, g03, g19 |
| T7e | Devices, Counter & modes, Clock in / out, Clock out staff, the lock footer and staff menu (Part 5's rest) | g06, g04 = g14, a05, g09, g15 |

Each part is committed once green (`feat(pos-terminal): T7a, …` … `T7e`), so a stop loses no finished part; the
verifier then checks T7 whole, and its fixes are a `fix(pos-terminal): T7 …` commit.

## Part 1 (pos_rules)

- Commands in `commands.dart`: `DrawerLimits` (maxAmount, maxReason, `reason(reader)`), sealed `DrawerCommand`
  (`drawerSessionId`): `DrawerOpened{drawerSessionId, businessDate, openingFloat: Money}`, `FloatAdded{…, amount,
  reason}`, `CashPickedUp{…}`, `DrawerOpenedWithoutSale{…, reason}`, `DrawerCounted{…, counted, reason?}`; sealed
  `ClockCommand` (`clockEntryId`): `StaffClockedIn{clockEntryId, businessDate}`, `StaffClockedOut{clockEntryId}`.
- `DrawerReducer.apply(drawer?, envelope, DrawerCommand, context)`, `DrawerReducer.cashTaken(drawer, envelope,
  PaymentTaken)`; `ClockReducer.apply(entry?, envelope, ClockCommand, context)`. `copyWith` on both documents.
- `recordsAlsoChanged(envelope, changed, {stored})` in records.dart; `SyncReducers.apply`: `PaymentTaken when state is
  DrawerSessionDocument` → `cashTaken` first.
- `JsonReader` moved out of `documents/` to `lib/src/json_reader.dart` (public in src, not exported; documents.dart
  has `typedef _JsonReader = JsonReader`) so the report documents read alike. Added `list(key)`.
- `lib/src/report/day_summary.dart`: `DaySummary` (`tender(Tender)`, `nonCashCollected`), `SummaryCounter`,
  `SalesFigures`, `OrderCounts`, `PaymentTotals`, `TenderTotal`, `RefundTotals`, `TenderRefund`, `DrawerSummary`,
  `CashTotals`, `FlaggedOrder`. `lib/src/report/z_report.dart`: `ZReport` (`settledBy`), `EndOfDayCheck`
  (`fromJson`, `read(JsonReader)`, `known`), `EndOfDayCheckCode`.
- Tests: `test/sync/cases/{drawer,clock}_test.dart`, `test/sync/drawer_and_clock_test.dart`,
  `test/report/day_summary_test.dart`; `sync_case_files_test` allows drawer.json's 4 T8 skips.

## Part 2 (app sync layer, T7a)

- Call 8 as the map says, checked against the code: drift **v4** (`Outbox.records`, `from3To4`, schema dump v4,
  `schema_v4.dart`, migration test); `lib/core/database/outbox_refs.dart` (`OutboxRefs.encode/decode/of`: the stored
  refs, else `recordsOf(stored: true)` for a row from before v4); `OutboxStore.add(…, refs:)`, `OutboxStore.refsOf(row)`
  used by `commandsFor`, `pendingRecords`, `ordersOf` and `SyncEngine._reject`; `SyncOutbox.submit` applies each
  `recordsAlsoChanged` ref with the same envelope and stores `[ref, ...also]` (answers stay one per command);
  `FakeSyncServer._apply` does the same and its context/snapshot carry drawers and clock entries.
- Two additions the map did not name: `contextWithout(context, ref)` (`local_context.dart`) so a drawer's refold in
  `RecordStore` does not see its own local copy as the counter's open drawer (`drawer_already_open`), and the refold
  carries `contextWith` forward per applied command.
- `record_store.dart`: `watchDrawerSessions({counterId, businessDate})` :405 (oldest opened first),
  `openDrawerSession(counterId)` :427 (Future; what `DrawerActions` reads, not a provider), `watchOpenClockEntries()`
  :446, `watchOpenClockEntry(staffId)` :451. Providers (autoDispose): `drawerSessionsProvider(counterId, businessDate)`
  :608, `openClockEntriesProvider` :618, `openClockEntryProvider(staffId)` :623.
- Drift stays at v4 (settled).

## Part 3 (domain, T7a): what T7b–T7e call

All under `apps/pos-terminal/lib/`. No widget imports (`flutter/foundation` for `@immutable` only, as the app's other
domain files). Copy, plurals and formatting are the screens' (l10n): the domain gives structured values.

- **`Approval` moved** to `features/staff/domain/approval.dart`; `manager_approval.dart` re-exports it, so existing
  imports stand. `business_day.dart` now imports the domain file.
- `features/lock/domain/business_day.dart:183` `commandBusinessDate(BusinessDayState)`: open / previous day's date,
  closed → `next` (call 21: `DrawerOpened`, `StaffClockedIn`).
- `core/time/clock_format.dart` `formatShortDate(date, locale)`: "Mon 30 Nov 2026" (en), `yMMMEd` otherwise.
- `features/cash_setup/domain/cash_setup_section.dart`: `enum CashSetupSection { drawer, history, endOfDay, devices,
  counter }`, `.segment` ('' / 'history' / 'end-of-day' / 'devices' / 'counter': the child `GoRoute` paths),
  `.path` ('/cash-setup/…'), `CashSetupSection.root`, `.isCashManagement` (the rail's two groups),
  `CashSetupSection.of(location)` (null outside the hub).
- `money_entry.dart`: `MoneyEntry.empty()`, `.key(String)` ("0"–"9", "00"; else ArgumentError), `.backspace()`,
  `.amount` (`Money?`), `.isEmpty`, `MoneyEntry.maxDigits` 8. A leading zero is never kept; **since T7c** 0 or 00 on an
  empty entry enters RM 0.00 (the coordinator's call, under T7c).
- `drawer.dart`:
  - `drawerBusinessDate(BusinessDayState)` :20: the day whose sessions are shown: open / previous day, else the day last
    closed (its counted sessions), else `next`.
  - `CounterDrawer` :31: `counterId`, `counterName` ("Counter 1"), `businessDate`, `sessions` (oldest first),
    `dayClosed`, `training`, `session` (open, else the day's latest, else null), `isOpen`, `figures`, `canAddFloat`
    (!dayClosed && !training), `canUseOpenDrawer` (pickup, Open drawer, Count & close: open && !dayClosed &&
    !training), `openedAt` (outlet clock), `openedByName`, `pickupNote`, `nameOf(staffId)` (short name or null),
    `local(DateTime)` (outlet clock; tablet's if the zone is unknown).
  - `PickupNote` :135 sealed: `OnePickup{at (outlet clock), staffName?}` → "(1:15 pm, Faizal R.)",
    `SeveralPickups(count)` → "(3)"; null for none.
  - `DrawerFigures` :174: `openingFloat` (float + floats added), `cashSales`, `cashRefunds`, `pickups`, `expected`,
    `DrawerFigures.none`, `differenceFrom(counted)` (negative short, positive over), `covers(amount)` (pickup within
    the drawer).
  - `currentDrawerProvider` :232 (`CounterDrawer?`: null while unpaired or the sessions are not read yet): device,
    `businessDayProvider`, `drawerSessionsProvider`, `staffListProvider`, `trainingModeProvider` (T1's stub, call 24).
  - `drawerActionsProvider.notifier` :261 (keepAlive): `addFloat(Money, {required String reason, required Approval
    approval})` (no open session → `DrawerOpened` with a new ID and `commandBusinessDate`; else `FloatAdded`),
    `pickUp(Money, {reason, approval})`, `openWithoutSale({reason, approval})`, `count(Money counted, {required
    String? reason, approval})`. Each answers the `DrawerSessionDocument`; staff = signed-in (StateError if none);
    approval permission add_float / cash_pickup / open_drawer / close_drawer; StateError with no open drawer (but
    Add float); `CommandRejected` from the reducers. **Departure:** the map's `ReasonChoice` parameter is the reason's
    label (`String`): `ReasonChoice` lives in `core/widgets` (Flutter), and the label is what the command carries.
- `drawer_history.dart`: `DrawerHistoryRow` :19 `{kind: MovementKind, change: Money? (signed; null = "No change"),
  at (outlet clock), staffId, staffName?, reason (capitalised, null for none), countedExact}`; `drawerHistory(drawer)`
  :73 (newest first, every session of the day); `drawerHistoryRowsProvider` :116 (its length is the rail badge);
  `capitalised(String?)`.
- `end_of_day.dart` (re-exports the `CloseFailure` family):
  - `EndOfDayRow` :61: `code`, `known` (`EndOfDayCheckCode?`), `blocking`, `passed`, `count`, `total`, `names`
    (drawers: counter names; staff: short names), `counterIds` (drawers), `note`, `state` (`EndOfDayRowState.failing
    | done | automatic`), `action` (`EndOfDayAction.viewOrders | countDrawer | clockOut`, null unless failing and known).
  - `EndOfDayView` :163: `businessDate`, `closed`, `preClose` (blocking, prototype order: kitchen, orders, drawers,
    staff; unknown last), `automatic` (pickups, card settlement), `summary` (`DaySummary`), `failing` (pill and rail
    badge), `readyToClose`. `EndOfDayView.of(businessDate:, checks:, summary:)`, `.ofAnswer(EndOfDayAnswer)`.
  - `EndOfDayState` :253 `{view?, loading, problem: EndOfDayProblem? (offline | failed)}`, `.offline`.
  - `endOfDayProvider(date)` :271 (keepAlive family on `yyyy-MM-dd`; `build` loads nothing): `.notifier.load()`
    (syncNow, then GET; last view kept on failure; concurrent calls share one load); `.notifier.close({required
    Approval approval, String? reason})` → `ZReport` (syncNow, POST with staff = signed-in, else the approver; key kept
    for a retry of the same approver + reason after `CloseOffline`; 201 → `LastZReport.keep` + syncNow;
    `CloseBlocked` → reloads then rethrows; `CloseAlreadyClosed` → syncNow + last Z-report returned as a success, or
    rethrown when none / unreachable; others rethrown). The section calls `load()` on open and after Clock out staff
    / a count; the date is `businessDateOf(BusinessDayOpen.date | PreviousDayOpen.date)`.
  - `lastZReportProvider` :372 (keepAlive `AsyncNotifier<ZReport?>`): null unless `BusinessDayClosed` with a `closed`
    date; the kept report for that date, else `GET …/z-reports` (highest sequence), null offline. `.keep(report)`,
    `.fetch(date)`. The approver's name: `ZReport.settledBy` through the staff list.
- `features/cash_setup/data/end_of_day_repository.dart`: `endOfDayRepositoryProvider` (keepAlive) →
  `EndOfDayRepository.endOfDay(date)` → `EndOfDayAnswer{businessDate, status, checks, summary}`, `close(date,
  {staffId, approverId, reason, idempotencyKey})` → `ZReport` or a `CloseFailure`: `CloseBlocked`,
  `CloseAlreadyClosed`, `CloseNotOpen`, `CloseNotAllowed`, `CloseOffline`, `CloseInTraining` (409 training_mode),
  `CloseFailed(ApiFailure)` (anything else); `zReports(date)`, `summary({date, counterId?})` → `DaySummary` (the
  summary report, call 15: the dialog can call it straight, it throws `ApiFailure`). Bodies the documents can't read
  are `ApiBadResponse`.
- `device_status.dart`: `DeviceStatus{name, ready, caption?}`; `deviceStatusListProvider` (keepAlive Notifier, `[]`
  until T12; override in the g06 golden); `deviceIssuesProvider` (the rail badge).
- `features/staff/domain/clock.dart`: `clockActionsProvider.notifier` (keepAlive): `clockIn(StaffMember)` (envelope
  staff = that person, `commandBusinessDate`), `clockOut(ClockEntryDocument entry)` (envelope staff = signed-in, else
  the entry's person). **Departure:** `clockOut` takes the entry, not its ID, so the lock's fallback needs no lookup.
  `already_clocked_in` is a **flag** (`ClockReducer`, as PHP), not a refusal: two devices' clock-ins both stand.
- Open clock entries for g09 / the clock dialog: `openClockEntriesProvider`, `openClockEntryProvider(staffId)`.

### Tests (T7a)

- Domain: `test/features/cash_setup/{money_entry,cash_setup_section,drawer,end_of_day}_test.dart`,
  `test/core/time/clock_format_test.dart` (formatShortDate).
- Controller (Till + FakeSyncServer): `test/features/cash_setup/drawer_controller_test.dart` (the five commands, their
  outbox `records`, the server after sync; the cash payment with and without a drawer; a refused one refolds the
  drawer: forced by a staff member the server no longer has; a pre-v4 row), `end_of_day_controller_test.dart` (load
  pushes first, offline / failed, close body and key, lost-answer retry, new key per attempt, every error),
  `test/features/staff/clock_test.dart`.
- Helpers: `test/helpers/cash_fixtures.dart` (`drawerSessionJson` = f06's figures, `movementJson`, `clockEntryJson`,
  `checkJson`, `openChecksJson({drawersCounted})` = g01, `clearChecksJson()` = g07, `daySummaryJson`, `endOfDayJson`,
  `zReportJson`); `FakeSyncServer` gained `endOfDay[date]`, `closeProblem`, `loseNextClose`, `zReports[date]`,
  `summaries['date' | 'date/counter']`, and records `endOfDayReads`, `closeRequests`, `summaryReads`; a close closes
  the server's `business_day` (on the feed) and makes a Z-report; a repeated key answers the same report.
- Codegen touched `lib/app/router.g.dart` (its hash only: `business_day.dart` changed).

## T7b (the hub, rails, Current drawer, Drawer history)

Done; analyze clean, app **458** pass (was 439: +15 screen tests, +4 goldens).

**Widgets** (all `apps/pos-terminal/lib/`):
- `features/cash_setup/ui/hub_parts.dart`: `HubColors`, `HubWidth` (840 / 884 / 600), `HubText` (`.body` = 1.45 even,
  `.lineHeight(x)`), `HubPage` (the page card: padding 25 29 = border + 24 28, gap 18, scrolls), `HubHead` (title
  28/800 lh 1.2, `pill`, `subtitle`, `trailing`, `maxWidth`), `HubPill` (`HubPillTone.plain | ok | warn`),
  `LedgerCard` (`rows`, `total`; each row wrapped min 52 with its line inside, even rows tinted), `LedgerRow` (label /
  amount, baseline-aligned, `amountColor`), `LedgerTotalRow`, `HubActionsCard`, `HubActionsDivider`. T7d / T7e use
  these for End of day, Devices, Counter & modes.
- `features/cash_setup/ui/cash_setup_rail.dart`: `CashSetupRail({current, docked})`, width 232; badges per call 20
  (history rows; End of day "N open" from `endOfDayProvider(date).view.failing`, "Closed" green while
  `BusinessDayClosed`; Devices `deviceIssuesProvider`). Rows `context.go(section.path)`.
- `features/cash_setup/ui/cash_setup_page.dart`: `CashSetupPage({required section})`: padding 16, own rail with the top
  bar, page card only in the side layout (reads the layout setting). End of day and Devices are `_SectionStub`s (head
  only): **T7d / T7e replace them** in the `switch`.
- `features/cash_setup/ui/current_drawer_section.dart` (`CurrentDrawerSection`), `drawer_history_section.dart`
  (`DrawerHistorySection`).
- `features/cash_setup/ui/counter_modes_section.dart`: `CounterModesSection`, **interim**: the old page's settings card
  (Language, Layout, Menu sync, the debug training row) under a hub head, so nothing became unreachable. T7e redraws it
  as g04.
- `app/router.dart`: child `GoRoute`s `history`, `end-of-day`, `devices`, `counter` (named `cash-setup-<segment>`),
  root `CashSetupPage(section: drawer)`; the shell builder passes `subRail: CashSetupRail(current:
  CashSetupSection.of(state.uri…), docked: true)` on the Cash & Setup tab.
- `features/shell/ui/app_shell.dart`: `AppShell.subRail` → `_DualRail` (`#0E1322`, radius 16; side rail, gap 8,
  sub-rail with margin 8 8 8 0) in the side layout only. `SideRail(docked: true)` draws no card of its own.

**The hook T7c fills:** `features/cash_setup/ui/drawer_action_flows.dart`: `enum DrawerAction { addFloat, cashPickup,
openDrawer, countAndClose }` and `Future<void> startDrawerAction(BuildContext, WidgetRef, DrawerAction, CounterDrawer)`,
empty now. The four buttons call it, enabled as `canAddFloat` / `canUseOpenDrawer` allow; in training the actions card
is hidden (a 300 spacer keeps the ledger at 540).

**Strings** (EN with descriptions, MS / ZH `x-review`): `cashSetupGroup{Cash,Manager}`, `cashSetup{Drawer,History,
EndOfDay,Devices,Sections}`, `cashSetupBadge{Open,Closed,Issues}`, `drawerPill{Open,Closed}`, `drawerSubtitle{Opened,
OpenedAt,DayClosed}`, `drawer{OpeningFloat,CashSales,CashRefunds,CashPickups,CashPickupsOne,CashPickupsOneAt,
CashPickupsSeveral,Expected,AddFloat,CashPickup,OpenDrawer,CountClose}`, `drawerHistory{Subtitle,FloatAdded,Opened,
Closed,NoChange,Line,Reason,CountedExact,Empty}`. Counter & modes reuses `settingsCounterModes`. Added with
`scratchpad/t7/add_strings.py` (appends to the three ARBs; reusable: edit its list).

**Test helpers for T7c–T7e:** `test/helpers/cash_setup_screen.dart`: `pumpCashSetup(tester, {section, sessions,
businessDay, endOfDay, noEndOfDay, devices, layout, training, overrides})` (Mon 30 Nov open, f06's session in the
store via `RecordStore.saveLocal`, End of day shown without loading through `ShownEndOfDay` = g01's `openChecksView()`,
devices `hubDevices` with one issue: the rail's badges as the screenshots), `hubDay`, `hubDate`, `hubMovements()`,
`hubSessionJson({counted, varianceReason})` (adds a count movement when counted). Screen tests:
`test/features/cash_setup/cash_setup_page_test.dart`. Goldens: `test/goldens/t7_golden_test.dart`.

**Measuring script** (`/private/tmp/claude-502/s/647048544139/scratchpad/t7/measure.py`, usage in its docstring):
- `measure.py cmp GOLDEN REFERENCE SPEC` runs a spec (a python file with `CHECKS = [(name, "runs", "h"|"v", pos, a, b),
  (name, "text", x0, y0, x1, y1), (name, "px", x, y)]`) on both: colour runs along a line (box edges), text lines in a
  box paired in order with top / bottom / left / right deltas and the solid ink, colours at points; prints the worst
  text gap. Specs: `scratchpad/t7/specs/f06.py`, `g13.py` (copy one for a new golden; boxes from `text` on R first).
- `measure.py runs IMG h|v POS [A B]`, `text IMG x0 y0 x1 y1`, `px IMG x,y …`, `diff G R [--tol 40]` (differing regions
  and the total of differing 8 px cells: compare a golden before / after a shared change).
- Final measurements: `scratchpad/t7/results/{f06,g11,g13}.txt`.

**Measured** (golden vs reference; every box edge on the runs lines identical unless named):
- `f06_current_drawer` vs f06 and vs g11 (one golden: the same screen): worst text gap **1 px** (rail labels 1 left,
  titles and buttons' labels 1 high / low); rail, card, ledger, total row, actions card and buttons' edges exact; all
  sampled colours equal (the rail's shadow at x 5 is 3 levels darker).
- `g13_drawer_history`: worst text gap **1 px**; the card ends at 406 against 407 (Flutter rounds the rows' line boxes:
  71 + 71 + 70 against Chrome's 71.4 each).
- `t7_drawer_closed`, `t7_side_rail_cash_setup`: no reference; dock x 16–351 (336), sub-rail x 112–343 from y 24, card
  from x 368.
- T3's `g15_staff_menu`, `g16_approval_three_reasons`, `g18_approval_solo` regenerated (their backdrop is now the hub):
  differing cells against their references 3728 → 1830, 2955 → 1145, 3582 → 1840.

**Departures from the map, and why:**
- Drawer history's row title is 18/700, not 16/700: the screenshot's text is 12 % wider (pixel rule 2).
- Ledger rows align label and amount on the baseline (R's bottoms match; centred put amounts 1 px low); the total row
  stays centred, with 16 / 15.5 padding: Flutter's line box for 28 × 1.45 is 41 where Chrome's is 40.5, and the card
  must end on 476.
- Sub-rail rows pad 13 a side: R's icons and badges sit 1 px further in than 12 (a transparent 1px border, inferred).
- The g13 / f06 fixture is `hubSessionJson`: float 10:02 am Aisyah R., the drawer opened 11:40 am by Faizal R.
  ("change money"), the pickup 1:15 pm by Faizal R. **with no reason** (g13 shows none), on Mon 30 Nov (the business day
  overridden). The figures are f06's.
- The rail and `AppShell`: the router builds the docked rail with its section (`AppShell.subRail`) rather than the rail
  reading `GoRouterState` (the shell builder's state is the one that changes with each navigation).
- The docked side rail is transparent on the dock's `#0E1322` (the map does not say; one dark container).
- "No drawer movements yet." for an empty history (the prototype has none).
- `PosButton` labels sit 1 px low against R (shared widget, within 2 px: left alone).
- Shell tests that used the old page (Layout, Language, Menu sync) now open Counter & modes from the rail.

## T7c (the keypad card, the money keypad, the four drawer flows)

Done; analyze clean, app **478** pass (was 458: +3 MoneyEntry, +11 flow screen tests, +6 goldens).

**Coordinator's call (2026-12-15): RM 0.00 is a count.** A money keypad can enter RM 0.00, since counting an empty
drawer is a real count: 0 or 00 on an empty entry gives an entered RM 0.00 (`isEmpty` false, `amount` zero, kept as one
"0"; the next digit replaces it: 0 then 5 reads RM 0.05; ⌫ empties it). Distinct from nothing entered: Count & close's
Close stays off until something is typed, and the display shows the entered zero in ink (the empty placeholder is grey).
Every other key follows call 6. In `MoneyEntry.key`; tested in `money_entry_test.dart`. Add float and Cash pickup can
show RM 0.00 but don't commit it (amount must be positive).

**Widgets** (all `apps/pos-terminal/lib/`):
- `core/widgets/approval_card.dart` (**moved** from `features/staff/ui/approval_parts.dart`, which re-exports it, so
  imports stand): `ApprovalColors`, `ApprovalCard`, `ApprovalFooter` (new `gap`, 12 by default). Moved so the keypad
  card in `core/widgets` doesn't import a feature.
- `core/widgets/pin_pad.dart`: the shared keys extracted (the map's "extract, don't copy"): `KeypadDigitKey` (white
  keycap, 28/800 on 1.45), `KeypadFlatKey` (no fill, muted; label or 24 icon), `KeypadGrid` (rows of three, 8 apart, a
  lip hangs into the gap; `enabled`, `keyWidth`). `PinKeypad` is built on them; every PIN golden unchanged.
- `core/widgets/money_keypad.dart`: `MoneyKeypad({onKey, onBackspace, enabled})`, keys 52, "00" and 0 keycaps, ⌫ flat.
- `core/widgets/keypad_card.dart`: `KeypadCard({title, subtitle, children (16 apart), foot, footError, valueLabel, value:
  Money?, onKey, onBackspace, hint, commitLabel, onCommit})`, 760; `IntrinsicHeight` row (left `Expanded`, right 360),
  `ApprovalFooter(gap: 14)`, commit min width 246. `MoneyValue({label, value})`: the 52 amount box. T7d / T7e reuse
  nothing of it yet.
- `features/cash_setup/ui/drawer_reasons.dart`: `DrawerReasons({reasons, selectedId, onPick, inset})`: "Reason" + the
  Required / Selected pill + `ReasonList`, or "No reasons set up in Back Office." (call 22).
- `features/cash_setup/ui/cash_amount_dialog.dart`: `CashMove { addFloat, pickup }`, `CashDraft{amount, reason}`,
  `CashAmountDialog({move, drawer, reasons})` (f07 and its twin).
- `features/cash_setup/ui/open_drawer_dialog.dart`: `OpenDrawerDialog({reasons})` pops the `ReasonChoice` (f08).
- `features/cash_setup/ui/count_drawer_dialog.dart`: `CountDraft{counted, difference, reason?}`,
  `CountDrawerDialog({drawer, reasons})` (g12; call 7: the note line, `_asked` after Close with a difference, the
  reasons in a `Visibility(maintainSize…)` so the card never changes size).
- `features/cash_setup/ui/drawer_action_flows.dart`: `startDrawerAction` filled (each dialog `dismissible: false`, then
  the approval, then `drawerActionsProvider.notifier`, then the toast; the `what` lines and toasts of call 5).
  **`approveAndRun<T>(context, ref, permission, {what, run(Approval), done(T), refused(code), approveLabel})`**: the
  approval after the dialog (always asked, PIN pad alone), then `run`; a `CommandRejected` toasts `refused(code)`.
  T7d / T7e can use it for any approved command that answers through the outbox (Close day has its own `CloseFailure`
  handling, so it may only reuse the pattern).

**Strings** (EN with descriptions, MS / ZH `x-review`, through `scratchpad/t7c/add_strings.py`): `drawerDialog{InDrawer,
NoDrawer}`, `drawer{Reason,NoReasons,Amount,CountedCash,Leaves,PickupTooMuch,RecordPickup,RecordPickupAmount,
AddFloatAmount,DifferenceShort,DifferenceOver,CountMatches,ShortBy,OverBy,CloseDrawer}`, `drawerWhat{AddFloat,Pickup,
Open,Count,CountShort,CountOver}`, `drawerToast{FloatAdded,Pickup,Opened,Counted,Short,Over}`, `drawerActionFailed`.
Reused: `drawerAddFloat`, `drawerCashPickup`, `drawerOpenDrawer`, `drawerCountClose`, `drawerExpected`,
`approvalRequired` / `approvalSelected`, `actionCancel`, `pinDelete` (⌫'s label).

**Tests:** `test/features/cash_setup/drawer_flows_test.dart` (11: Add float with and without a drawer, the pickup over
the drawer, pickup recorded and RM 0.00 not committed, Cancel on the approval, × and Cancel, Open drawer, Count & close
short with the red line and reasons, matching, over, an empty drawer counted). Helpers in
`test/helpers/cash_setup_screen.dart`: `typeMoney(tester, keys)` ("⌫" for backspace), `startDrawerButton(tester,
label)`; `pumpCashSetup` now stores the Hungry House catalogue (its drawer reasons; `catalog:` to replace).
`hubSessionJson` now carries the paired outlet (`drawerSessionJson(outletId:)`, default `syncOutletId`): with the sync
fixture's outlet the reducers refused every action `drawer_not_found`. The store's writes need the clock to move: the
tests approve, then `pumpUntil` the toast.

**Goldens** (`t7_golden_test.dart`; final numbers in `scratchpad/t7/results/{f07,f08,g12,g18_add_float_approval}.txt`,
specs `scratchpad/t7/specs/{f07,f08,g12}.py`):
- `f07_cash_pickup`: worst text gap **3 px** (the amount "RM 800.00" ends 3 px short: same glyph boxes, Chrome spaces
  them wider; tabular or not makes no difference); every other line within 1; dialog 260–1019 × 162–638, panel, value
  box, keys (pitch 60), footer line, Cancel and commit fills within 1; colours equal.
- `f08_open_drawer`: worst **2 px** (the first reason row's label 2 low, `ReasonList`'s, as e13); dialog, footer and
  buttons exact.
- `g12_count_close_drawer`: worst **3 px** (the counted amount's right end, as f07); dialog 150–650 against 150–651
  (the kept reasons' room makes it 500 tall, as R); Cancel 2 left, commit fill 751–994 against 750–993.
- `g18_add_float_approval`: the flow reaching g18 (Add float RM 100.00, "Top up change": the fixture has no "Change
  money" add-float reason, so the `what` line differs). The card is T3's: title 2 low as in `g18_approval_solo`;
  differing cells 2329 against T3's 2167 (the what text and the f06 backdrop). g17 is not reached (drawer approvals have
  no reasons).
- `t7_add_float` (no drawer open, Opening float, RM 200.00) and `t7_count_variance_reason` (after Close with a
  difference): no reference.

**Departures from the map, and why:**
- "00" is a keycap like the digits, not flat: f07 and g12 draw it so (pixel rules: R wins over the map's text).
- Open drawer's footer buttons pad 16 (Cancel 17.5 with its transparent border), not `.lg`'s 24: f08's Cancel is 89
  wide, its commit 139. Commit is a keycap-free primary (no lip in R).
- The keypad card's footer gap is 14 and the commit's least width 246: measured (R's fills are 17 apart and "Close
  drawer"'s fill is 243; `PosButton`'s primary fill sits 1.5 in from its box).
- The amount box's text is 28/800 on 1 with tabular figures (the map's), leading even: that centres it as R.
- Add float's foot reads "Leaves RM 1,587.45 in the drawer." (the new total, the same string as the pickup's).
- A `StateError` from `DrawerActions` (no drawer open meanwhile, nobody signed in) is not caught (`avoid_catching_errors`;
  the buttons are off then); only `CommandRejected` toasts `drawerActionFailed(code)`.
- `ApprovalCard` / `ApprovalFooter` / `ApprovalColors` moved to `core/widgets/approval_card.dart` (re-exported).


## T7d (End of day, the Day closed card, the summary report)

**Widgets and paths** (`apps/pos-terminal/lib/features/cash_setup/ui/`):
- `end_of_day_section.dart`: `EndOfDaySection` (replaces the stub in `cash_setup_page.dart`). Open / PreviousDayOpen →
  `_OpenDay` (loads `endOfDayProvider(day)` once on mount); Closed → `DayClosedSection`. Nothing loaded → the message
  (checking / needs a connection / failed) and Try again. Else head (pill ok/warn), `_Checks` (Pre-close and Ready &
  automatic cards, rows min 56, failing fill #FFFDF7) beside the 304 `_DaySummaryCard` (four `HubSumRow`s, Close day
  keycap or Close with manager PIN, Print summary). Training hides the close and Count drawer.
- `end_of_day_flows.dart`: `closeBusinessDay(context, ref, {day, view, offline})` (call 12: the catalogue's
  `close_business_day` reasons when not ready, `approveAndRun` with `Permission.closeBusinessDay`, `CloseFailure` →
  its toast); `startEndOfDayAction(context, ref, row, businessDate)` (View orders → Orders tab; Count drawer → Current
  drawer, opening Count & close when the row names this counter, through `CountDrawerRequest` (keepAlive, `ask()` /
  `take()`), read by `CurrentDrawerSection`; Clock out → `openClockOutStaff`, then reload).
  **`openClockOutStaff(BuildContext, WidgetRef)` is an empty stub: T7e fills it** (the staff menu's clock-out list).
- `day_closed_card.dart`: `DayClosedSection` (`HubCentredPage`) → `DayClosedCard({closed, report})`, the report from
  `lastZReportProvider`. Lock POS for night → `signedInStaffProvider.notifier.lock()` + toast.
- `summary_report_dialog.dart`: **`Future<void> showSummaryReport(BuildContext context)`: the function T7e calls from
  the lock footer.** `SummaryReportDialog`: counter (all / each) and day (the open or last closed day and six before)
  selects through `showAnchoredMenu`, figures from `EndOfDayRepository.summary(date:, counterId:)`.
- Shared: `hub_parts.dart` `HubSumRow`, `HubCentredPage`, `LedgerCard.rowMinHeight`, `LedgerRow.vertical` (defaults
  unchanged). `drawer_action_flows.dart` `approveAndRun` gained `reasons` and a nullable `done` (null: no toast); Count
  & close reloads End of day after it when End of day is alive.
- Strings: 78 keys `endOfDay…`, `dayClosed…`, `summaryReport…` (EN described, MS / ZH `x-review`). `openDayWhat`
  changed to the prototype's "Open business day ({day})" (g19).
- Tests: `test/features/cash_setup/end_of_day_screen_test.dart`; helpers in `test/helpers/cash_setup_screen.dart`
  (`FakeEndOfDayRepository`, `hubAnswer`, `hubSummaryJson`, `reportSummaryJson`, `clearChecksView`, `hubZReport`,
  `pumpCashSetup(repository:, endOfDayProblem:)`), `cash_fixtures.dart` (`daySummaryJson` figures, `zReportJson(summary)`).

**Goldens** (specs `scratchpad/t7/specs/{g01,g07,g02,g03,g16,g19}.py`, g08 uses g01's and g10 g02's; numbers in
`scratchpad/t7/results/`):
- `g01_eod_open_checks`: every matched line within 1 (row buttons after their padding fix to 12 a side, summary rows,
  close and print labels, fills). The tool's worst "24" is a mismatch of row 2's button against R's top border (box
  299–337 against 298–338). Below row 2 G has the fourth Pre-close row (Drawers counted, Done): rows below sit 54
  lower and match R + 54 exactly (R's three failing rows are 64.7 tall, G's 64). Row 2 reads "7 orders not paid" (the fixture's).
- `g08_eod_previous_day`: as g01 (same artefact); head and summary within 1.
- `g07_eod_ready`: worst **1 px**.
- `g02_day_closed`, `g10_day_closed_previous_day`: worst **1 px** (card, circle, zcard, buttons, lock, Reopen).
- `g03_summary_report`: worst **2 px** (ledger labels 1–2 low); select padding 12/10 and a 16 chevron to match R.
- `g16_close_day_approval` (reached: three close reasons): worst **3 px**: the title and what line 2–3 low, T3's
  card as in `g18_approval_solo`; reasons, PIN pad and footer exact.
- `g19_open_day_approval`: head 2–3 low (T3's card); keys within 1. The tool's worst "147" is a segmentation mismatch
  of a key's lip, not a shift.
- `t7_eod_offline`, `t7_eod_drawer_open`: no reference.

**Departures, and why:**
- A fourth Pre-close row (Drawers counted) and no "Simulate all clear": the server's checks (call 12), not the demo's.
- The failing icon is a triangle (R's), not alert-circle.
- The Day closed line shows the date alone with no Z-report, with "The Z-report shows when back online." in the
  zcard's place; Print Z-report is off without one.
- The summary report's selects open a `PosMenuCard`, not a native select.
- Try again when End of day failed with nothing loaded (the prototype has no such state).
- Close day (ready) asks the manager PIN without reasons; with open checks the reasons come from the catalogue.
- A close's toast comes from the day's change (sync), not from the close: `done` returns null.
- Figures come from `hubSummaryJson` / `reportSummaryJson`, not the widgets.

### T7d open at handoff (the coordinator, from the builder's report, 2026-12-15)

Built and measured, not finished; nothing committed. In `test/features/cash_setup/end_of_day_screen_test.dart`:
1. [x] Debug `print('a'|'b'|'c')` with `// ignore: avoid_print` in "Lock POS for night": remove. Removed.
2. [x] The g01 test: "View orders" appears twice (kitchen and orders): `findsNWidgets(2)`. Done.
3. [x] "View orders goes to the Orders tab": the finder is ambiguous: tap `.first` (or a keyed finder). `.first`.
4. [x] Count drawer from End of day does not open `CountDrawerDialog`; cause not found. Suspects: the row's `counterIds`
   (default `FakeSyncServer.counterId`) against `deviceSessionProvider`'s counter, or `canUseOpenDrawer`. Find the cause;
   if it is the app, not the test, fix the app.
   **Cause (app):** Current drawer is the Cash & Setup branch's *root* route and every other section is a child route
   pushed over it, so `CurrentDrawerSection` stays mounted (offstage) under End of day. Going back to it pops End of
   day; `initState` doesn't run again, and its listener (on `currentDrawerProvider` only, `fireImmediately`) had already
   fired with the request still false, so the `ask()` was never seen. The counter IDs matched (`ctr-1`) and the
   drawer was usable. **Fix:** `CurrentDrawerSection` listens to `countDrawerRequestProvider` as well as the drawer;
   both call `_countIfAsked()`, which, when asked, after the frame reads the drawer, `take()`s the request and opens
   Count & close if `canUseOpenDrawer` (a null drawer leaves the request for the drawer listener).
5. [x] "Lock POS for night" hangs to the 10-minute timeout: it passes the tap and `pumpAndSettle`, so the hang is in the
   asserts after (perhaps reading `lastZReportProvider`: a provider that never completes, or a timer left running) or in
   teardown. Run it alone with `--timeout 60s`.
   **Cause (the test harness, not the app):** the asserts pass; the hang is `pumpPosApp`'s teardown `db.close()`. Any
   lock from Cash & Setup did it (not End of day, the Z-report or the toast). The lock unmounts Cash & Setup, whose
   widgets were the last listeners of the auto-dispose `drawerSessionsProvider` (a drift stream). flutter_riverpod
   disposes it in the microtask flush at the end of `pumpAndSettle`'s last pump, *after* fake time has moved. Drift
   then drops the stream from its cache one `Timer.run` later. That timer stays pending in fake time, and
   `StreamQueryStore.close()` waits for its pending timers, so `db.close()` never returns. The pending-timer check that
   would report it runs only after teardown, and `--timeout` didn't fire either. With real timers (the app) the timer
   fires. **Fix:** `pumpPosApp`'s in-memory database is
   `AppDatabase(DatabaseConnection(NativeDatabase.memory(), closeStreamsSynchronously: true))`, drift's option for
   widget tests, so a stream closes at once when its last listener goes. Applies to every widget test through
   `pumpPosApp`; the test itself is unchanged.
6. [x] "No Z-report yet" passes alone; it failed only after the hang. Passes in the file run.
Then the full `fvm flutter analyze` and `fvm flutter test` (478 before T7d).
**Result (2026-12-15):** analyze clean; app **503** pass (478 + 25: 15 in `end_of_day_screen_test.dart`, 10 goldens).
No screen or golden changed.

## T7e (Devices, Counter & modes, Clock in / out, Clock out staff, the lock footer, the staff menu)

Built 2026-12-15; nothing committed. Analyze clean; app **523** pass (503 + 20: 15 tests, 5 new goldens).

**Widgets and paths** (all under `apps/pos-terminal/`):
- `lib/features/cash_setup/ui/devices_section.dart`: `DevicesSection` (g06). Devices not ready first, each an amber
  `_DeviceIssueCard` with Reconnect; the ready ones in one `LedgerCard` (`_ReadyDeviceRow`: name, caption, Ready pill,
  Test). Reconnect / Test only toast (`devicesToastReconnect`, `devicesToastTest`): T12 does the real thing. Empty:
  `devicesNone`. `cash_setup_page.dart` uses it; `_SectionStub` is gone, and the doc comment lists the sections and the
  "Current drawer is the root, the others stay mounted under it, react to providers" rule.
- `lib/features/cash_setup/ui/counter_modes_section.dart`: rewritten (g04 = g14). One `LedgerCard(rowMinHeight: 56,
  striped: false)` of `_ModeRow`s: Training mode, Offline mode test (both a disabled `PosSwitch` with "Not available
  yet" beside it, T16), Menu sync (Synced / Not synced, Sync now), Counter assignment, Language (`PosChoice`), Layout
  (T1's, ours). In debug builds a tap on the Training row starts training through the approval (was T7b's debug row).
- `lib/features/staff/ui/clock_dialog.dart`: `showClockDialog(context, staff, {onSwitchStaff})` / `ClockDialog` (a05
  without its schedule, breaks and Start break: call 10, decision 1 and 2's defaults). Watches
  `openClockEntryProvider(staff.id)`; Clock in (primary) or Clock out (danger); the counter's name when the entry is
  this counter's; footer Switch staff (only with `onSwitchStaff`: the staff menu, it pops and locks) and Done.
- `lib/features/cash_setup/ui/clock_out_staff_dialog.dart`: `showClockOutStaff` / `ClockOutStaffDialog` (g09). Rows of
  the open entries; a clocked-out row stays where it was and reads "Out at 2:31 pm" (`_shown` keeps it), one gone
  elsewhere "Clocked out". `end_of_day_flows.dart`: `openClockOutStaff(BuildContext)` calls it (**its `WidgetRef`
  parameter is gone**); End of day reads the day again after, as T7d wired.
- `lib/features/lock/ui/lock_page.dart`: `_LockFooter` (a ConsumerWidget): Clock in / out -> `confirmStaff` (who and
  their PIN, anyone on the staff list) -> `showClockDialog` (nobody signs in); Summary report -> `showSummaryReport`;
  End of day (day open only) -> `requestApproval(closeBusinessDay)`, the manager signs in, `/cash-setup/end-of-day`.
  `_PreviousDayOpen`'s Close Wednesday now lands at End of day too (call 19), not Current drawer.
- `lib/features/staff/ui/staff_menu.dart`: the Clock in / out row opens `showClockDialog` for the one signed in, with
  Switch staff = Lock (`StaffMenu.onClock`). `staffMenuClockLater` is gone.

**New shared places** (for the code index):
- `lib/core/widgets/pos_switch.dart`: `PosSwitch({value, onChanged (null: disabled, drawn the same), label})`, 48x28.
- `lib/core/time/outlet_clock.dart`: `outletClock(DateTime, String? zone)`: the outlet's wall clock (device local
  when the zone is null or unknown). `Drawer.local` and the Day closed card now call it.
- `LedgerCard.striped` (`hub_parts.dart`, default true): false draws every row white.
- `manager_approval.dart`: `confirmStaff(context, {title, what, pinLabel, confirmLabel, noStaffLabel})` ->
  `StaffMember?` and `ManagerApprovalDialog.anyStaff(...)`: who and their PIN, anyone on the list, no permission.
- `clock_dialog.dart`: `recordClock(ref, action, refused:)` (a `ClockActions` call, its `CommandRejected` toasted)
  and `formatOutletClockTime(context, ref, time)`.
- Test helpers: `cash_setup_screen.dart` `hubClockEntries()` (Aisyah 9:56 am, Priya 11:30 am, UUIDv7 IDs: clocking
  out sends the ID, and the command reader wants a UUIDv7), `seedClockEntries(tester, container, entries)`,
  `g06Devices`, `FakeEndOfDayRepository.reads`; `cash_fixtures.dart` `clockEntryJson(outletId:)`.

**Tests:** `test/features/staff/clock_flows_test.dart` (staff menu clock in / out and Switch staff; the lock's who +
PIN, wrong PIN; g09 in place and End of day re-read; everyone out), `test/features/lock/lock_footer_test.dart`
(Summary report online / offline, End of day approve / cancel), `test/features/cash_setup/devices_counter_test.dart`
(g06 order and toasts, empty; g04 rows and switches, Language). `lock_page_test.dart`'s "a day left open" now expects
`EndOfDaySection`. Goldens in `t7_golden_test.dart`: `g06_devices`, `g04_counter_modes`, `g09_clock_out_staff`,
`a05_clock_dialog`, `t7_clock_who` (ours: the lock's who + PIN, no reference); `g15_staff_menu` regenerated.

**Measured** (`scratchpad/t7/results/{g06,g04,g09,a05,g15}.txt`, specs `specs/g06.py`, `g04.py`, `g09.py`):
- g06: worst text 1 px; card edges and colours match.
- g04: every row edge identical, text within 1 px, switches exact. The language group sits 16 px left: "中文" renders
  37 wide, not 53, because the tests load no CJK font (EN and BM boxes within 1 px). The tool's "48" is the added
  "Not available yet" beside a switch.
- g09: worst 2 px (text 1 px lower); avatar, Clock out (785-879) and Done (820-895) exact.
- a05: on the lines both have, within 2 px (title, Clocked in, the time, the danger button 788-882 vs 789-883). Our
  dialog is 74 px shorter (no breaks row), so it sits 37 px lower; the subtitle and counter line are shorter (no
  schedule, no break).
- g15: the Clock row now draws in ink as R (x 773-909 both); the rest unchanged.
- Lock goldens a01, a03, a04, a06 and g03 regenerated: the footer buttons are live now, so they draw in R's ink
  (51,65,85) rather than the disabled grey; nothing else moved.

**Departures, with why:**
- Devices names 18/700, not the map's 16: R's names are 12 % wider than 16 draws. Reconnect / Test padding 12.5.
- Counter & modes: "Not available yet" sits beside the disabled switches (R has none; it keeps R's lines); Training's
  line is "No sales recorded"; Layout after Language (ours, T1).
- a05: no schedule, breaks or Start break (decision 2's default); footer is Switch staff (staff menu only) + Done.
- `openClockOutStaff` lost its `ref` (unused). Clock out staff's Clock out is a tonal sm button, Done padding 17.5 to
  match g09's 75 px.
- The lock's who + PIN reuses `ManagerApprovalDialog` (`anyStaff`), since no reference draws it.

**For the T7 verifier:** compare a05 by the dialog's own top (ours 37 px lower); 中文 in g04 is the test font; the
lock footer's End of day shows only while the day is open (not on a day left open, which has its own Close card).


## Verifier fixes (round 1)

1. **Done.** Devices toasts: "Looking for barcode scanner", "Test page sent to receipt printer" (the device name lower-cased at the call, `devices_section.dart`); `devicesToastTest` EN "Test page sent to {device}", MS "Halaman ujian dihantar ke {device}", ZH "测试页已发送到{device}" (MS and ZH keep `x-review`); the test asserts the new text.
2. **Done.** Sync now: the report's "padding 16" was the 14 default plus the 2 px border, so `padding: 12` (the PosButton `padding` includes the border, as End of day's 12). Golden g04: box x 779-875 and label 793-861, as g14 exactly.
3. **Done, with differences left.** `g05_change_pin` added (`t7_golden_test.dart`, Counter & modes, staff menu, "Change my PIN"). Against g05: dialog x 260-660 both; ours is 447 tall against R's 477 (y 178-622 against 161-638): the heading-to-list gap is 16 against R's 27 (first row at 276 against 269 from the dialog top, 98 against 108), and "6 digits. Forgotten PINs can be reset in Back Office." wraps to two lines in R (307 wide) and stays on one in ours (317 wide), in a lighter ink (75,85,101) against (51,65,85). The dialog is T3's `change_pin_dialog.dart`; not changed here (outside the T7 list).
4. **Done.** Tests: singular lines and "None today", plural lines and "1 pickup, RM 800.00", "2 issues" (`end_of_day_screen_test.dart`, `cash_setup_page_test.dart`); Close day with every check passed through the approval to the Day closed card (the test repository flips the business day as the sync would); the Blocked, NotOpen, AlreadyClosed and Failed toasts; Sunday left open (`lock_page_test.dart`: the lock's Close Sunday opens End of day for 2026-12-06, and Close day there closes that date); `LastZReport` after a restart, online (the highest sequence of two). No app bug found. Note the lock's "Close Wednesday" only opens End of day for that date, it does not close it.
5. **Done.** g01's offset corrected to 54 (above).
6. **Done, kept.** `MoneyValue` (`keypad_card.dart`): `letterSpacing: 0.33` on the typed amount. f07 amount ends 843 against R 842 (was 840); g12 861 against R 860 (was 858); same top and left. Other goldens changed: t7_add_float, t7_count_variance_reason (the same text style); no others.
7. **Done, kept.** The approval title (`manager_approval.dart`, the head, not `approval_card.dart`): the title on a 31 px line (`height: 31 / 28`) with 2 px added under it and 2 px after the what line, so the head is as tall as before. g16_close_day_approval title y 174-202 against R 175-202 (was 177-205), what line 212-227 = R (was +2). Title DIFF (over 2 px) gone from g16, g17, g18, g19 and e11 by vm.py; differing 8 px cells against R, before to after: e11 2231 to 2228, g16_approval_three_reasons 1735 to 1683, g16_close_day 1831 to 1779, g17 4196 to 4128, g18_solo 2167 to 2115, g18_add_float 2329 to 2289, g19 994 to 958; no other diff line moved. Goldens regenerated for this: e11_approval_discount, g16_approval_three_reasons, g16_close_day_approval, g17_approval_six_reasons, g18_approval_solo, g18_add_float_approval, g19_open_day_approval, t7_clock_who.

Left as told: 中文 as tofu in g04, the backdrops behind g15, g16, g18.
Final: `fvm flutter analyze` no issues; `fvm flutter test` 534 passed.

## Check fixes (T7's emulator check, `check-T7.md`)

All paths under `apps/pos-terminal/`.

1. **Drawer reasons empty on a cold start.** Cause: `ref.read(catalogProvider).value` is null until the first value is in,
   and nothing but the Order screen listens to the (keepAlive stream) provider; a bare `read(catalogProvider.future)` also
   never delivers, as nothing listens (a test showed it stays `AsyncLoading`). Fix: `WidgetRef.loadedCatalog()`
   (`lib/features/catalog/data/loaded_catalog.dart`) listens while it awaits `catalogProvider.future`. Used in
   `drawer_action_flows.dart:47` (all four drawer actions), `end_of_day_flows.dart:45` (close_business_day reasons),
   `cancel_order_dialog.dart:20`, `order_actions.dart:183` (`editTicketLine`), each with a `context.mounted` check after.
   Left: `ticket_controller.dart:664` (`_tillOrNull`, sync; the controller `listen`s to the catalogue at :55).
   Test: `test/features/cash_setup/drawer_flows_test.dart` "a cold start straight into Cash & Setup" (a controlled
   catalogue stream, first value after the tap; `pump_app.dart` skips its default `catalogProvider` override when
   `overrides` has one).
2. **Staff on shift "–".** Fix: `_Kpis` (`lib/features/lock/ui/lock_page.dart:282`) is a `ConsumerWidget`; the fourth tile
   shows the distinct `staffId`s in `openClockEntriesProvider` (0 when none, "–" only while loading). The other three
   tiles have no source yet (tables T9, online and kitchen T15): unchanged. Test: `test/features/lock/lock_page_test.dart`
   group "Staff on shift" (two people, one with two open entries, reads 2; none reads 0).
3. **Card form keyboard.** The app has no `Scaffold` resizing, so the keyboard overlaid the commit button. Fix:
   `checkout_page.dart` pads the console (not the bill) by `viewInsets.bottom`, so the stage's scroll area shrinks and
   Record stays above the keyboard; `SlipField` (`checkout_parts.dart:~218`) has `textInputAction: done` and
   `onSubmitted` unfocus. Test: `test/features/checkout/checkout_screen_test.dart` "the soft keyboard leaves Record card
   payment in view, and its done key closes it".

Run: cash_setup, checkout, lock, order folders all green (no golden changed). Full-suite and `flutter analyze` errors
remain only in `lib/features/orders/` (T8a's work in progress).

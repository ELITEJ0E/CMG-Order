# Slice T7: cash and the business day (drawer, end of day, Z-report)

*The map for T7's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T7 row, "Where to pick up" and the Log. Read first:*
- *`notes-T6.md` (checkout, `CashEntry`, `CashKeypad`, the T6 test helpers, "For later slices": T7 owns the drawer side of a cash payment), `notes-T5.md` (`runTicketAction`, `pumpOrderScreen`), `notes-T4.md` (the tables of `pos_rules`' sync domain, "To add a command"), `notes-T3.md` (the lock, `requestApproval`, the day's opening and the previous-day close);*
- *`slice-B7.md` and `notes-B7.md` (drawer, clock and end-of-day rules; "For later slices — T8" there means this slice: it was renumbered);*
- *`notes-B15r.md` ("For later slices": the Dart catch-up and T16) and the catch-up's own notes once it commits. **T7 is built after the Dart catch-up to B14a and B15r commits**, on top of it;*
- *the contracts **at 1187c728** (B15r), as the catch-up pins them: `POS_CONTRACTS=/private/tmp/claude-502/s/647048544139/scratchpad/contracts-1187c728/apps/pos/resources/contracts`. In it: `sync/README.md`, the command schemas `DrawerOpened`, `FloatAdded`, `CashPickedUp`, `DrawerOpenedWithoutSale`, `DrawerCounted`, `StaffClockedIn`, `StaffClockedOut`, the records `drawer-session.schema.json` and `clock-entry.schema.json`, the cases `drawer.json` (27 cases) and `clock.json` (13), and `reports/` (`README.md`, `summary.schema.json`, `z-report.schema.json`, `cases/summary.json`). Checked against 15646705 (what this map was first drawn on): the seven command schemas, both record schemas, `business-day.schema.json`, the envelope and all of `reports/` are byte for byte the same; the only change to `drawer.json`, `clock.json` and `day.json` is one or two B15 training cases each, added, none changed or removed (call 24). These are what T7 needs. If the scratch copy is gone, make it again with `git archive 1187c728 apps/pos/resources/contracts | tar -x -C <scratchpad>/contracts-1187c728`;*
- *`slice-T6.md` and `verify-T5.md` / `verify-T6.md` (the verifier's lessons, repeated under "Pixel rules" below);*
- *`prototype-inventory.md` §2 rows 11 (`hub`) and 12 (`closed08`), §3 rows `open-drawer`, `pickup-cash`, `float`, `p45-count`, `p45-clockout`, `report`, `devices`, `pin`, `clock`, `clock-sheet`, and §4.11, §4.13, §4.14, §4.17;*
- *the screens in `reference/screens/`: `f06`–`f08`, `g01`–`g14`, `g19` (names under "Goldens"), and `a05` (Clock in / out), `a02` and `a08` (built by T3).*

*Line numbers below are `pos_rules` and the app as they stand at e4e51f70, before the catch-up. The catch-up will shift them in `commands.dart`, `order_reducer.dart`, `context.dart`, `records.dart`, `sync_reducers.dart`, the case runner, and the sync stores (`record_store.dart`, `outbox_store.dart`, `sync_outbox.dart`, `sync_engine.dart`, `sync_tables.dart`, `app_database.dart`): find each place by the name given, and the line as a hint.*

*Builders work from the inventory, the screenshots and this map, which quotes the prototype's copy, rules and CSS (its v0.8 layers, latest first). Don't open the prototype's HTML: the coordinator and the verifier read it.*

*Keep notes in `notes-T7.md`. After a compaction, read them and this map before any code.*

## Goal

Cash & Setup becomes the prototype's hub: a dark sub-rail (Cash management: Current drawer, Drawer history, End of day; Manager settings: Devices, Counter & modes) beside the page card. On it a cashier and a manager can:
- open the counter's drawer with its float, add float, pick cash up, open the drawer with no sale, and count and close it (a variance needs a reason), each with a manager's PIN;
- see the drawer's figures (f06 / g11) and its history (g13);
- run end of day: the server's pre-close checks, the day's summary, clocking staff out (g09), closing the day with a manager's PIN (with a reason when a check is open), then the Day closed card with the Z-report's figures (g02 / g10), and Lock POS for night;
- clock in and out (the staff menu and the lock screen), and see a day's summary report (g03) from the lock screen and from End of day.

The drawer and clock commands go through `SyncOutbox.submit`, applied locally first, so they work offline. End of day reads and closes on the server only (B7: the device sends its outbox first, then closes).

A cash payment now also changes the counter's open drawer session (`DrawerReducer::cashTaken`): the second record T6 left out.

Later slices own the rest:
- cash refunds out of the drawer (`cashRefunded`, the 4 refund cases of `drawer.json`): T8;
- "View tables" on End of day: T9; "View orders" landing on the Orders hub's pickup list: T15;
- printing the Z-report and the summary, kicking the drawer, real device status and Test / Reconnect: T12;
- the training switch and Offline mode test in Counter & modes: T16 (call 24 says what T7 already hides in training);
- breaks and schedules on a clock entry: not in any slice (decision 2).

## Calls this map makes (record any you change, with why)

1. **The sections are child routes of `/cash-setup`.** Branch root `/cash-setup` is Current drawer; children `history`, `end-of-day`, `devices`, `counter` (`router.dart:84-110`: add the child `GoRoute`s under the `ShellTab.cashSetup` branch route, as `checkout/:orderId` sits under takeaway). An enum `CashSetupSection { drawer, history, endOfDay, devices, counter }` with each one's path, in `lib/features/cash_setup/domain/cash_setup_section.dart`. `_page(ShellTab.cashSetup)` (`router.dart:145-151`) becomes `CashSetupPage(section: CashSetupSection.drawer)`; each child builds `CashSetupPage(section: …)` in a `NoTransitionPage`. Tapping the tab again goes back to Current drawer (the branch's `initialLocation`, as now). The lock's flows go to `/cash-setup/end-of-day` (call 19).

2. **One sub-rail widget, two places.** `CashSetupRail` (`lib/features/cash_setup/ui/cash_setup_rail.dart`) draws the 232 wide dark rail (`.k45-sub`). With the top bar it is the hub's left column. With the side rail layout, `AppShell` (`app_shell.dart:40-66`) draws, on the Cash & Setup tab only, one dark container holding `SideRail` and `CashSetupRail` (the prototype's `.k-dual-rail.k88-dual`, "Left from T1"), and `CashSetupPage` then leaves its own rail out. The rail reads the current section from `GoRouterState.of(context)`; `CashSetupPage` gets it as a parameter. Sizes under Part 4.

3. **The drawer is the counter's session.** "This counter" is the paired device's counter (`PairedDevice` / `Terminal.counterId`). Current drawer shows the counter's **open** session; with none, the counter's latest session of the open business day (counted: pill "Drawer closed", Count & close disabled); with none at all, zeros, pill "Drawer closed", subtitle "Counter 1". Drawer history lists the movements of the counter's sessions of the open business day, newest first. A new `RecordStore.watchDrawerSessions({required String counterId, required String businessDate})` (sorted by `opened_at`) feeds both, with a provider beside `openOrdersProvider` (`record_store.dart:459-471`).

4. **A counter's drawer starts with Add float** (decision 4's default). With no open session, Add float sends `DrawerOpened` (a new UUIDv7 `drawer_session_id`, the open business date, `opening_float` = the amount; the reason picked, normally "Opening float", only names the approval, since `DrawerOpened` has no reason). With an open session it sends `FloatAdded` (`amount`, `reason` = the reason's label). Cash pickup and Open drawer need an open session: with none they are disabled. That follows the prototype's "adding float or opening the drawer reopens it" for Add float only (an empty no-sale session would carry a float of RM 0.00 and two approvals).

5. **One overlay at a time; the manager's PIN after the dialog.** As the prototype's `needApproval` replaces the open dialog: Add float, Cash pickup, Open drawer and Count & close each pop with their draft (amount, reason), then `requestApproval(context, permission, what: …)` with no reasons (the 440 card, g18), then `SyncOutbox.submit`. Cancel on the approval records nothing and does not reopen the dialog. The approval is always asked, even when the signed-in staff member holds the permission (the prototype's rule for drawer and day actions; T6's discounts skip it for a holder, which stays). Permissions: Add float and `DrawerOpened` `add_float`; Cash pickup `cash_pickup`; Open drawer `open_drawer`; Count & close `close_drawer`; Close the day `close_business_day`. The envelope's `approval` is `CommandApproval(approverId, permission)`. The `what` lines, from the prototype:
   - "Add float RM 100.00 (Top up change)", "Cash pickup RM 800.00 (Scheduled pickup)", "Open cash drawer (Change money)";
   - "Close drawer, counted RM 1,487.45" when it matches; "Close drawer, counted RM 1,290.00 (short RM 197.45, change given wrongly)" with a variance (over / short, the reason lower-cased);
   - "Close Mon 30 Nov", or "Close Mon 30 Nov with open checks" with the three close reasons (call 12).
   Toasts after the submit (`showToast`, ok): "Float added", "Cash pickup recorded", "Cash drawer opened", "Drawer counted and closed" or "Drawer closed, short by RM 197.45" / "over by …".

6. **Money keypads fill from the sen side** (the prototype's layer 66, "one rule, sen first": 1 2 8 4 6 0 reads RM 1,284.60; 5 then 00 reads RM 5.00; at most 8 digits, RM 999,999.99; a longer entry is not taken; ⌫ drops the last digit). A new value type `MoneyEntry` (`lib/features/cash_setup/domain/money_entry.dart`: `MoneyEntry.empty()`, `key(String)` for "0"–"9" and "00", `backspace()`, `Money? get amount`, null while empty; a leading zero is never kept). Used by the three keypad dialogs. Checkout's `CashEntry` (whole ringgit, T6's call) is untouched until decision 5 is answered. A drawer count needs sen (RM 1,487.45), so whole ringgit is not an option here.

7. **Count & close never changes size and checks on Close** (Ivy, 7 Dec). While counting, the line under "Expected in drawer" reads calmly in slate: empty, then "Difference: RM 197.45 short" (or "over"), or "Counted cash matches." Tapping Close drawer with a difference and no reason turns that line crimson ("Short by RM 197.45." / "Over by …") and shows the Variance reasons (Required pill) in space kept for them from the start (laid out but invisible and not focusable until then: `Visibility(maintainSize…)` or `Opacity` + `IgnorePointer` + `ExcludeSemantics`). Close drawer is disabled while empty; enabled with a value; with a difference and the reasons showing it is disabled until one is picked. A matching count goes straight to the approval. `DrawerCounted` carries `counted` and `reason` (the label, or null when it matches).

8. **A cash payment's drawer: a second record, named when it is applied.** The order reducer already files `payment.drawer_session_id` from `context.openDrawer(counterId)` (`order_reducer.dart:678-752`). `recordsOf` stays envelope-only (it can't know the drawer). Instead:
   - `pos_rules`: `List<RecordRef> recordsAlsoChanged(CommandEnvelope envelope, RecordDocument changed)` in `records.dart`: for a cash `PaymentTaken`, the drawer session the changed order's payment (`payment_id`) was filed to, when not null; else `[]`. (T8 adds `OrderRefunded` / `PaymentRefunded` with `refund.drawer_session_id`.) `SyncReducers.apply` dispatches a `PaymentTaken` onto a `DrawerSessionDocument` state to `DrawerReducer.cashTaken` (as `drawer.json`'s payment cases send it), before the `OrderCommand` branch.
   - `SyncOutbox.submit` (`sync_outbox.dart:66-91`): after applying a command to its record, for each `recordsAlsoChanged` ref read it (`changed[ref] ?? _records.read(ref)`), apply the same envelope (`SyncReducers.apply`), keep it in `changed`, `contextWith` it. Answers still list one document per command (the first record). Replace the comment at lines 76-80.
   - The outbox **stores the refs** each command changed: a nullable text column `records` on `Outbox` (`sync_tables.dart:46-70`, JSON list of `{type, id}`), the next schema version after the catch-up's (it adds the stored training-session table, so likely v3, making this v4; `app_database.dart:51`, a `stepByStep` step `m.addColumn(schema.outbox, schema.outbox.records)`; run `fvm dart run drift_dev make-migrations`, extend `test/drift/app_database/migration_test.dart`). `OutboxStore.add` takes `refs`; `_refsOf` (`outbox_store.dart:250-259`) becomes `refsOf(OutboxCommand row)`: the stored refs, else `recordsOf(…, stored: true)` (rows written before v3). `commandsFor`, `pendingRecords`, `ordersOf` and `SyncEngine._reject` (`sync_engine.dart:475-483`, which calls `recordsOf` today) all use it, so a refused cash payment refolds its drawer too and `_foldOnto` applies pending cash payments onto the server's drawer.
   - `FakeSyncServer._apply` (`test/helpers/fake_sync_server.dart:266-285`) does the same, so the fake server's drawer matches.

9. **`cash_without_drawer` after T7.** A cash payment at a counter with an open session is filed to it: no flag, and the drawer's `cash_sales` grows by amount plus rounding. With no open session it is still taken and flagged, as now (decision 3's default: Checkout does not change). T6's tests that expect the flag open no drawer, so they stand; T7 adds the case with a drawer open.

10. **Clocking is explicit** (decision 1's default). `StaffClockedIn` names the envelope's staff member as the one clocking in, so the envelope's `staffId` is that person: from the staff menu, the signed-in person; from the lock screen, the person who picks themselves and enters their PIN (call 19), without signing in. `StaffClockedOut` may be sent by anyone signed in (End of day's Clock out staff). Signing in does not clock anyone in. The Clock in / out dialog (`a05`, 560) has no schedule, shift number, breaks or Start break (decision 2): see Part 4.

11. **End of day is the server's.** Opening the section: `syncEngine.syncNow()` (the outbox first, B7), then `GET business-days/{date}/end-of-day` (`BusinessDayClient.terminalBusinessDaysEndOfDay`), `{date}` the day to close: `BusinessDayOpen.date` or `PreviousDayOpen.date` (`business_day.dart`, `businessDateOf`). Shown in the prototype's order, the server's `blocking` checks as "Pre-close checks", the rest as "Ready & automatic":

   | Row (prototype copy) | Check | Failing: line, action | Passed |
   | --- | --- | --- | --- |
   | Kitchen & pickup orders cleared | `kitchen_cleared` | "4 orders still waiting for pickup" (`count`), **View orders** → Orders tab | "Done" |
   | All tables & bills paid | `orders_cleared` | "7 orders not paid" (`count`; the items carry no order type, so not "open tables"), **View orders** → Orders tab | "Done" |
   | Drawers counted *(no prototype row)* | `drawers_counted` | "Counter 1 not counted" (the items' `counter.name`, joined), **Count drawer** → Current drawer with the count dialog open when it names this counter, else Current drawer | "Done" |
   | Staff clocked out | `staff_clocked_out` | "2 still clocked in: Aisyah R., Priya S." (the items' `name`), **Clock out** → g09 | "Done" |
   | Cash pickups reconciled | `cash_pickups` | never fails | "1 pickup, RM 800.00" or "None today", then "Done" |
   | Card terminal settlement | `card_settlement` | never fails | no line, chip "Auto" |

   A passed blocking row shows its title only; an automatic row keeps its line. The header pill: "3 need attention" (amber) while any blocking check fails, else "Ready to close" (green). The prototype's "Simulate all clear" / "Show 3 open" switch is a prototype control: left out. After Clock out staff closes, or a drawer is counted, the section loads again (sync, then GET). Offline: the last answer stays, the Day summary card shows "Offline" (crimson), and Close shows the toast "Closing the day needs a connection." Never loaded and offline: the header, then a muted "End of day needs a connection to check the day." in the card's place.

12. **Closing the day.** "Close with manager PIN" (secondary, while a blocking check fails) or "Close day" (primary keycap, all passed). Both: `requestApproval(Permission.closeBusinessDay, what: "Close Mon 30 Nov" or "Close Mon 30 Nov with open checks", reasons: the catalogue's `close_business_day` reasons when a blocking check fails (848 card), approveLabel: the existing `approveEndOfDay`)`. Then `syncNow()`, then `POST business-days/{date}/close` with `{staff_id: signed-in, approval: {staff_id: approver, permission: close_business_day}, reason: the reason's label or null}` and an `Idempotency-Key` made once per attempt (a UUIDv7, kept for a retry of the same attempt). Answers: 201 → the Day closed card (call 13); 409 `end_of_day_blocked` → load again, toast "Something changed. Check the day again."; 409 `day_already_closed` → `syncNow()`, then the Day closed card from `GET …/z-reports`; 404 `day_not_open`, 403 `manager_approval_required`, unreachable → error toasts ("This day is not open.", "That manager can't close the day.", "Closing the day needs a connection.").

13. **Day closed is a section, not a screen** (v0.8: the top bar and the rail stay). After the close, `syncNow()` brings the closed `business_day` record, so `BusinessDay` turns `BusinessDayClosed` and `BusinessDayGate` shows a08 on Tables and Takeaway (T3). The card's figures come from the `ZReportResource` the close answered, kept in a keepAlive `LastZReport` notifier; after a restart, from `GET business-days/{closed}/z-reports` (the last one) when online; offline with none kept, the card keeps its header and "Business day closed", and its figure box reads "The Z-report shows when back online." End of day's section shows the Day closed card whenever the state is `BusinessDayClosed`; the rail's End of day badge then reads "Closed" (green).

14. **The Day closed card's figures:** "Z-report #" `number`; "Gross sales (142 orders)" `summary.sales.gross` (`summary.orders.completed`); "Cash variance" `summary.cash.variance`: "RM 0.00 (Exact)" in green, else "+RM 12.30 (Over)" / "−RM 197.45 (Short)" in amber (`--warn`); "Card & QR batch" "Settled (RM 3,535.90)" in green, the non-cash tenders' `collected` summed (the backend knows no settlement: `card_settlement` always passes, "The card terminal settles its own batch."), "Settles when back online" offline. The line under the title: "Mon 30 Nov 2026 settled by Faizal R. at 10:42 pm": `business_date`, the approver's short name (`approval.staff_id`, else `closed_by`, through the staff store), `issued_at` in the outlet's time. Buttons: Print Z-report (call 23), Back to Cash & Setup (→ Current drawer), Lock POS for night (`signedInStaffProvider.lock()`, toast ok "POS locked. The business day stays closed."), and "Reopen from Tables or Takeaway." under it.

15. **The summary report (g03)** opens from the lock's footer and End of day's "Print summary". Online only: `GET reports/summary?date=&counter=` (`ReportClient.terminalReportsSummary`). Counter: "All counters" and this counter (the device knows no other: no counter list endpoint). Business day: the open or last closed day and the six before it, newest first ("Mon 30 Nov 2026"). Rows: Net sales `sales.net`; Bills `orders.completed`; Cash `tenders[cash].collected`; Cards and e-wallets the other tenders' `collected` summed; Discounts `sales.discount`; Voids and refunds "3 orders (RM 52.10)" (`orders.voided + orders.refunded`, `refunds.total`). Changing a list loads again. Offline or failed: the rows' place reads "The summary needs a connection." and Print is disabled. Footer: Done (tonal), Print (primary, printer icon; call 23). No ×.

16. **The day summary is parsed in `pos_rules`, not computed.** A `DaySummary` document (`lib/src/report/day_summary.dart`: `fromJson` / `toJson` of `summary.schema.json`: sales, orders, payments, tenders, refunds, drawers, cash, flagged orders) and a `ZReport` (`z-report.schema.json`) wrapping it. Tested by round-tripping every `expected` of `reports/cases/summary.json`. The app maps the generated `terminal_api` maps (`summary` is a `Map` in `ZReportResource` and the end-of-day answer) through them, so the screens read typed figures. The server computes; the app never adds up a day.

17. **Devices (g06) is drawn now, fed by T12.** A `DeviceStatusList` provider (`lib/features/cash_setup/domain/device_status.dart`: `DeviceStatus {name, caption?, ready}`) answers `[]` until T12. With none, the section shows its header and a muted "No devices set up on this counter yet." The g06 golden overrides the provider with the prototype's six. Reconnect and Test show the prototype's toasts for now ("Looking for barcode scanner", "Test page sent to receipt printer", …) and say so in the notes: T12 wires them.

18. **Counter & modes (g04 = g14).** Rows: Training mode ("No sales recorded", switch) and Offline mode test (switch): drawn with the switch off and disabled, note "Not available yet" (T16; the debug-only training start in `cash_setup_page.dart:160-221` stays reachable in debug builds from the Training row); Menu sync ("Synced 2:10 pm", Sync now: today's `_syncNow`); Counter assignment ("Counter 1", read only); Language (EN / BM / 中文: `PosChoice`); and T1's Layout row (ours, kept after Language). Change PIN stays in the staff menu (T3); g05 is that dialog over this section.

19. **The lock screen's footer and flows** (`lock_page.dart:631-742`):
   - **Clock in / out** (enabled): `confirmStaff(context, title: "Clock in / out")`, the approval card's picker and PIN pad over every active staff member (`StaffChoice`, `PinKeypad`, `PinMessage` from `approval_parts.dart`, PINs checked offline as `requestApproval` does: generalise `ManagerApprovalDialog` with a staff filter rather than copy it), then the Clock in / out dialog for that person, nobody signed in.
   - **Summary report** (enabled): call 15.
   - **End of day** (while `BusinessDayOpen`): `requestApproval(Permission.closeBusinessDay, what: "Open End of day")`, sign the manager in, `context.go('/cash-setup/end-of-day')` (the prototype's `p40-eod`).
   - **Close Sunday** (`_PreviousDayOpen._close`, a02): as now, then `go('/cash-setup/end-of-day')` instead of `ShellTab.cashSetup.path`; the section closes `PreviousDayOpen.date` (g08, g10).
   - The doc comment on `_LockFooter` loses "disabled until their slices".

20. **Rail badges.** Drawer history: the number of rows it lists (none at 0). End of day: "3 open" (failing blocking checks of the last answer; none before one), or "Closed" while `BusinessDayClosed`. Devices: "1 issue" / "2 issues" (not ready), none at 0.

21. **Dated commands take the open day's date.** `DrawerOpened.business_date` and `StaffClockedIn.business_date`: `BusinessDayOpen.date`, `PreviousDayOpen.date`, or with the day closed, `businessDateOf(BusinessDayClosed.next)` (staff clock in before the manager opens the day; the server flags `after_day_close` only under a closed date). Drawer actions are disabled while the day is closed (Add float's tooltip-free reason: the subtitle reads "Counter 1, business day closed").

22. **Reasons come from the catalogue:** `catalog.reasons(api.ReasonKind.addFloat | cashPickup | openDrawer | variance | closeBusinessDay)` (`catalog.dart:115`), shown with `ReasonList`, sent as the label (the contract's `reason` is the text "as the device showed it"). With a kind empty, the dialog's reason step is still required and shows "No reasons set up in Back Office." (the dialog can't commit).

23. **Printing is T12's.** Print Z-report, Print summary and the summary report's Print show the prototype's toasts ("Printing Z-report Z-20261130-01", "Printing summary for All counters, Mon 30 Nov 2026") and record nothing: no command or endpoint exists for printing a report. The notes say so for T12.

24. **Training mode (B15, B15r).** After the catch-up the device's mode is the stored open `training_session` whose `device_id` is its own (the catch-up's provider; T1's `trainingModeProvider` stub until T16 replaces it). What the server refuses in training, and what T7 does, as notes-B15r.md's T16 list says ("Hidden: … the drawer actions, opening and closing the day"):
   - **Drawer commands:** `DrawerReducer.apply` refuses every one with `training_mode` when `context.terminal.trainingSessionId` is set, right after the actor's staff checks (PHP order at 1187c728: `StaffChecks::actor`, `flags`, then the training refusal, then the command's own refusals). `drawer.json` holds two cases ("a drawer is not opened in training mode", "no cash is picked up in training mode"). In training, Current drawer hides its actions card (the figures stay) and Count & close; End of day's Count drawer action is hidden.
   - **Closing the day:** `POST business-days/{date}/close` is behind `RefuseInTraining` (409 `training_mode`, "This counter is in training mode: end training first."). In training, End of day shows its checks and summary but not the close button; the lock's End of day stays (it only opens the section). A 409 `training_mode` from the close maps to `CloseFailure.training` with the toast "End training first." (a backstop).
   - **Clocking is real in training** (`clock.json`: "clocking in is real in training mode too"): Clock in / out and Clock out staff work as ever.
   - **`day.json`'s training case** ("no business day is opened in training mode") is the catch-up's, already run with `day.json`.
   - **Cash payments:** practice orders never leave the tablet or reach the reducer's real path (B15r), so a practice cash payment never touches a drawer; `recordsAlsoChanged` needs no training branch. T16 owns practice payments.
   - With the stub (always off) none of this shows in T7's screens; a screen test overrides the mode provider to check the hidden actions.

## Build

### Part 1: `pos_rules` (the port, against the cases in place)

Follow notes-T4's "To add a command". Port from the PHP at 1187c728 (`git show 1187c728:apps/pos/app/Domain/Drawer/DrawerReducer.php`, which differs from 15646705 only by the training refusal of call 24; `…/Domain/Clock/ClockReducer.php`, the commands beside them, `…/Domain/Sync/StaffChecks.php`); the rejection codes (`rejection.dart:116-135`) and flags (`flags.dart:74-82`) are there already.
- **Commands** (`lib/src/sync/commands.dart`): `sealed class DrawerCommand extends SyncCommand` (`String get drawerSessionId`) with `DrawerOpened {drawerSessionId, businessDate, openingFloat}`, `FloatAdded {drawerSessionId, amount, reason}`, `CashPickedUp {…}`, `DrawerOpenedWithoutSale {drawerSessionId, reason}`, `DrawerCounted {drawerSessionId, counted, reason?}`; `sealed class ClockCommand` with `StaffClockedIn {clockEntryId, businessDate}`, `StaffClockedOut {clockEntryId}`. Payloads as the schemas: UUIDv7 IDs, sen integers (`opening_float` and `counted` ≥ 0, `amount` ≥ 1, ≤ 1,000,000,000), `reason` 1–200 characters, `DrawerCounted.reason` required but nullable. `fromPayload`, `toPayload`, and branches in `SyncCommand.parse` (`commands.dart:83-127`).
- **`DrawerReducer`** (`lib/src/sync/drawer_reducer.dart`): `apply(DrawerSessionDocument? drawer, envelope, DrawerCommand, context)` and `cashTaken(drawer, envelope, PaymentTaken)`, line for line with PHP (refusals `training_mode` first, after the actor checks (the `RejectionCodes` constant comes with the catch-up), then `drawer_exists`, `drawer_already_open`, `drawer_not_found` for none or another outlet's, `drawer_closed`; flags from `StaffChecks` actor flags, `approvalMissing` with the command's permission (`add_float` for `DrawerOpened`), `dayClosed`, and `variance_unexplained` with `{expected, counted, variance}`; a movement per command with `approved_by` = the envelope's approver). Not `cashRefunded` (T8).
- **`ClockReducer`** (`lib/src/sync/clock_reducer.dart`): `clock_entry_exists`; `already_clocked_in` with the open entry's ID (`context.openClockEntry(staffId, exceptId)`); `after_day_close` on clock in only; clock out of an entry ended already returns it unchanged; `clock_entry_not_found` for none or another outlet's; `clocked_out_by` = the envelope's staff.
- **Documents:** `DrawerSessionDocument` and `ClockEntryDocument` are modelled whole; add the copy methods the reducers need, and drop "reducer comes with T7" from their doc comments (`drawer_session_document.dart:76`, `clock_entry_document.dart:7`) and from `records.dart:50`.
- **`recordsOf`** (`records.dart:58-66`): `DrawerCommand` → its drawer session, `ClockCommand` → its clock entry. **`recordsAlsoChanged`** (call 8).
- **`SyncReducers.apply`** (`sync_reducers.dart:35-55`): `PaymentTaken` on a `DrawerSessionDocument` → `cashTaken`; `DrawerCommand` → `DrawerReducer.apply`; `ClockCommand` → `ClockReducer.apply`.
- **`DaySummary` and `ZReport`** (call 16), in `lib/src/report/`.
- **Exports** in `lib/pos_rules.dart` (the commands, the two reducers, `recordsAlsoChanged`, the report documents).
- **The runner** (`test/sync/support/sync_cases.dart`): remove the `'T7'` entries of `deferredFiles` (58-60), `deferredCommands` (76-82) and `deferredRecords` (103-105), and fix the comment at 139-140. Add `test/sync/cases/drawer_test.dart` and `clock_test.dart` (`void main() => testCases('drawer');`, as `day_test.dart`), training cases included (if the catch-up skipped them by name while the files were deferred, drop those skips too). The 4 refund cases of `drawer.json` stay skipped through `OrderRefunded` / `PaymentRefunded`'s T8 entries. Add `test/report/day_summary_test.dart` (every `expected` of `reports/cases/summary.json` round-trips; a Z-report built from one parses).

### Part 2: the app's sync layer

- Call 8: `sync_outbox.dart`, `outbox_store.dart` (`add(…, refs)`, `refsOf`), `sync_tables.dart` (`records` column), `app_database.dart` (v3), `sync_engine.dart` (`_reject`), the drift schema dump and migration test.
- `record_store.dart`: `watchDrawerSessions({counterId, businessDate})`, `watchOpenClockEntries()` (all of the outlet's, `clockedOutAt` null, by `clocked_in_at`), `watchOpenClockEntry(String staffId)`; providers `drawerSessionsProvider(counterId, businessDate)`, `openClockEntriesProvider`. Tests in `test/helpers` show the streams want 10 ms pumps; avoid `.first` on a drift watch (notes-T6).
- `feedShape` (`app_database.dart:23`) stays as the catch-up leaves it (it raises it for training sessions): the app stores drawer sessions and clock entries already.

### Part 3: the domain (no Flutter imports)

- `lib/features/cash_setup/domain/cash_setup_section.dart` (call 1).
- `money_entry.dart` (call 6).
- `drawer.dart`: `CurrentDrawer` (the counter's session per call 3, from the providers above and `BusinessDay`), `DrawerFigures` (Opening float = `opening_float + floats_added`, as the prototype adds a float to that row; Cash sales; Cash refunds; Cash pickups with its label part: one pickup "(1:15 pm, Faizal R.)", more "(3)", none nothing; Expected), and `DrawerActions` (`addFloat(Money, ReasonChoice, Approval)` choosing `DrawerOpened` or `FloatAdded`, `pickUp`, `openWithoutSale`, `count(Money, ReasonChoice?, Approval)`), each one `submit` with the signed-in staff and the approval.
- `drawer_history.dart`: rows from the movements, newest first: `opening_float` "Opening float" (+amount, green), `float_added` "Float added" (+, green), `cash_pickup` "Cash pickup" (−, crimson), `no_sale` "Drawer opened" ("No change"), `count` "Drawer closed" ("No change"). The line under: "{time}, {short name}" of the movement's staff, then the reason capitalised in brackets ("(Change money)"), and for a count "(Counted, exact)" when it matched. Cash sales are not rows (the prototype's log has none).
- `end_of_day.dart`: `EndOfDay` (an `AsyncNotifier` family on the date): `load()` per call 11 into `EndOfDayView {checks (rows as the table), summary: DaySummary, failing count}`; `close({required Approval approval, String? reason})` per call 12 → `ZReport`. `LastZReport` keepAlive (call 13).
- `lib/features/cash_setup/data/end_of_day_repository.dart`: wraps `api.businessDay` and `api.report` from `terminalApiProvider`, maps problems to a sealed `CloseFailure` (blocked, alreadyClosed, notOpen, notAllowed, offline).
- `device_status.dart` (call 17).
- `lib/features/staff/domain/clock.dart`: `ClockActions.clockIn(StaffMember)` (`StaffClockedIn`, a new entry ID, envelope staff = that person), `clockOut(String clockEntryId)` (envelope staff = the signed-in person, or the person themselves from the lock).
- A date format "Mon 30 Nov 2026" (`formatShortDate` beside `formatShortDay` in `lib/core/time/clock_format.dart`); times through `formatClockTime` in the outlet's time (`OutletTime` in `pos_rules`).

### Part 4: the screens

CSS is the prototype's (`#app.v4`, later layers win), in logical px at 1280×800. Type: `--t-xs` 14, `--t-sm` 16, `--t-md` 18, `--t-lg` 28; buttons `--b-sm` 40, `--b-md` 48, `--b-lg` 56; ink `#0F172A`, ink2 `#334155`, muted ink3 `#4B5565`, ok `#066B49` on `#DEF7EE`, warn text `#92400E` on `#FEF3C7`, bad `#B01238` on `#FDE3E9`, accent `#3A31D8`, canvas `--pool` `#E5E9F1`. Use the app's tokens where they hold these.

**The hub** (`lib/features/cash_setup/ui/cash_setup_page.dart`, rewritten): `.k-hub.k45-hub` a grid `232px | 1fr`, gap 16, padding 16, on the canvas. The page card `.k-hub-main`: white, 1px `rgba(15,23,42,.12)`, radius 18, padding 24 28, a column with gap 18, scrolls. `PageFrame` draws a single title, so the hub uses its own `HubPage` (`hub_parts.dart`) and `PageFrame` stays for Orders.
- **Head** `.k-hub-head`: a row, gap 12, padding-bottom 14, a 1px `#EAEEF5` line under, max width 840 (End of day 884; Drawer history, Devices, Counter & modes "narrow" 600). Title 28/800, line height 1.2, then the status pill (`.k45-tt`: gap 12); under it the subtitle 16/600 muted. Right: the section's button, if any.
- **Status pill** `.k45-pill`: 24 tall, padding 0 12, radius 12, 14/700; plain `#EEF1F6`/ink2 ("Drawer closed"), ok, warn.
- **Ledger card** `.k-ledger-card`: white, 1px `#DCE2EE`, radius 14, clipped. **Row** `.k-lrow`: min height 52, padding 12 16 (the later layer), gap 16, a 1px `#EDF0F6` line under (none on the last), 16/600 ink2; even rows `#F8FAFD`; the amount pushed right, 18/800 ink, no wrap. **Total row** `.k-lrow.total`: `#F2F4FA`, a 1.5px `#D5DCEB` line above, padding 16, 18/800 ink, its amount 28/800.
- **Actions card** `.k-hub-actions`: `#F6F8FC`, 1px `#DCE2EE`, radius 14, padding 16, a column with gap 12; divider 1px `#DCE2EE` with 4 above and below.

**The sub-rail** (`cash_setup_rail.dart`, `.k-dark-rail.k45-sub`): 232 wide, `#161C30` (`--slate`), 1px `rgba(255,255,255,.08)`, radius 18, shadow `0 12px 28px -10px rgba(15,23,42,.36)`, padding 12 8, a column with gap 4. Group labels `.k-dr-grp` 14/700 `#8290AD`, padding 8 12 4 (the first 2 on top): "Cash management", "Manager settings". Rows `.k-dr-item`: 48 tall, radius 12, padding 0 12, gap 8, 16/700 `#CBD5E1`, a Lucide icon (banknote "Current drawer", history "Drawer history", moon "End of day", monitor "Devices", users "Counter & modes"); selected: white, ink, 800, shadow `0 2px 8px rgba(0,0,0,.22)`. Badge `.k-dr-badge` pushed right: padding 4 8, pill, 14/700, `rgba(255,255,255,.12)` on `#CBD5E1`; on the selected row `#EEF1F6`/ink2; "Closed" green `#DEF7EE`/`#066B49` on either (the latest layer; an earlier one had amber). Reference: rail x 16–248, card x 264–1264, y 79–783 under the top bar (f06).

**Dual rail (side layout)** (`app_shell.dart`, call 2): one container `#0E1322`, radius 16, no border, padding 0, gap 8, holding the side rail (88 wide, padding 12 8, at x 16, y 16 as on every screen) and the sub-rail (232, `#1C253B`, 1px `rgba(255,255,255,.09)`, radius 12, padding 12 8, no shadow, margin 8 8 8 0). The banner (training, offline) heads the content column above the page card, gap 16 (`ModeBanner(rounded: true)` as now).

**Current drawer** (`current_drawer_section.dart`, f06 = g11): head "Current drawer", pill "Drawer open" (ok) or "Drawer closed"; subtitle "Counter 1, opened 10:02 am by Aisyah R." (the session's `opened_at`, `opened_by`). Body `.k-hub-split`: grid `minmax(0,540px) 280px`, gap 20, top-aligned, max 840. Left, a ledger card: Opening float; Cash sales; Cash refunds (crimson "−RM 27.80", plain "RM 0.00" at zero); Cash pickups (1:15 pm, Faizal R.) "−RM 800.00"; total row "Expected in drawer" "RM 1,487.45". Right, the actions card: Add float (plus), Cash pickup (minus), Open drawer (banknote) as secondary 48 buttons full width, the divider, then "Count & close drawer" primary full width (disabled while closed).

**Drawer history** (`drawer_history_section.dart`, g13): head "Drawer history", subtitle "Counter 1, Mon 30 Nov", narrow; `.k-hub-measure` (max 600, gap 12) holding a ledger card. Rows: title 16/700 ink, the line under 14 muted; the amount right, "+RM 200.00" green / "−RM 800.00" crimson, or "No change" (`.k45-none`: 16/700 muted).

**End of day** (`end_of_day_section.dart`, g01, g07, g08): head (884) "End of day", pill; subtitle "Mon 30 Nov 2026, all counters". Body `.k-eod-split.k45-split`: grid `minmax(0,560px) 304px`, gap 20, max 884. Left column, gap 16: group label (`.k-eod-grp-lbl` 14/700 muted, 8 under) "Pre-close checks", a ledger card of rows; "Ready & automatic", a ledger card. **Check row** `.k-eod-row` (k45): min height 56, padding 8 16, gap 12, white, a 1px `#EDF0F6` line under; failing rows `#FFFDF7`. Icon 32 round with a 16 icon: failing `#FEF3C7`/`#92400E` alert-circle, done ok-bg/ok check, auto `#EEF1F6`/muted clock. Text (`.k45-rt`, column gap 4): title 16/700 ink; line 14/600 muted, crimson-free: failing lines in `--warn` 700. Right: the action as a 40 secondary button (`k-btn sm`), or "Done" 14/700 green, or "Auto" 14/700 muted. Right column: the Day summary card (`.k-hub-actions.k45-sum`, gap 12): "Day summary" 18/700 with "Offline" (14/700 crimson) at the right when offline; rows (`.k-eod-sum-row`: baseline, space between, 16/600 ink2, padding 4 0, amounts 800 ink, 4 apart) Gross sales, Cash expected (`summary.cash.expected`), Card & e-wallet (non-cash `collected`), Orders completed; the divider; "Close with manager PIN" (56 secondary, full width) or "Close day" (56 primary keycap, full width); "Print summary" (40 tonal, full width, printer icon).

**Day closed card** (`day_closed_card.dart`, g02, g10): centred in the page card (`.k-eod-closed-wrap`, no padding); card max 540, white, 1px `#DCE2EE`, radius 20, padding 24 32, a centred column with gap 16, shadow `0 16px 36px -18px rgba(15,23,42,.16)`. A 64 round ok-bg circle with a 32 check; "Business day closed" 28/800 line height 1.2, the line under 16 muted; the figure box (`.k-eod-zcard`: `#F6F8FC`, 1px `#DCE2EE`, radius 14, padding 16, gap 8, left-aligned) with the four rows of call 14 (`.k-eod-sum-row`); a row (gap 8) of two equal buttons, Print Z-report (secondary, printer) and Back to Cash & Setup (tonal); Lock POS for night (56 primary keycap, full width, lock icon); "Reopen from Tables or Takeaway." 14 muted.

**Devices** (`devices_section.dart`, g06): head "Devices", subtitle "Counter 1", narrow. A not-ready device: `.k-warn-card` (`#FFFBEB`, 1.5px `#F3CF7A`, radius 14, padding 16, gap 12, alert icon in `--warn`): name 18/700 ink, status 14/700 warn, Reconnect (40 secondary). The ready ones in a ledger card: name 16/700 ink with its caption (the kitchen printer's "192.168.1.41") 14 muted; pill "Ready" (ok) pushed right; Test (40 secondary) 12 after it.

**Counter & modes** (`counter_modes_section.dart`, g04 / g14): head "Counter & modes", subtitle "Counter 1", narrow; one ledger card (`.k45-set`): rows min height 56, padding 8 16, a `#EDF0F6` line under; title 18/700 (line height 22), the line under 14 muted (line height 16). The switch `.k-tg`: 48×28, radius 14, off `#CBD3E3`, on accent, a 20 white knob 4 in (on: 24 from the left). Menu sync: Sync now (40 secondary). Counter assignment: "Counter 1" 18/600 ink2 at the right. Language: three 40 buttons, the chosen one `sel` (accent-soft fill, accent border, accent-ink 800), the others tonal.

**The keypad card** (`lib/core/widgets/keypad_card.dart`, the prototype's `card45`, 760 = `PosDialogWidth.keypad`): `ApprovalCard` radius 20; a grid `1fr | 360`. Left: white, padding 24, column gap 16: title 28/800 line height 1.15, its line 16/600 ink2 4 under, 8 more under the pair; then the left content; a foot line pinned to the bottom (`.k45-note.k45-foot`: 16/600 ink2, min height 20, line height 20; crimson 700 when bad). Right: `#F6F8FC`, a 1px `#E2E7F2` line on its left, padding 24, gap 16: a 40 row with the value's label (14/700 ink2) and the 40 round × (`DialogCloseButton`), pulled up and right by 8; the value (`.k55-ph.k45-val`: 52 tall, radius 12, 1.5px accent border, padding 0 16, the amount 28/800 line height 1, tabular; "RM 0.00" in `#A3AEC2` 700 while empty); the keypad. Footer `ApprovalFooter`: padding 16 24, a `#EAEEF5` line above, the hint (one line, ellipsis) only when it adds a fact, Cancel (48 tonal, no lip: the dialog rule), the primary (48 keycap, min width 248, disabled until ready). The prototype drops hints that only repeat the screen: "Enter an amount", "Pick a reason to continue", "Enter the counted cash", "Pick a reason for the variance" are not shown; "More than the RM 1,487.45 in the drawer" is.
**The money keypad** (`lib/core/widgets/money_keypad.dart`, `.k62-pad`): 3 columns, gap 8, keys 52 tall: 1–9, "00", "0", ⌫; digits are keycaps (white, 1px `#D5DDEA`, radius 12, a 3px `#C4CEE0` lip, 28/800); "00" and ⌫ are flat (16/700 ink2; ⌫ a 24 icon). `PinKeypad` has Clear where this has 00: extract the shared key from `pin_pad.dart` rather than copy it.

**Add float / Cash pickup** (`cash_amount_dialog.dart`, f07): the keypad card. Title "Add float" / "Cash pickup"; line "Counter 1, RM 1,487.45 in drawer" (the expected cash; "Counter 1, no drawer open" before one opens). Left: the reason list (`.k08-rsn`: "Reason" 16/700 with the pill "Required" amber, "Selected" green once one is picked; `ReasonList` with the left pane's 12 inset); foot "Leaves RM 687.45 in the drawer." (Add float: the new total) once an amount is in; a pickup over the drawer: no foot, the hint "More than the RM 1,487.45 in the drawer", commit disabled. Right: label "Amount". Commit "Record pickup RM 800.00" / "Add float RM 100.00" (no amount: "Record pickup" / "Add float").
**Open drawer** (`open_drawer_dialog.dart`, f08): `PosDialog` narrow (440): "Open drawer", no line; the reason list (four reasons); footer Cancel (tonal), Open drawer (primary, disabled until a reason).
**Count & close drawer** (`count_drawer_dialog.dart`, g12): the keypad card, title "Count & close drawer", line "Counter 1". Left: the expected row (`.k45-expr`: `#F6F8FC`, 1px `#DCE2EE`, radius 12, padding 12 16, baseline, 16/600 ink2 "Expected in drawer", the amount 18/800 ink); the note line (call 7); the kept space with "Reason" and the variance reasons. Right: label "Counted cash". Commit "Close drawer".
**Clock out staff** (`clock_out_staff_dialog.dart`, g09): `PosDialog` regular (560), "Clock out staff", no line. A ledger card of the open clock entries (call 10; from `openClockEntriesProvider`, so offline works): rows min height 56, padding 8 16, gap 12, a `#EDF0F6` line under: avatar 36 (`#0F172A`, white initials 14/700: the latest layer forces navy), name 16/700 ink over role 14/600 muted ("You" for the signed-in person, else the role), "In since 9:56 am" 14/600 muted, then a 128 wide slot right-aligned: Clock out (40 tonal) or "Out at 2:31 pm" 14/700 muted (the button is replaced in place, so nothing moves). No PIN per row. Footer Done (tonal). With nobody clocked in: "Everyone clocked out" muted in the card.
**Clock in / out** (`lib/features/staff/ui/clock_dialog.dart`, a05 without its schedule): `PosDialog` regular (560), title "Clock in / out", line "Aisyah Rahman, Cashier". One bordered box (`.k40-clk`: 1px `#DCE2EE`, radius 14) with a row (min height 72, padding 8 12 8 16, gap 16): "Clocked in" 14/700 muted over "9:56 am" 28/800 (line height 32), "Counter 1" 14/600 muted, then Clock out (40 danger) at the right; not clocked in: "Not clocked in" over "—", and Clock in (40 primary). Footer: Switch staff (left, from the staff menu only: locks, as the lock button does) and Done (tonal). Toasts: "Clocked in at 9:56 am", "Clocked out at 2:31 pm".
**Summary report** (`summary_report_dialog.dart`, g03): `PosDialog` regular (560), "Summary report". Two fields side by side (gap 16): label 14/700 ink2 8 above a 48 select (radius 12, 1.5px `#C5CDDF`, 18/700, a chevron at the right): Counter, Business day. Under them a ledger card with rows min height 44, padding 8 16 (call 15's six). Footer: Done (tonal), Print (primary, printer).
**g19** is T3's `DayClosedView` with the approval "Open business day (Tue 1 Dec)": no change, a golden only.

### Part 5: wiring and strings

- `router.dart` (call 1), `app_shell.dart` (call 2), `lock_page.dart` (call 19), `staff_menu.dart:56-60`: the Clock in / out row opens the clock dialog for the signed-in person (drop `note: staffMenuClockLater`; the string goes if unused). The g15 golden changes (the row is enabled) and is regenerated.
- `cash_setup_page.dart`'s doc comment loses "The drawer, end of day and devices come later (T7)".
- **New strings** in `app_en.arb`, `app_ms.arb`, `app_zh.arb` under `cashSetup…`, `drawer…`, `endOfDay…`, `dayClosed…`, `devices…`, `clock…`, `summaryReport…`: the copy quoted in the calls and above. English with a `description`; MS and ZH with `"x-review": "needs a native speaker's review"`. Amounts through `formatRinggit`; plurals through ICU ("1 pickup" / "2 pickups", "1 issue" / "2 issues", "1 order still waiting for pickup" / "4 orders …").

## Pixel rules (the verifier's lessons from T5 and T6)

- The latest CSS layer wins: the values above are already the winners (`.k-lrow` padding 12 16, the badge's green "Closed", the navy avatar). Where you find two, take the later.
- Text with no line height of its own sits on the body's 1.45 with `TextLeadingDistribution.even`; a rule's own line height (1.2 titles, 1.15 card titles, 22/16 in Counter & modes, 20 notes) replaces it.
- CSS flex and grid share only the space left after padding and border: the 540 / 280 split and the 560 / 304 split are content widths inside the page card's padding.
- A keycap's lip counts against the bottom padding (the footer's 16) and hangs into the shadow's room; it doesn't grow the row.
- Muted ink is `#4B5565`.
- One overlay at a time, settled from the prototype's script: a dialog closes before the approval opens (call 5), Cancel there closes everything; Clock out staff opens over End of day and returns to it; the summary report opens over the lock or End of day.

## Tests

### `pos_rules`
`POS_CONTRACTS=… fvm dart test` in `packages/pos_rules`: `drawer.json` (23 cases run, the 2 training cases among them; the 4 refund cases skipped as T8), `clock.json` (13), every earlier file still passing (compare with the catch-up's pass and skip counts in its notes: T7 adds runs and removes skips, nothing else moves). Unit tests: `recordsAlsoChanged` (a cash payment filed to a drawer, one with no drawer, a card payment, a non-payment); `SyncReducers.apply` routing a `PaymentTaken` by its state; `DaySummary` (Part 1).

### Domain (`test/features/cash_setup/`, `test/features/staff/`)
`money_entry_test.dart` (sen first, 00, the 8-digit cap, ⌫, no leading zero); `drawer_test.dart` (figures and the pickup label from documents; history rows and their lines); `end_of_day_test.dart` (rows from a checks answer: failing, passed, the drawers row, the copy and plurals; close errors to `CloseFailure`).

### Controller (on a `Till` with `FakeSyncServer`, `test/helpers/till.dart`)
Extend `FakeSyncServer.respond` (`fake_sync_server.dart:94-110`) with `GET /business-days/{date}/end-of-day`, `POST /business-days/{date}/close`, `GET /business-days/{date}/z-reports`, `GET /reports/summary`, answering settable fields (`endOfDay`, `closeAnswer`, `zReports`, `summaries`) and recording the close requests (body, `Idempotency-Key`). Add `test/helpers/cash_fixtures.dart` (a drawer session's and a clock entry's JSON with the screenshots' figures, checks and summary answers as g01 / g07 / g02 draw them).
- Add float with no session → `DrawerOpened`; again → `FloatAdded`; pickup; no sale; count with and without variance: local documents, outbox rows with their `records`, the server's records after `sync()`, no `approval_missing`.
- A cash payment with a drawer open: one command, two records (the order with `drawer_session_id`, the drawer's `cash_sales` + rounding); no `cash_without_drawer`; the server agrees after sync; a refused cash payment refolds both. With no drawer: flagged, as T6.
- An outbox row from v2 (no `records`) still names its order.
- Clock in from the lock (envelope staff = the person), clock out by a manager, `already_clocked_in` when clocked in twice from two devices.
- End of day: `load` pushes first (the batch reaches the fake before the GET); close sends the body and the key, a retry after a lost answer reuses the key, each error code ends where call 12 says; after the close the day reads `BusinessDayClosed` once synced.

### Screen tests (`pumpPosApp`, `enterPin`)
- the hub: rail rows switch sections and routes; badges; the tab tap returns to Current drawer; the side layout draws one dual rail;
- Add float → approval → toast and figures; Cash pickup over the drawer disabled with the hint; Open drawer disabled until a reason; Cancel on the approval records nothing;
- Count & close: the calm difference line, then Close → red line and reasons, a reason → approval → "Drawer closed, short by RM 197.45";
- End of day: rows and pill from the fake answer; View orders → Orders tab; Clock out from g09 changes the row in place and reloads; Close with open checks asks a reason; Close day → Day closed card; Lock POS for night → the lock with its toast;
- the lock: Clock in / out → who + PIN → the clock dialog; Summary report online and offline; End of day → approval → `/cash-setup/end-of-day` signed in as the manager; Close Sunday → End of day for Sunday;
- the staff menu's Clock in / out.

### Goldens (`test/goldens/t7_golden_test.dart`, 1280×800, the Hungry House fixture, records seeded with the screenshots' figures)

| Golden | Reference | State |
| --- | --- | --- |
| `f06_current_drawer` | f06, g11 (the same screen) | open drawer: float 200.00, sales 2,115.25, refunds 27.80, one pickup 800.00 at 1:15 pm by Faizal R., opened 10:02 am by Aisyah R. |
| `f07_cash_pickup` | f07 | Cash pickup, 800.00 typed, Scheduled pickup not yet picked (commit disabled) or as the screenshot |
| `f08_open_drawer` | f08 | Open drawer, no reason |
| `g12_count_close_drawer` | g12 | counted 1,290.00, the calm "Difference: RM 197.45 short" |
| `g13_drawer_history` | g13 | the three movements |
| `g01_eod_open_checks` | g01 | three blocking checks failing, drawers counted, pickups 1 / 800.00 |
| `g07_eod_ready` | g07 | all passed |
| `g08_eod_previous_day` | g08 | as g01 for Sun 29 Nov (`PreviousDayOpen`) |
| `g09_clock_out_staff` | g09 | Aisyah R. (You) and Priya S. |
| `g02_day_closed` | g02 | Z-20261130-01, Faizal R. at 10:42 pm |
| `g10_day_closed_previous_day` | g10 | Z-20261129-01 |
| `g03_summary_report` | g03 | over the lock, the screenshot's figures |
| `g04_counter_modes` | g04, g14 (the same screen) | Counter & modes |
| `g05_change_pin` | g05 | T3's dialog over Counter & modes |
| `g06_devices` | g06 | the provider overridden with the prototype's six (the barcode scanner not connected) |
| `g19_open_day_approval` | g19 | Tables, a08 behind, the approval "Open business day (Tue 1 Dec)" |
| `g15_staff_menu` *(regenerated)* | g15 | Clock in / out enabled |
| `t7_add_float` | none (f07's twin) | Add float, "Opening float", 200.00, no drawer open |
| `t7_count_variance_reason` | none | after Close drawer with a difference: crimson line, reasons showing |
| `t7_drawer_closed` | none | the counted session: pill "Drawer closed", Count & close disabled |
| `t7_eod_offline` | none | the last answer, "Offline" on Day summary |
| `t7_eod_drawer_open` | none | the Drawers counted row failing |
| `t7_clock_dialog` | none (a05 without breaks) | clocked in 9:56 am |
| `t7_clock_who` | none | the lock's Clock in / out: who + PIN |
| `t7_side_rail_cash_setup` | none (j01's layout) | the dual rail on Current drawer |

## Expected differences from the references

- The figures are the seeded records', not live sales; times are the seeds'.
- End of day has a fourth Pre-close row, Drawers counted (the server blocks on it; the prototype has none), and "All tables & bills paid" reads "7 orders not paid" with View orders (no order type in the check's items; tables are T9).
- "Simulate all clear" / "Show 3 open" are gone.
- The Clock in / out dialog has no schedule, shift, breaks or Start break (decision 2).
- Devices is empty in the app until T12; the golden overrides it.
- Counter & modes: Training and Offline mode test disabled ("Not available yet"), plus T1's Layout row.
- Print buttons toast only (T12).
- The summary report's Counter list holds "All counters" and this counter only.
- "Card & QR batch" shows the day's non-cash total, not a terminal's settlement.
- g03's backdrop is the lock as T3 built it.

## On the emulator, against the real backend

The coordinator arranges this: it needs the shared Postgres and Keycloak, which is the user's call. Run the server from `apps/pos` as committed (B15r, 1187c728, or later): uncommitted work in `apps/pos` in this worktree belongs to other slices and must be set aside or run from a checkout the user agrees to. After the catch-up the app reads B15r's documents (training sessions on the outlet feed); if anything from the server doesn't parse, say what in the notes.
- **The server:** as slice-T6's, with a database `genie_pos_t7`: `migrate:fresh --force`, `pos:demo`, PHP's built-in server on :8799 from `apps/pos`, the dev APK with `{"FLAVOR": "dev", "API_BASE_URL": "http://10.0.2.2:8799"}` on `pos_tablet`. Pair (`pos:pairing-code MVM 1`), sign in as Faizal (098098), open the day.
- **Online:**
  1. Clock in from the lock as a cashier (`pos:demo`'s staff), then sign in as Faizal; Add float RM 200.00 "Opening float" with Faizal's PIN; a takeaway paid in cash with odd sen; Current drawer shows the sale with its rounding; Cash pickup RM 50.00; Open drawer "Change money"; Drawer history.
  2. Count & close with a variance and a reason.
  3. End of day: the checks (the cashier clocked in fails); Clock out staff; close with the PIN; the Day closed card; Lock POS for night; the lock shows the day closed; Summary report for the day.
  - On the server (psql in the container): the drawer session (`opening_float`, `cash_sales` = the payment's amount + rounding, `pickups`, movements, `counted`, `variance`, `variance_reason`, no `approval_missing`); the payment's `drawer_session_id` and no `cash_without_drawer`; the clock entries; the business day `closed`; the Z-report and its summary.
- **Offline:** stop the server; Add float and a cash sale go through and wait; End of day shows its offline state and refuses to close; start it again: the server matches.
- **Screenshots** in `docs/plans/pos/screens-T7/` (1280×800): `f06.png`, `f07.png`, `g12.png`, `g13.png`, `g01.png`, `g09.png`, `g02.png`, `g03.png`, `t7_side_rail.png`.
- **Clean up:** stop what you started, by PID, and drop `genie_pos_t7`.

## For the user (the build's default meanwhile)

**1. How staff clock in**
- **Decision:** when a staff member's clock entry starts.
- **Options:** (a) explicitly: Clock in / out from the lock screen (pick yourself, your PIN) or the staff menu; signing in doesn't clock in; (b) signing in clocks in whoever has no open entry, and Clock in / out is for clocking out; (c) both: sign-in asks "Clock in now?" when you have no open entry.
- **Recommendation:** (a). Under (b), a manager signed in only to run end of day (the lock's End of day signs them in) would be clocked in at closing time, and the Staff clocked out check would then block the close. (c) adds a question to every sign-in.
- **If you don't answer:** (a).

**2. Breaks and schedules on the Clock in / out dialog**
- **Decision:** a05 shows the scheduled hours, "Shift 1", "Breaks today 1 of 2", the last break and a Start break button. The backend has none of these: a clock entry is in and out only (B7).
- **Options:** (a) leave them out until a backend slice adds rosters and breaks; (b) a backend slice first (break start / end commands, a schedule from the Back Office), then the dialog as drawn.
- **Recommendation:** (a). Schedules belong to the Back Office (ADR-047's record of staff), which doesn't hold rosters yet; breaks without schedules can't say "1 of 2".
- **If you don't answer:** (a).

**3. Cash at Checkout with no drawer open**
- **Decision:** what Checkout does with cash when the counter's drawer isn't open.
- **Options:** (a) take it and flag it `cash_without_drawer`, as the server and the prototype allow, with nothing shown; (b) take it and say so on the Cash tab ("No drawer open on Counter 1"), with a way to Cash & Setup; (c) refuse cash until a drawer opens.
- **Recommendation:** (a) for now. (c) would stop a sale whenever no manager is at hand to approve the float, and (b) is copy the prototype doesn't have; the flag already reaches the server's review, and the open drawer is one tap away in Cash & Setup.
- **If you don't answer:** (a).

**4. How a counter's drawer starts the day**
- **Decision:** the prototype never shows opening a drawer with its float; it only reopens one on Add float.
- **Options:** (a) Add float with no drawer open opens one, the amount as its opening float (reason "Opening float"); (b) an "Open drawer with float" prompt the first time someone signs in at the counter on a new business day; (c) a separate "Open drawer session" button on Current drawer.
- **Recommendation:** (a): no screen the prototype lacks, and the reason list already names "Opening float". (b) can come later if cashiers forget.
- **If you don't answer:** (a).

**5. Money keypads: sen first everywhere?**
- **Decision:** the prototype (v0.8, "one rule, sen first") fills every money keypad from the sen side. T6 built Checkout's Cash keypad in whole ringgit; T7's drawer dialogs must take sen (a count of RM 1,487.45).
- **Options:** (a) T7's dialogs sen first, Checkout stays whole ringgit; (b) T7's dialogs sen first and Checkout moved to sen first in the same slice (its tests and goldens change); (c) whole ringgit everywhere (a drawer can't be counted to the sen).
- **Recommendation:** (b): one rule on one till, as the prototype says, and the change to `CashEntry` is small.
- **If you don't answer:** (a) in T7, and (b) as a follow-up fix once answered.

The coordinator words them in chat. The build doesn't wait on any.

## Backend: no change needed

T7 builds on B7 as committed. Gaps it works around, none blocking:
- no breaks, schedules or shifts on a clock entry (decision 2);
- `orders_cleared` items carry no order type, so End of day can't say "7 open tables" (adding `type` to the items is a small B-slice change, worth it with T9);
- no counter list for the summary report's Counter list;
- no card settlement record: `card_settlement` always passes with a note;
- no device status endpoint (devices are the tablet's own, T12);
- no command or endpoint to print a report (T12 prints on the tablet).

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes; `fvm dart analyze` and `POS_CONTRACTS=/private/tmp/claude-502/s/647048544139/scratchpad/contracts-1187c728/apps/pos/resources/contracts fvm dart test` in `packages/pos_rules` pass. The dev debug APK builds (`fvm flutter build apk --debug --flavor dev --dart-define-from-file=config/dev.json`, or the README's command).
- `grep -rn "'T7'" apps/pos-terminal/packages/pos_rules` and `grep -rn "T7" apps/pos-terminal/lib` find nothing left to do.
- Each golden has been opened next to its screen, and the differences are in the notes.
- `git status` lists only `apps/pos-terminal/**`, `docs/plans/pos/notes-T7.md` and `docs/plans/pos/screens-T7/` (if the emulator ran).
- Don't edit `docs/plans/pos/plan.md`, the contracts, the PHP app, or the prototype.

## What later slices need from T7 (write them in the notes' "For later slices")

- **T8:** `DrawerReducer.cashRefunded` and `recordsAlsoChanged` for `OrderRefunded` / `PaymentRefunded` (`refund.drawer_session_id`); the 4 refund cases of `drawer.json`; Current drawer's Cash refunds row fills itself.
- **T9:** End of day's "All tables & bills paid" as the prototype words it ("7 open tables", View tables), once the check's items say which orders are tables.
- **T12:** printing the Z-report and the summary report; kicking the drawer on Open drawer and on cash; `DeviceStatusList` and Test / Reconnect.
- **T15:** View orders landing on the Orders hub's pickup list.
- **T16:** the Training and Offline mode test switches in Counter & modes; the drawer actions and the close already hide on the mode provider (call 24), so T16 only replaces the provider; a practice cash payment never touches the drawer.

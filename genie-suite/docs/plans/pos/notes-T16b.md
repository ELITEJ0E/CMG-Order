# Notes T16b: training mode's screens

*The builder's memory for [slice-T16b.md](./slice-T16b.md). Read the map, then this file, then code. Written 17 December 2026 from reading only, with T16a built but not committed. Symbols, not line numbers.*

**State:** planned, nothing built. Wait for the coordinator's word: T16a's commit and T15b's fixes (the availability dialog, `core/widgets/toasts.dart`) come first.

## 1. Call 14: an end the server refuses

**What the server can refuse a `TrainingEnded` for** (`TrainingReducer`, `StaffChecks`; `TrainingSession.php` itself holds no rule):

| Code | When | The server afterwards |
|---|---|---|
| `staff_not_found` | It has no such staff member in the Tenant | Still in training: every real order is refused, `training_mode` |
| `training_session_not_found` | It never took the start (refused: unknown staff, or `training_in_progress`), or the session is another device's | Not in training, unless by an older session it still has open |

- A deactivated staff member, or one no longer at the outlet, is flagged and accepted. Deleting staff in the admin API only deactivates them, so `staff_not_found` needs a server restored from a backup or a wrong database. Very unlikely; costly if it happens.
- An end sent twice is accepted and changes nothing.
- `RefuseInTraining` (close day, floor, 86, members) also answers 409 until a good end has *arrived*. So just after an offline end "End training first." is wrong there too.

**What the till does today** (read, not run): the engine marks the end refused and folds the session again without it. The session is open again, so the till goes back into training by itself, with only the banner to show it.

**What I build**
- The notice gets a third case, `resumed`: training came on and no Start here did it. Same steps as call 5 (close dialogs, home, dialog with OK). Words: "Training mode is still on" / "It couldn't be ended. Ask someone else to end training before you sell."
- The second end passes when someone the server knows makes it. I don't send it in the starter's name by itself: `ended_by` would be false.
- Test: the fake server's `staff` without the one who ends; a refused end, the notice, an end by another, then a real sale that reaches the server.

**What the till can't fix.** Real sales rung up between the refused end and its answer are refused with `training_mode` and leave the tablet's lists. They stay in the outbox as refused, and no screen shows refused commands. Offline, that can be hours of sales. The test records this too. The cure is the server's rule: take an end from a staff member it doesn't know and flag it, since the end only makes the device real again. That changes B15's contract and its shared case "an unknown staff member is refused", so I leave it. **For the coordinator.**

**Words for `training_mode` when the till is not in training:** "Training has just ended. Try again." One helper, `trainingRefused(l10n, {required bool training})`, used by `ticketRefused` (8 callers), `historyRefundRefused`, `move_merge_words`, `floor_save_words`, the close-day, availability and member answers. The caller passes the mode of now.

## 2. What the map has wrong or leaves open, and how it is settled

1. **Call 5's example is wrong.** An approver who lost the permission does not get the start refused: the server applies it, flagged. A start is refused only for an unknown starter, a session ID used already, or a session still open. The call stands; the tests use the fake server without the starter, and a snapshot without the session.
2. **Call 6, "earlier":** only `startedAt` before today in outlet time. `PreviousDayOpen` adds nothing (training left on overnight has an old `startedAt`) and would end a session a manager started today while closing yesterday.
3. **Call 6 doesn't go home.** "End of day" and "Close Tuesday" on the lock sign the manager in and open End of day; going home would throw them out. Nothing practice is on screen at a sign-in. So `TrainingNotice { ended, leftOn, resumed }`: `leftOn` shows the dialog only, with the words of `ended`.
4. **The session's document** is read once at the sign-in, from `RecordStore.read`. No new stream. One this app can't read is left on.
5. **What counts as "without a button".** `TrainingMode` remembers the ID it started and the ID it ended. The notice compares session IDs, not on and off, and only between values that have loaded: a start-up gives none. No notice when the tablet is no longer paired. If the submit throws, the ID is forgotten.
6. **A double tap on End** sends one command: `end` does nothing for a session it has ended already, since the stream is a step behind the store.
7. **Leaving Checkout needs care** (call 3). Three traps, read in the code:
   - Its `bookOrderProvider` listener runs `_leave` when the book changes and toasts that the order is gone. `_leave` must be silent when the order is not of the book of now.
   - The Order tab's branch keeps Checkout mounted behind Tables after `go(Routes.home)`, with its listeners paused. Coming back would show a dead practice order. So: go to the branch's own root first, wait a frame, then home.
   - Closing the Paid card from outside answers null, which `showPaidCard` reads as "No receipt", and `_take` then toasts and navigates. So in call 5 the page is left first and the dialogs are closed after that frame: both check `mounted`.
   One helper in `training_flows.dart` does this for `endTraining` and for the notice.
8. **`AppShell` is one widget for all tabs**, so one listener. It becomes stateful through a small host beside the dialog, which also looks at the notice when it mounts (one that came on the lock).
9. **Start with the day not open** has no words in the map. `BusinessDayClosed` and `PreviousDayOpen` both: toast "Open today's business day first." New string.
10. **A refused start or clear:** the app's "That change wasn't made" toast (`orderRefused`).
11. **`PracticeHistory.page` takes the filters, not a `HistoryQuery`**, and gives every row with no cursor. The query names a business date, which practice has none of, and can't say "not finished". Rows newest first by `openedAt`, then ID.
12. **`HistoryStatus.of`** gives `notFinished` for open and held; merged stays null and is not listed. It shows under All only. The detail's line says "ordered at" for it. `order_history_test` expects null today: changed on purpose.
13. **`HistoryFilters`:** "on" is `period == lastHour`, since each mode has its own default. `cleared()` takes the default period from the notifier.
14. **Search** matches as the server's does (contains, any case), so the two modes behave alike. It does not fold accents.
15. **The practice detail** watches `bookOrderProvider(orderId)`, so a refund shows at once. It gives no `serverJson`.
16. **The clearing count** leaves out merged orders, as the list does.
17. **Print on a practice order** still says "Receipt printed" until T12. Copy per payer too. Both stay on.
18. **`order_detail.dart` must be edited** (`refundabilityOf`, `RefundNote`, `OrderContext.ordered`). It carries uncommitted formatting: the coordinator must say whether that goes in first. `floor_key.dart` is not touched.

## 3. Build order

Each step ends green.

0. `git log -3`, `git status`; read again what changed in `toasts.dart`, the availability dialog, and T16a's files if its verifier had fixes.
1. Strings in three languages and the l10n build; `trainingRefused` and its callers; `endOfDayToastTraining` goes.
2. `TrainingMode` (started and ended IDs, the double tap), `training_notice.dart`, with container tests on `Till`: call 5, 6 and 14.
3. `training_flows.dart`, the dialog and its host, the banner, the switch, Checkout's `_leave`. `training_flows_test`, `training_notice_test`.
4. Blocks: Day closed's Open, View orders; `trainingBlocks` in the discounts sheet, find member, availability. `training_blocks_test`.
5. Marks: `TrainingTag`, `PaidFrame.tag`, the receipt buttons' disabled state (`PaidReceiptButton.onPressed` is not nullable today), the refund note, `refundabilityOf`.
6. `PracticeStore.watchCount`, `clear`, `history`; the clearing row; `practice_clear_test`.
7. `practice_history.dart`, `OrderHistory` by the book, the words, the date on an earlier day's row. `practice_history_test`.
8. `t16b_golden_test.dart`, its images alone; each new screen beside its reference once, by eye. Differences listed here.
9. `fvm flutter analyze`, the app with `--exclude-tags golden` (and `pos_rules` only if touched), then the existing goldens compared without updating. Output to `/private/tmp/claude-502/s/960804821398/scratchpad/t16b-final.txt`. No `flutter_tester` left.

**Size:** one slice. If it must be cut, after step 5: starting, ending, blocks and marks stand alone, and history and clearing (6, 7) touch other files. Between the two, Order history in training would still list real orders with Refund hidden.

## 4. Test helpers to use

- `helpers/till.dart` `Till` (`goOffline`, `sync`, `payOrder`, `practice`, `book`, a clock the test moves) with `FakeSyncServer` (`staff` is the list it knows and serves: change it after the till has synced; `refuseNextBatch`, `batches`, `records`).
- `helpers/training.dart`: `storeTraining`, `storeTrainingEnded`, `startTraining(tester, container)` (clashes with the new flow's name: import one with a prefix), `keepsOutletOrders`, `outletRows`.
- `helpers/pump_app.dart` `pumpPosApp` (lock: `signedIn: null`; `businessDay`; `layout` for the side rail), `enterPin`; `helpers/order_screen.dart`; `helpers/split_orders.dart`; `helpers/queue_orders.dart`; `helpers/orders_screen.dart` (`pumpOrders`, `FakeOrderHistoryRepository`); `helpers/cash_setup_screen.dart`; `ApiHarness.restart()`.
- `storeTraining`'s session starts 10 December 2026, 14:00; the tests' now is 14:31 that day.

## 5. Risks

- **Navigation after an end** (2.7) is where a fault would put staff on the wrong order. Tested with a takeaway, a table's and a split Checkout, a card open and not, then back to the Order tab.
- **The history waits for the book.** Tests that build `OrderHistory` without a paired tablet may stay loading; they get the book as T16a's do, not a guess in the provider.
- **History filters reset when the mode changes.** Meant: no row or filter of the other mode.
- **A disabled Paid card button and the tag change a shared frame.** Outside training nothing may move: `e15_paid_receipt_choice`, `e23_guest_1_paid_card`, `e26_amount_1_paid` must still match.
- **30 days of practice orders are decoded in one read.** A few hundred is what the map expects. The status filter goes in SQL, the search in Dart.
- **The existing `app_shell_test` "End training ends it"** now also gets a toast.

## 6. For the user

Nothing new. The map's five questions are built at their defaults.

- **The server rule of call 14 is with the user.** Built against the server as it is: an end refused for an unknown staff member reopens the session on the till, with the `resumed` dialog; the real sales sent in between are refused and dropped. Changing that needs a server rule.
- **`order_detail.dart`'s uncommitted formatting** goes into this slice (the coordinator's word).

## 7. As built

One slice: starting and ending, the notices, blocks, marks, practice history and clearing.

**Departures from the plan above**
- **A fault outside T16b, fixed:** `RecordStore._write` wrote each row as a data class, which drift turns into a companion that leaves a null column out of the update. A refold that took an end back (call 14) put back `ended_at: null` in the document but left the row's `endedAt` column set, so `openTrainingSession` still read the session as ended and the till stayed out of training. Each row is now written with `toCompanion(false)`. The same held for an order's `closedAt` and a clock entry's `clockedOutAt` after any refused command that had set them.
- **`resumed`** is told when a session comes on that this till did not start, or that it started and its End of came back refused (`startedHere && !endedHere`); 2.5's rule alone missed the second.
- **The `startTraining(tester, container)` test helper** now marks the session as this till's Start (`TrainingMode.startedHereForTest`), else the store write reads as a session nobody here started and the `resumed` dialog shows. `pumpOrders(training: true)` uses it instead of overriding the mode alone, so the history in training lists practice orders.
- **A server `training_mode` refusal while the till is not in training** reads "Training has just ended. Try again." everywhere: ticket, Checkout, Queue, refunds, close day, floor save, availability, members. In training those screens are blocked before anything is sent, so the server can only still be in training because it hasn't had the end yet. Six existing tests changed their expected words.
- **Ending away from Checkout stays on the screen**; only a Checkout is left for home (as planned). The banner's End with nobody signed in asks who ends it (`confirmStaff`).
- **`order_doors_test`** gains a `practiceOnly` set: `practice_history.dart` and `training_flows.dart` name the practice store on purpose; `training_notice.dart` joins `outletOnly` (it reads the session record).
- **The history's "Clear the filters" line in training** is `trainingClearHint` ("…every practice order."), not the business day's.

**Not built:** the goldens `t16_part_paid_card` and `t16_queue` (the part card and the Queue carry the same tag and number code as the Paid card and ticket shown). No new test for ending at a Checkout (a takeaway's, a table's, a split's): the emulator check should try them.

**Goldens**
- New (8): `g14_training_on`, `t16_order_training`, `t16_order_training_rail`, `t16_paid_card`, `t16_history`, `t16_ended_dialog`, `t16_clear_row`, `t16_lock_training`.
- Out of date because of T16b: `g04_counter_modes` (the Training switch is on offer, 0.07 %). `h02_training_offline` was already failing at the same 0.08 % before T16b, as were 13 others (t8's history and refund images at 0.03 %, t10c, t10d, t9c's lock): unchanged by this slice.
- Compared by eye against the map's measurements of the Paid card's tag (24 high, `#FFDF68`, radius 6, padding 0 8, 14/700): the tag first stretched the card's width and now fits its words. The other screens have no prototype; they reuse the app's parts.

## 8. After the verifier (17 December 2026)

Each finding of the verifier and of T16a's emulator check, closed in tests first. Not committed.

**Faults found and fixed (both in T16b's code)**
- **An action tapped together with End training** (`training_checkout_test`, "an action tapped together with End training", the two taps raced in one turn at 0 to 64 microtask steps apart). The practice Paid card could show for a frame with training already off (Confirm, then End), and the till could say "Training has just ended. Try again." or "End training first." after "Training mode off" for a practice command the end refused. Fixed:
  - `practiceEndedUnder` (`training_flows.dart`): a `training_mode` refusal of a command sent to the practice book is silent; the end's own toast stands. Used by `CheckoutPage._run` and the ticket's `_TicketRunner.run`.
  - `leftWithMode`: Checkout drops a payment's card, the part's card and its "leave" when the order was practice and the mode has ended since (or the book has changed).
  - The ticket's Undo does nothing once the book has changed under it.
  - `leaveForHome` closes dialogs first, then a Checkout, then goes home.
- **`trainingBlocks(context, {toast})`** reads through the context's container, so a widget without a `ref` (`find_member_flow.dart`) uses it.

**The findings**
1. Ending at a Checkout: done, `test/features/shell/training_checkout_test.dart` ("End training at Checkout"). Takeaway, a table's and a split's; nothing paid, a part paid, the Paid or part's card open (ended by the server's snapshot). Each goes home with the real ticket back and nothing sent. It passed before the fixes; the faults were in the races above.
2. The blocks: done, `test/features/shell/training_blocks_test.dart`.
   - Members: the takeaway's and a table's member row, and Checkout's Discounts & vouchers' Find member.
   - The 86 dialog: from the takeaway's and from a table's menu.
   - The floor editor.
   - Day closed's Open: on Tables and on Takeaway.
   - View orders on End of day's two rows.
   - Each checks the words "End training first.", that no dialog opens and that nothing is sent (no member lookup, no availability request, an empty outbox). Seven of the nine fail with `trainingBlocks` never blocking. The floor editor's block and the hidden View orders don't go through `trainingBlocks`.
3. Done.
   - End on the lock with a PIN (Cancel, then Priya's PIN): `training_flows_test`. It checks that nobody is signed in and that `TrainingEnded` carries Priya's ID.
   - Start and end offline, on the screen: `training_flows_test`. Through the server: `training_notice_test`, with both commands accepted in order once online and no notice.
   - Clear asks a manager (a cashier isn't offered; Cancel keeps the orders): `training_flows_test`.
   - Past midnight with nobody signing in: `training_notice_test`. Training stays on, no notice, nothing sent.
4. Email, QR e-receipt and Tax invoice off in training, with the tag and the line, while Print and No receipt stay on; tapping the off ones opens nothing: done.
   - `checkout_screen_test` ("the Paid card", in and out of training, no outbox row).
   - `split_screen_test` (the part's card and the final Paid card).
5. Refolds of `closedAt` and `clockedOutAt` after a refused command: done, `sync_engine_test` ("rejected"). Both fail with `toCompanion(true)`.
6. `find_member_flow.dart` uses `trainingBlocks`: done.
7. `dart format`: done for `checkout_page.dart`, `paid_card.dart`, `practice_store.dart` and the files this round changed. Left unformatted, not T16b's: `floor_key.dart`, `floor_editor_areas_save_test.dart`, `move_merge_session_test.dart` and `t9c_golden_test.dart`.

**T16a's emulator findings**
- **A** (Undo after End showed "(order_not_found)"): already gone with T16b, whose refusal words replaced the raw code. The race still put "Training has just ended. Try again." after "Training mode off". It is now silent (`practiceEndedUnder`, Undo bound to its book).
- **B** (the practice Paid card after End): T16b had cut it to a one-frame flash with training off (End 8 to 64 steps after Confirm). At 0 to 4 steps the end won, with the wrong toast. Now no frame and only "Training mode off".
- **C** ("Order TR-… is no longer on this ticket" on the real ticket): already gone with T16b. No practice number shows at any timing; the "Training has just ended. Try again." it left is now silent too.

**Checks:** analyze clean; 1,544 pass without goldens. The goldens fail 16, all known: t8's ten and t9c's lock (notes-T15a), t10c and t10d's two (notes-T15a), `h02` (notes-T16a), `g04_counter_modes` (section 7). No golden was regenerated or added; the fixes change no screen's look.

**For the emulator check**
- Tap Confirm and End training as close together as you can, several times; the same with an item added, then Undo, then End. Expect only "Training mode off", no Paid card, and the real ticket untouched.
- End at a table's Checkout and at a split's, with a part paid and with its card open.
- End on the lock with a PIN while offline, then go online: the session closes on the server, and no notice shows.

## The emulator check's fixes

From [check-T16b.md](./check-T16b.md), findings 1, 2 and A1. Tests: whole app 1,668 passed (1,664 before), analyze clean.

1. **A practice toast's Undo over the real ticket after End training.** Cause: the old mode's toast stayed until "Training mode off" replaced it, a beat after the stored mode flipped. Fix: `Toasts.build` listens to `trainingModeProvider` and dismisses the toast on any switch, either direction (also an overnight end); the switch's own toast is marked `aboutModeSwitch: true` (`ToastMessage`, `Toasts.show`; `startTraining` and `endTraining` in `training_flows.dart` pass it) so the flip that follows does not clear it. Test `toasts_test.dart` "no toast of the mode being left stays once the mode switches" (start and end); seen failing without the listener. Emulator: add Garlic Bread in training, End training, watch the first frames; the same on Start with a real toast showing.
2. **"Offline since" restarting after the background.** Cause: not the pause itself (a pause and resume while already offline keeps the time; test added). `ConnectionTracker.failed` recorded the first failure at the resume check when the last answer was older than `staleAfter` (nothing is checked in the background, so the status still read Online until then). Fix: such a failure is not recorded as the first; `statusAt` falls back to the last answer, the earliest time known. Tests `connection_monitor_test.dart` "offline since the first failure, through pause and resume" (passed before) and "gone while in the background: offline since the last answer" (seen failing before the fix). Not done: surviving a process restart (the Android system may kill the app in the background; then the time restarts at the next failed check) needs storing the time, so left. If the emulator's 1:58 was a killed process, this fix will not show it; try with the app only backgrounded (Home, 7 min, back).
3. **Toast over the availability dialog's footer, keyboard up.** Cause: bottom = keyboard + 24 px lands on the footer of a dialog `KeyboardLift` sized to the room above the keyboard. Rule (every dialog, no special case): with the keyboard up the toast goes to the top of the screen (safe-area top + 24 px); without it, nothing moves. No place is entirely free: the top covers the dialog's title or the top bar, which are not tapped next (behind a dialog the bar is under the scrim); the cost is a page with the keyboard up and a control at its top (a toast there for 2.6 s is the least harmful found). A placed toast (Checkout) also goes to the top then. Tests: `toasts_test.dart` keyboard test now expects top 24 and bottom above the keyboard (fails with the old bottom); `availability_screen_test.dart` "a toast with the keyboard up covers no footer action" (the toast's vertical band clear of Refresh menu; seen failing with the old bottom). Emulator: search "cafe", Mark sold out on Café Latte, keyboard up: the toast at the top, the footer whole. No golden changes.

## The mode's toast, second fix: built (17 Dec 2026)

*After the emulator re-check (check-T16b.md, "The fixes, tried again (febdc4c2)", finding 1): the practice "added / Undo" toast still shows about 0.14 s over the real ticket after End training, then fades under "Training mode off"; a ghost the other way too. A fixer read the code and planned this; it is built as planned.*

- **Cause 1, late clear:** `Toasts.build` (`lib/core/widgets/toasts.dart`) clears through `ref.listen(trainingModeProvider)`; `trainingMode` and `orderBookProvider` (`features/sync/domain/order_book.dart`) both follow `trainingSessionIdProvider`, so the ticket flips on the same emission and the toast is cleared one hop later.
- **Cause 2, a fade:** `dismiss()` sets the state to null and `ToastHost`'s `AnimatedSwitcher` (`motion.enter`, 180 ms) fades the old child out.
- **The change:** `ToastMessage.training` (set in `Toasts.show` from `ref.read(trainingModeProvider)`; `aboutModeSwitch` kept); `ToastHost.build` watches `trainingModeProvider` and treats the message as none when `!message.aboutModeSwitch && message.training != mode`; the `AnimatedSwitcher` keyed by the mode, so a flip starts a fresh one with no outgoing child (a cut, not a fade). The listener stays only to free the state and its timer.
- **The test (must fail today), in `toasts_test.dart`:** a `ToastHost` beside a probe showing `orderBookProvider`'s mode; `trainingSessionIdProvider` overridden with a `StreamController<String?>`; show "added / Undo", flip, pump in 16 ms steps to 400 ms; in every frame where the probe shows the other mode, the old toast's text is not found (no fading copy either); both directions; "Training mode on/off" shows for its full `motion.toast`.
- Then try again on the emulator (film both switches, as the re-check did; its scripts: `/private/tmp/claude-502/s/996363073064/scratchpad/c`).
- **Checks:** analyze clean; the app without goldens all pass; goldens: the same 16 known out of date fail as after T17b2b, by name. The two frame-by-frame tests fail at frame 0 on the old `toasts.dart` and pass on the new. The emulator films pass in both directions (the end of [check-T16b.md](./check-T16b.md)).

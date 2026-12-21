# Slice T16b: starting training, ending it, and what staff see

*The map for T16b's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`, after [slice-T16a.md](./slice-T16a.md) is built and checked: it holds the two stores apart, and this part opens the door to it. Read also `notes-T16a.md`, the prototype's [training.md](./prototype/v0.8/training.md), and the first section of [pixel-rules.md](./pixel-rules.md). Line numbers: the working tree of 17 December, so go by the symbol. Notes: `notes-T16b.md`.*

## 1. Goal

- A manager's approval starts training from Counter & modes. Anyone ends it, from the same switch or the banner, on the lock too. Both work offline.
- Staff practise orders, tables, kitchen rounds, every payment method, splits, discounts, voids and refunds. What touches something real is blocked, and says so.
- Practice looks like practice: the banner, `TR-` numbers, the Paid card's tag.
- Practice orders are kept 30 days, can be looked up in Order history while training, and can be cleared.
- Nobody goes on selling without knowing that the mode has changed.

**Left out:** printed TRAINING receipts and their case (T12); the customer screen (T13); card terminals (T14); the Offline mode test switch (question 5).

## 2. Calls

**Starting and ending**

1. **Start only from the switch**, with the day open (question 3). `requestApproval(Permission.startTrainingMode, …)` as `_startTraining` has it, then the toast `Training mode on`. A real order on the ticket, held orders, seated tables, an open drawer and unsent commands don't stop it: they wait in their own store and are back at the end (T16a, call 13). No warning, since nothing is lost.
2. **End asks nothing when someone is signed in.** On the lock the server still needs a name for `TrainingEnded`, so `confirmStaff` asks who and for their PIN. They are not signed in by it.
3. **Ending leaves Checkout.** The order being paid is practice, so the screen goes to `Routes.home`. Other screens stay and show the real data. Starting stays on Counter & modes.
4. **An order left unfinished at the end** leaves the ticket, the floor and the Queue, and stays in practice history as "Not finished" (question 4).
5. **The mode can end without this tablet:** the server refuses the start (the approver lost the permission while the tablet was offline), or a new snapshot has no session. Then every dialog closes, the screen goes home, and a dialog that needs OK says sales are real from now on. A toast is too easy to miss when the next order is real money.
6. **Training left on from an earlier day ends itself** at the next sign-in, in that person's name, with the same dialog (question 2). "Earlier": the day is `PreviousDayOpen`, or the session's `startedAt` is before today in outlet time. Without this, the morning's first sales would be rung as practice.
7. **A dialog open at the moment of an end** is closed only in calls 5 and 6. The banner can't be tapped behind a dialog.

**What works, and what doesn't**

| In training | |
|---|---|
| Orders, notes, holds, discounts and their approvals, voids, split bills, bill print | Work, on practice orders |
| Tables | All free at the start: only this session's practice tables show. The lock's figures count the same |
| Queue | This session's rounds only. Real rounds keep cooking: the kitchen has its tickets |
| Cash, card, DuitNow QR, e-wallet | Work, with no open drawer needed. Nothing is charged |
| Refunds | A practice order of this session only |
| Clock in and out, menu sync, language, reports, drawer history | Real, as always |
| Member on an order | Toast `End training first.` (built) |
| 86 dialog | The same toast (built by T15b) |
| Floor plan editor | The same toast (built) |
| Email receipt, QR e-receipt, Tax invoice | Disabled on the Paid card, with a line under them: a practice receipt must reach no customer |
| Current drawer, Count drawer, closing the day | Their actions are hidden (built) |
| View orders on End of day | Hidden: it would open practice orders under a list of real ones |
| Opening the day, from the Day closed card | The same toast |
| Real orders in Order history | Not shown: the page lists practice orders. So no real order can be refunded or reprinted by mistake |

**Marks**

8. **The number is the mark.** `TR-T1-0001` shows wherever an order number does: ticket, held orders, Checkout, Queue, history, refund, toasts. No extra tag on those screens; the banner is on all of them.
9. **The Paid card has the prototype's tag**, also on each split part's card: that is where staff would tell a customer they have paid.
10. **A practice refund says so:** the note under the detail's ledger ("The refund comes out of the Counter 1 drawer.", "… goes back to the card.") reads `Practice refund. No money goes back.`

**History and clearing**

11. **Practice history is read from the tablet**, so it works offline. It lists every practice order kept, newest first, with the filters and search it has. The Period pill reads `Last 30 days` in place of `Today` and is the default. A row from an earlier day shows its date.
12. **Orders of an earlier session can be looked at only:** no Refund, and the practice store would refuse it.
13. **Clearing** is a row in Counter & modes, shown when there are practice orders and training is off: `Practice orders`, `{n} on this counter, kept 30 days`, button `Clear`. A manager's approval (question 1), then all are deleted at once, for good.

**A refused end** (added 2026-12-17, from T16a's planning)

14. **If the server refuses `TrainingEnded`, it still has the device in training and refuses every real sale sent after it.** By the Dart reducer, a staff member the server doesn't know would do it. Read in `Domain/Training/TrainingSession.php` what the server can refuse an end for, and make sure the till shows it and can send an end that passes; a test covers a real sale made after a refused end. If only the server's rule can fix it, say so in the notes instead of changing B15's contract. The wording of `training_mode`, "End training first.", is also wrong when training has just ended: give that case its own words.

## 3. Files

**New**
- `features/shell/domain/training_notice.dart`
  ```dart
  enum TrainingNotice { ended }                          // calls 5 and 6
  class TrainingNotices extends Notifier<TrainingNotice?> { void dismiss(); }   // kept alive
  ```
  It listens to `trainingModeProvider` and `signedInStaffProvider`. On to off without `TrainingMode.end` from a button: notice. Signed in with an old session: `end(staffId:)`, notice. A start-up without a session gives none.
- `features/shell/ui/training_flows.dart`
  ```dart
  Future<void> startTraining(BuildContext context, WidgetRef ref);   // approval, start, toast
  Future<void> endTraining(BuildContext context, WidgetRef ref);     // confirmStaff on the lock, end, home from Checkout, toast
  Future<void> clearPractice(BuildContext context, WidgetRef ref);   // approval, clear, toast
  bool trainingBlocks(BuildContext context, WidgetRef ref);          // in training: toasts trainingEndFirst, true
  ```
- `features/shell/ui/training_ended_dialog.dart`: `showPosDialog(dismissible: false)`, title, one line, `OK`. `AppShell` shows it, so one that arrives on the lock waits for the sign-in.
- `features/orders/data/practice_history.dart`: `PracticeHistory(PracticeStore)` with `page(HistoryQuery, {cursor, limit})` and `detail(id)` in the shapes of `OrderHistoryRepository`. Filters and search run in Dart over the kept orders (at most a few hundred). The rows are built with the rules `HistoryRow` has for the server's: voided lines out, tenders distinct in order, total without rounding.
- `features/checkout/ui/training_tag.dart`: `TrainingTag`.

**Changed**

| Place | Change |
|---|---|
| `practice_store.dart` (T16a) | `Stream<int> watchCount()`; `Future<int> clear()`, which throws `training_mode` while a session is open; `history()`: all but the open session's unfinished orders |
| `training_mode.dart` | `end` records that a button ended it, before it submits |
| `counter_modes_section.dart` (46) | The switch works and the whole row is its target; debug `_startTraining` (261) goes; the clearing row goes under it. The Offline mode test row stays as it is |
| `mode_banner.dart` (104) | `endTraining(context, ref)` |
| `app_shell.dart` | Listens to the notice: closes dialogs (`rootNavigator`, `popUntil` the first route), `go(Routes.home)`, dialog |
| `day_closed_view.dart` `_open` (38) | `trainingBlocks` first |
| `end_of_day_section.dart` (163, 416) | View orders hidden in training |
| `paid_card.dart`, `part_paid_card.dart`, `paid_parts.dart` | `PaidFrame.tag` under the rows; Email, QR and Tax invoice with `onPressed: null` and the line. Training is read from the order's `trainingSessionId`, not the mode, so a card left open can't change |
| `order_history.dart` `_page` (508), `_watch` (558), `orderDetail` (608), `_start` | The source by the book: practice rows don't sync first and don't read pending commands. `build` watches the book, so a switch starts again with no row of the other mode |
| same file, `HistoryPeriod` | `last30Days`, offered only in training, as `today` is only outside it |
| `history_words.dart`, `history_table.dart` (214, 431) | The period's words; the date on an earlier day's row; "Not finished" |
| `order_detail.dart` `refundabilityOf` (219) | Takes `String? trainingSessionId` in place of `training`: allowed when the order's session is the same, else `training`. Also in `order_detail_dialog.dart` (129) |
| `order_detail.dart` `RefundNote` (164) | `practice`, and its words (call 10) |
| `discounts_sheet.dart` (223), `find_member_flow.dart` (44) | Already right. Use `trainingBlocks` so the words live once |

## 4. Screens

| Screen | Page | Notes |
|---|---|---|
| Counter & modes, on and off | [training.md](./prototype/v0.8/training.md), its Counter & modes section and "Starting and ending" | `_ModeRow` and `PosSwitch` as they are |
| Banner on each screen, both layouts | same, "Banner", "What moves" | Built; check Checkout, the split screens and the lock by eye |
| Paid card tag | same, "What a practice order looks like" | 225×24, 16 under the payment rows, fill `#FFDF68` (add to the app's own colours if no token has it) |
| Clearing row, the ended dialog, "Not finished" | none | Parts the app has: `_ModeRow` with Sync now's button; the size and buttons of `discard_checks_dialog.dart`; the history status tag in its neutral colours |

**Expected differences from the prototype** (the backend's decisions win):
- a manager's approval to start; the prototype lets anyone;
- a PIN to end on the lock; there nobody is asked;
- practice numbers `TR-T1-0001`; there they come from the real run;
- ordinary orders, tables, Queue and history are hidden in training; there the two mix;
- Email, QR and Tax invoice are off, members, the 86 dialog and drawer actions are blocked, and the day can't be closed; there all work;
- ending leaves Checkout and takes the practice order off the ticket; there it stays;
- the clearing row, the `Last 30 days` period and the ended dialog: the prototype has none;
- toasts sit where the app's do, with one colour for a success.

## 5. Strings (keys `training…`; ms and zh marked `x-review`)

Reused: `settingsTrainingMode`, `settingsTrainingNote`, `trainingWhat`, `approveTraining`, `bannerTraining`, `bannerTrainingOffline`, `bannerEndTraining`, `trainingEndFirst` (and `endOfDayToastTraining` becomes it: same words).

- **Toasts:** Training mode on · Training mode off · Practice orders cleared
- **End on the lock:** End training · Who is ending training on {counter}? · End training (button). The PIN label and "no staff" line: the clock's
- **Ended dialog:** Training mode has ended · Orders from now on are real sales. · OK
- **Paid card:** Training mode (nothing charged) · Receipts by email or QR and tax invoices are off in training
- **Clearing:** Practice orders · {count} on this counter, kept 30 days (plural) · Clear · Clear {count} practice orders on {counter}. (approval) · Approve clearing
- **Refund note:** Practice refund. No money goes back.
- **History:** Last 30 days · Not finished · No practice orders yet · Practice orders show here as they are paid.

## 6. Tests

**App, new files**
- `test/features/shell/training_flows_test.dart` (`Till`, `FakeSyncServer`): start refused without the approval; start and end online and offline; end from the banner on Tables, Order, Checkout (lands on home, with the real order back), a split, and the lock (PIN asked, nobody signed in after); a double tap on End sends one command.
- `test/features/shell/training_notice_test.dart`: the server refuses the start while a practice Paid card is open: card closed, home, dialog, and the next order is real and reaches the server. A snapshot without the session: the same. Training left on overnight, day closed and not closed: ended at the sign-in, in that person's name. Past midnight with nobody signing in: stays on. A normal end gives no dialog.
- `test/features/shell/practice_clear_test.dart`: the row's three states (none, some, in training); approval needed; after clearing, the next number is `0001`, and real orders and the outbox are unchanged.
- `test/features/orders/practice_history_test.dart`: rows against the practice store for paid, refunded, voided, cancelled and not finished; each filter and the search; no real row in training and no practice row outside it, on the first frame too; offline; a refund of this session's order, none for an earlier session's.
- `test/features/shell/training_blocks_test.dart`: one case for each "doesn't work" row of section 2: what the user taps, the words, and that nothing is sent.

**Changed:** `checkout_screen_test` and `split_screen_test` (the tag, the buttons, each payment method with no drawer); `order_detail_test` (`refundabilityOf`, the note); `app_shell_test`; `cash_setup_page_test` and `devices_counter_test` (the switch works, the debug start goes). Each new screen in English, Malay and Chinese at 1280×800.

**New goldens** (`t16b_golden_test.dart`): `g14_training_on`, `t16_order_training` (ticket with its `TR-` number), `t16_paid_card`, `t16_part_paid_card`, `t16_queue`, `t16_history`, `t16_clear_row`, `t16_ended_dialog`, `t16_lock_training`, and `t16_order_training_rail` for the side rail layout.

**Existing goldens out of date** (not regenerated; list them for the pass after T17):

| Golden | Why |
|---|---|
| `g04_counter_modes` | The Training switch is enabled and "Not available yet" goes from its row |
| `h02_training_offline` | Already from T16a: its ticket is a practice order |

Everything else is drawn outside training and must still match. If another one fails, it is a fault.

**Checks:** as slice-T10.md. On the emulator, release build: start with a real order on the ticket and the tablet offline, sell and refund a practice order, end at Checkout, go online. The server has the session and the real order, and no practice one.

## 7. Questions for the user

**1. Who may clear practice orders?**
(a) anyone; (b) a manager, or with a manager's approval. Recommended: (b). An order rung in training by mistake, for a real customer, has no other trace. **Default: (b)**, with the permission that starts training.

**2. Training left on overnight.**
(a) it ends at the first sign-in of the next day, with a message; (b) that person is asked whether to go on; (c) it stays on until someone ends it, with only the banner to show it. Recommended: (a). **Default: (a).**

**3. Practising while the business day is closed**, such as before opening.
(a) no: open the day first; (b) yes, on the next day's date. (b) needs the Order and Tables screens to open without a day, about half an hour more. Recommended: (a) for now. **Default: (a).**

**4. Practice orders not paid when training ends.**
(a) kept in practice history as "Not finished", until cleared or 30 days old; (b) deleted at once, as the backend's notes suggest. Recommended: (a), for the reason in question 1. **Default: (a).**

**5. The Offline mode test switch** under Training mode. T7's map left it to T16; the plan doesn't list it.
(a) stays greyed out, "Not available yet"; (b) removed; (c) built, as its own slice: the tablet acts as if offline until it is turned off. Recommended: (b). Turning off Wi-Fi tests the same, and a forgotten switch would stop sales from syncing. **Default: (a)**, until you choose.

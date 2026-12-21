# T16b check on the emulator, against the real backend (2026-12-17)

**Passed, no critical finding, two low ones.** No practice order or payment reached the outbox or the server, no real
order or payment changed, and every end left staff on the real ticket, in every case tried. The availability dialog's
four fixes hold. Training left on overnight was **not tried**: auto mode refused moving the emulator's clock.

`t16b-dev.apk` (debug) over `t16a-dev.apk` on emulator-5556, 1280×800 logical, its data kept (still paired to Counter 1,
schema 8, `integrity_check` ok); the POS server on :8004; the CDP stopped, no queue worker or scheduler. Signed in as
Faizal (manager) unless named. "The stores" means `orders`, `practice_orders` and `outbox` in `pos.sqlite`, pulled after
each step, against `pos.orders`, `pos.commands` and `pos.training_sessions` (read only). "Unchanged" for `orders` means
the same rows byte for byte (a hash of every column). Films were read frame by frame (every frame that differs from the
one before). Screens in [screens-T16b](./screens-T16b/).

| # | Step | Result |
|---|---|---|
| 1 | Real T1-0023 on the ticket (note REALNOTE16B), real T5 with a sent round (T1-0024); airplane mode; start from Counter & modes | pass: the approval reads "Start training mode on Counter 1.", managers only (Faizal, Mei Ling). Banner "Training mode, offline since 1:52 pm."; the ticket reads TR-T1-0023, empty; T5 free; the clearing row hides. Outbox: `TrainingStarted` only |
| 1 | Takeaway in cash (exact), takeaway by offline card (Visa) | pass: both completed in `practice_orders`. The Paid card has the tag, Email, QR e-receipt and Tax invoice greyed with the line under them (`1-practice-paid-card.png`); tapping them opens nothing. `orders` unchanged |
| 1 | T3: a round sent, split equally, guest 1 in cash; the part's card | pass: tag and greyed buttons on the part's card too. T3 left with RM 6.24 to pay |
| 1 | Practice history offline | pass: Last 30 days is the default (the other choice: Last hour), only TR- rows, "Not finished" on earlier sessions' open orders (`1-practice-history-offline.png`), Status: Paid and search "bbq" filter right. As planned, this session's open T3 order is not listed and "Not finished" is not a Status choice |
| 1 | Refund TR-T1-0023 (this session) | pass: "Practice refund. No money goes back." (`1-practice-refund-note.png`), reason, a manager's approval; the row reads Refunded. TR-T1-0022 (an earlier session): Reprint only, no Refund |
| 1 | End at a split's Checkout (guest 1 paid), a takeaway's Checkout, a table's Checkout | pass, each: lands on Tables with the real T5 seated; Takeaway shows T1-0023 with its note and line. `orders` unchanged |
| 1 | End with the Paid card open | **not reachable from the banner**: the card's backdrop takes the tap, as the prototype has it. Tried as a race instead (below) |
| 1 | Online | pass: the 14 queued commands (278 to 291) are all `TrainingStarted` / `TrainingEnded`, all accepted; no outbox envelope names a practice order ID; `pos.orders` and `pos.commands` have none of the 32 practice IDs then kept; T1-0023 and T1-0024 at their old revisions. No notice on the lock |
| 1 | Confirm cash payment and End training, filmed: Confirm first by 0, 0.02, 0.05 s; End first by 0.05 s | pass: at 0 s and End first, the end wins: no payment anywhere, one frame of the real ticket, then Tables and only "Training mode off". At 0.02 and 0.05 s the payment wins and the End tap is dropped while it is in flight: the practice card opens, training stays on. Never a mixed state |
| 1 | End training, then Undo on the practice item's toast 0.15 s later, filmed | pass: the practice toast shows about 0.2 s on the real ticket, its Undo changes nothing (the practice order keeps 2× Garlic Bread), then only "Training mode off" |
| 2 | Members: Add member on a takeaway and on a table, Find member in Discounts & vouchers | pass: "End training first.", nothing opens. Discounts apply on practice; Partner reads "not available on this till yet" |
| 2 | Item availability from a takeaway and a table, offline and online | pass: "End training first.", the dialog doesn't open |
| 2 | Edit floor plan | pass: greyed with "End training first." under it (online); offline it says it needs a connection |
| 2 | End of day, from Cash & Setup and from the lock with a manager's approval | pass: no View orders on either row, no close day (`2-end-of-day-in-training.png`). Current drawer: no actions |
| 2 | Held orders, Tables, the Queue, Order history | pass: only practice orders, practice tables and practice rounds; the lock counts the practice ones (1 table, 1 in queue) |
| 2 | Checkout's Tax invoice before payment | does nothing, in training and out of it: not training's |
| 3 | End on the lock: Priya, a wrong PIN, then hers | pass: "Wrong PIN, 2 tries left", then the end; nobody signed in, the lock shows real counts (`3-end-on-lock-pin.png`). Offline; once online `ended_by` is Priya at the server, no notice |
| 3 | Force-stop with a practice line on the ticket, open, sign in | pass: banner on the lock and after; TR-T1-0035 back with its line |
| 3 | End from the switch; double tap on the banner's End | pass: one `TrainingEnded` for the double tap |
| 3 | Clear from Counter & modes: "35 on this counter, kept 30 days"; Cancel; then Mei Ling's approval | pass: "Clear 35 practice orders on Counter 1." (`3-clear-approval.png`); Cancel keeps them; after approval `practice_orders` is empty, every other table byte for byte the same, the outbox untouched, the row gone; the next practice order is TR-T1-0001. Only this tablet's orders are in that store, so "only this counter's" can't be told apart further with one tablet |
| 4 | Training left on overnight | **not tried**: see Not tried |
| 6 | Logs | pass: no Flutter error, exception or crash from the app in `adb logcat` (only the system's lines at force-stops); no error or warning in the POS's `laravel.log` during the check |

## Findings (both low, both looks)

1. **A practice toast's Undo shows on the real ticket for about 0.2 s after End training** (low, other mode on screen).
   It does nothing if tapped (the fix of T16a's finding A holds), then "Training mode off" replaces it. *Steps:* in
   training add Garlic Bread on Takeaway; tap End training; the first frames after show "Garlic Bread added (RM 6.40) /
   Undo" over the real, empty ticket. *Likely file:* `core/widgets/toasts.dart` or `training_flows.dart`: dropping the old
   mode's toast on the switch would clear it.
2. **"Offline since" restarts after the app comes back from the background** (low, wrong words; not T16b's). Offline
   from 1:52 pm, the app went to the background at 1:58 and came back locked: the banner then read "Training mode,
   offline since 1:58 pm." *Likely file:* the connectivity notifier that the banner reads (not read).

Worth a thought, not defects against the map:
- The approval keypad keeps the last approver chosen: after Mei Ling approved the clearing, Faizal's PIN on the next
  start gave "Wrong PIN, 2 tries left" until his name was picked.
- In the race, an End tapped while a payment is in flight is dropped silently; the practice Paid card then opens with
  training still on. Safe, but staff may think they ended it.

## The availability dialog, tried again (notes-T15b, "The emulator check's fixes")

| Fix | Tried | Result |
|---|---|---|
| 1. Double tap under Sold out | Crispy Chicken and Spicy Crunch off on Kiosk, Sold out on, Mark available on Crispy Chicken tapped twice, 0.1, 0.2 and 0.35 s apart (0.2 filmed) | pass: each time only Crispy Chicken goes back on at the server; its row stays in place reading Mark sold out; Spicy Crunch stays off; the count 4 to 3 |
| 2. Toast above the keyboard | search "cafe", Mark sold out on Café Latte with the keyboard up; then one without the keyboard | pass: the toast sits above the keyboard (`5-toast-above-keyboard.png`); without it, at the bottom as before. See the finding below |
| 3. Clear search with the keyboard up | search "cafezz" | pass: "No items match", its line and Clear search whole (`5-clear-search-keyboard-up.png`); the button clears the search |
| 4. Column heads | Malay and Chinese | pass: "Aplikasi Mudah Alih" and 自助点餐机 whole (`5-malay-heads.png`, `5-chinese-heads.png`) |

**Finding A1, low (overlap):** with the keyboard up, the two-line toast "Café Latte sold out on POS, Kiosk, Mini Program
and Mobile App" covers the dialog's footer for its 2.6 s: the "Manage GrabFood and Foodpanda stock" line and the left
edge of Refresh menu (`5-toast-above-keyboard.png`). *Steps:* as fix 2. *Likely file:* `core/widgets/toasts.dart` (its
bottom is now keyboard + 24 px, which lands on the footer of a dialog sized to the room left).

Not tried: a failure's toast over the keyboard; a second switch on one item (finding 2, left on purpose).

## Not tried

- **Training left on overnight** (call 6). The app reads the device clock (`clockProvider` is `DateTime.now`), so moving
  the emulator's date would have worked without touching the server's business day if done offline. The image has no
  root, `cmd time_detector suggest_manual_time` lacks the permission, and auto mode refused
  `set_time_state_for_tests`, so it was left. Automatic time was turned off for a moment and is on again; the clock is
  right.
- **A refused end and the `resumed` notice** (call 14), and **an end from the server** (call 5: a refused start, a
  snapshot without the session): both need the server's staff or session changed.
- Day closed's Open (needs a closed day); two tablets; unpairing, clock in/out, Move table and Merge in training.
- DuitNow QR and e-wallet on a practice order; the side rail layout; training's screens in Malay and Chinese; TalkBack.
- An open drawer across training (none opened).

## Left behind

**`genie_pos`**, Thu 17 Dec, Counter 1, both completed by card, no flag:

| Order | What |
|---|---|
| T1-0023 | takeaway RM 6.78, note "REALNOTE16B", card (R16B11) |
| T1-0024 | T5 RM 9.33, round sent before training, card (R16B12) |

11 training sessions of this device (30 in all), all ended. Commands 271 to 302, all accepted. Their CDP events wait in
the POS's outbox for a worker (not looked at). No open real order. **Availability** as before the check (Seafood
Marinara off on all four, Vanilla Milkshake off on Kiosk, the menu at `fb881f12…`); Café Latte now has rows too, all on.

**Tablet:** outbox empty; `practice_orders` holds one, TR-T1-0001, open (the last session's, "Not finished"); the 35
before it were cleared in step 3.

**Running:** emulator-5556 (network on, training off, app stopped, English, `t16b-dev.apk`, automatic time on), the POS
server. Scripts, films and pulled stores in `/private/tmp/claude-502/s/960804821398/scratchpad/chk16b` (cleared on a
reboot).

## The fixes, tried again (febdc4c2)

`fix-t16b-dev.apk` (debug, dev) installed over the earlier build on emulator-5556, data kept, POS server on :8004, signed in
as Faizal. Films read frame by frame (every frame that differs from the one before); screens named `fix-*` in
[screens-T16b](./screens-T16b/).

| Check | What was tried | Result |
|---|---|---|
| 1a. Practice toast after End training | In training, Coleslaw added on Takeaway, End training tapped 0.6 s later, filmed | **fail (partly)**: the first frames of the real ticket (T1-0025) still show "Coleslaw added (RM 6.40) / Undo" at full strength, then it fades under "Training mode off" about 0.14 s later (`fix-1a-end-training.png`, frames 2.445 to 2.608). "Training mode off" shows. Same length as before the fix |
| 1b. Real toast after Start training | Coleslaw added on the real ticket, then Cash & Setup, Counter & modes, switch and PIN in one script, filmed | **pass, with a trace**: the real toast stays through the approval dialog (the toast outlives the navigation), then fades as the mode flips, a ghost of it is under "Training mode on" for about 0.1 s, and it is gone once training is on (`fix-1b-start-training.png`) |
| 2a. Offline since, out of training | offline at 3:02 pm, minute changed, Home at 3:03:41, back at 3:04:51 (70 s), no lock | **pass**: still "Offline since 3:02 pm."; the process survived (pid 28502 before and after) |
| 2b. Offline since, in training | started training offline (3:05:55), Home 3:07:02 to 3:08:17 (75 s) | **pass**: "Training mode, offline since 3:02 pm." unchanged; pid 28502 before and after; no lock |
| 2c. Online, Home, offline while in the background | online at 3:08:47, Home, airplane on at 3:08:50, back 3:10:59 (2 min) | **pass**: banner "offline since 3:08 pm" (the last answer and the start of the outage are in the same minute, so the two can't be told apart, but it is not 3:10 or 3:11) |
| 3a. Availability toast, keyboard up | search "cafe", Mark sold out on Café Latte | **pass**: the toast is at the top (y about 56), fully visible, above nothing the keyboard hides. It covers the dialog's title "Item availability" (its right part) and the subtitle line, and the top bar behind the scrim. It does not touch the search field (y 134), the row's Mark available (y 240), the footer or Refresh menu (`fix-3-toast-keyboard.png`, caught while fading in) |
| 3b. Same, no keyboard | Mark sold out and Mark available with the keyboard closed | **pass**: the toast sits at the bottom, y 744, over the dialog's footer area edge as before (`fix-3-toast-no-keyboard.png`) |
| 3c. Another toast with the keyboard up | Takeaway menu search "cole", tap Coleslaw (keyboard open, `mInputShown=true`) | **pass, with a cost, see finding 2**: "Coleslaw added (RM 6.40) / Undo" at the top, whole, over the Orders and Cash & Setup tabs (`fix-3-toast-menu-search-keyboard.png`) |
| Else | Training on / off toasts, a toast on a page without the keyboard, the Undo toast | "Training mode on/off" showed in every switch and lasted their time (visible in the films); the toast at the bottom on the Takeaway page as before; no Flutter error in `adb logcat` |

## Findings

1. **A practice toast still shows over the real ticket for about 0.14 s after End training** (low, other mode on screen;
   the fix did not remove it). *Steps:* training on; Takeaway, add any item; tap End training in the banner; film: the
   first real-ticket frames carry the old "added / Undo" at full strength, then it fades under "Training mode off".
   Tapping it in that moment was not tried (the earlier check found its Undo does nothing). On Start the same toast does
   go (a fade of the real toast under "Training mode on" of about 0.1 s). So the dismiss on the switch looks like a
   fade-out that starts after the ticket has already changed, or on the next frame after the mode flips on End; the
   fix's listener may run after the page's first build in the new mode. Likely file: `core/widgets/toasts.dart`.
2. **With the keyboard up, a toast now covers the top bar's tabs** (low, covers what may be tapped next). *Steps:* Takeaway
   menu search, type "cole", tap a result: the "added / Undo" toast at the top covers Orders and part of Cash & Setup for
   2.6 s; its own Undo is reachable. The search field, the results and the ticket are clear. The availability dialog is
   fine (it covers the title only).
3. **Not a regression, seen on the way:** tapping a search result while the keyboard is up needed a second tap the first
   time (the first tap only dismissed the keyboard); not reproduced twice.

## Not tried

- A process killed in the background (the process always survived, so the "Offline since" fix was only tried with the process alive; a kill needs a stored time, left out on purpose per notes-T16b).
- The toast with the keyboard up on a placed (anchored) toast at Checkout.
- A failure's toast over the keyboard; the emulator's clock and root were not touched.

## Left behind

- **Server (`genie_pos`):** 4 training sessions of this device (06:57, 07:00:53, 07:01:33, 07:05:50 UTC), all ended; their `TrainingStarted` / `TrainingEnded` commands. No order, no payment made: the practice orders stay on the tablet in `practice_orders`.
- **Tablet:** real ticket T1-0025 on Takeaway is empty again (items added to test and removed); practice items TR-T1-0002 and TR-T1-0003 left (open, "Not finished"). Café Latte available on all four again; no other availability changed.
- **Device:** online (airplane mode off), training off, the app force-stopped, `fix-t16b-dev.apk` installed. Scripts and films in `/private/tmp/claude-502/s/996363073064/scratchpad/c`.

# The mode's toast, second fix, tried again (17 Dec 2026, about 5:45 pm)

On `emulator-5556` in airplane mode throughout, since the user's `pos_tablet` holds Counter 1 (paired at 4:46 pm, which
revoked 5556). Each film was read frame by frame with text recognition (the ticket's number, the banner, the toast). As
a control, the same reader finds the old toast over the other mode in the films of febdc4c2.

| Switch | Result |
|---|---|
| End training, 1.3 s after "Garlic Bread added / Undo" on TR-T1-0004 | pass: the last practice frame has the toast; the next frame is the real Takeaway page with "Training mode off" alone, with no fading copy (`fix2-end-training.png`). The ticket's number, T1-0025, is drawn one frame later |
| Start training, within the 5 s of the real ticket's "Garlic Bread added / Undo" | pass: the last real frame has the toast; the next has the training banner and "Training mode on" alone (`fix2-start-training.png`), for its full 2.6 s |

**Left behind:** nothing reached the server. On the tablet: T1-0025 empty again, TR-T1-0004 left open, and seven
commands unsent (two training sessions, the lines added and removed). The app is stopped, the network on, training off,
the emulator shut down. 5556 must be paired again before it can sync, which revokes `pos_tablet`.

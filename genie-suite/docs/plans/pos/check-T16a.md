# T16a check on the emulator, against the real backend (2026-12-17)

**Passed, with three low findings.** No practice order reached the outbox or the server, no real order entered
`practice_orders`, and no payment disappeared, in any case tried. The three are all at the moment someone taps an action
and End training together: the practice order's leftovers (a toast, a Paid card) show on the real screens. Nothing lands
in the wrong store.

`t16a-dev.apk` over `t15b-dev.apk` on emulator-5556, 1280×800 logical, its data kept; the POS server on :8004; Keycloak
up, the CDP stopped, no queue worker or scheduler. Signed in as Faizal (manager). "The stores" means `orders`,
`practice_orders` and `outbox` in `pos.sqlite`, pulled after each step, against `pos.orders`, `pos.commands` and
`pos.training_sessions`. "Unchanged" for `orders` means the same rows byte for byte (a hash of every column). Screen
recordings were read frame by frame (every frame that differs from the one before). Screens in [screens-T16a](./screens-T16a/).

| # | Step | Result |
|---|---|---|
| 0 | The upgrade, schema 7 to 8 | pass: still paired to Counter 1, `integrity_check` ok. The 11 tables keep their rows, byte for byte (`sync_state` differs only by its `pulled_at`); `practice_orders` is new, empty, with its index |
| 1 | Real T1-0016 held, T5 seated with a sent round (T1-0017), T1-0018 on the ticket with a note; start training | pass: the ticket reads "Order TR-T1-0001", empty (`1-training-ticket-TR-T1-0001.png`); Held orders isn't offered; every table free; the Queue empty; the server has `TrainingStarted` only |
| 2 | Takeaway in cash (RM 10, change RM 3.20) | pass: TR-T1-0001 completed in `practice_orders`, its payment has no drawer. Outbox empty, `orders` unchanged, server unchanged |
| 2 | Takeaway on a card (Visa) | pass, the same (TR-T1-0002) |
| 2 | Table T3, a round sent, Start, Ready, Collected in the Queue | pass: T3 reads seated on the floor, the Queue shows only the three TR- cards (`2-practice-queue.png`), the round ends `collected` in the practice document. Nothing elsewhere |
| 2 | Hold and resume | pass: "Held orders (1)" lists TR-T1-0004 only, not the real T1-0016; resumed with its line |
| 2 | Split T3's bill equally, two cash payments | pass: TR-T1-0003 completed with two payments |
| 2 | Refund | **not reachable**: history lists real orders only, and Details hides the refund in training (as T16b plans) |
| 3 | Force-stop, open, sign in | pass: banner on the lock and after; TR-T1-0004 back on the ticket with its line (`3-restart-in-training.png`). Stores unchanged by the restart |
| 4 | End training | pass: T1-0018 back with REALNOTE (`4-real-order-back-after-end.png`), Held orders (1) is T1-0016, T5 seated RM 9.33, the Queue the real 6. `TrainingEnded` reaches the server |
| 4 | Finish all three, by card | pass: all three completed at the server, no flag; `pos.orders` has no order with a session or a TR- number |
| 5 | Offline: T6 split, guest 1 by offline card; start training offline; practise a cash sale and T6; online in training | pass: the 6 real commands and `TrainingStarted` go in order, all accepted. After the feed page, T1-0019 still has its payment, in `document` and `server_document`. The floor in training shows the practice T6 (RM 3.15) |
| 5 | End online | pass: T6 reads RM 9.33, "Pay RM 4.67 left" |
| 5 | Offline again: T1-0020 split, guest 1 by offline card; training started and ended offline, a practice offline card meanwhile; then online | pass: "Pay RM 6.79 left" all along after the end (`5-offline-end-part-paid-kept.png`); commands 215 to 221 arrive in order, `TrainingStarted` and `TrainingEnded` last, all accepted |
| 5 | Over the whole check | pass: 85 commands, sequences 186 to 270 without a gap, all accepted; 19 sessions, none flagged; no command at the server names a practice order |
| 6 | The switch, filmed: start with a real order on the ticket, then straight to Takeaway (twice); end on Takeaway (online and offline), Tables, the Queue, Checkout | pass: in every film the screen goes from one mode's orders to the other's in one frame, or through an empty ticket (`6-switch-frames-offline-end.png`). Ending on Checkout shows one plain grey frame, then the real ticket |
| 7 | An item tapped with End training, 6 timings (item first by 0 and 0.1 s, End first by 0.05 to 0.15 s) | pass: an item tapped first went to the practice order; one tapped after went to the real ticket, which the film shows already on screen. Never both, never the other store |
| 7 | Undo on the practice item's toast, tapped after End | refused, nothing changes. The words: finding 1 |
| 7 | Confirm cash payment and End training together, 3 timings | nothing in the wrong store: confirmed first, the payment is in the practice order; End first, no payment anywhere. What shows: findings 2 and 3 |
| 7 | An action at the moment training starts | **not reachable**: start is approved in a dialog, and taps in the 0.35 s it takes to close are dropped |
| 8 | Outside training: a takeaway by card, T6's guest 2, Start on T1-0009 in the Queue | pass: as before, accepted at once |
| 8 | Logs | pass: no Flutter error, exception or crash in `adb logcat`; no error or warning in the POS's `laravel.log` during the check |

## Findings (all in the app, all at a switch tapped together with an action)

1. **Undo of a practice item after End training reads "That change wasn't made (order_not_found)"** (low, wrong words).
   The practice toast stays about two seconds on the real ticket. Its Undo is refused and nothing changes, as planned
   (notes, 1.5), but the cashier sees a code (`7-undo-after-end-raw-code.png`).
   *Steps:* in training add Garlic Bread on Takeaway; tap End training; within 0.5 s tap the toast's Undo.
   *Likely file:* `features/order/domain/ticket_controller.dart` (the Undo after a book change ends in the generic
   `orderRefused`); better to drop the old mode's toast on the switch.
2. **A practice Paid card shows after training has ended** (low, other mode on screen). Confirm cash payment and End
   training tapped at the same moment: the payment lands in TR-T1-0018 (right), then the banner goes, and "Payment completed,
   Order TR-T1-0018" opens over Checkout of TR-T1-0018, with Print, Email and QR e-receipt live
   (`7-practice-paid-card-after-end.png`). QR e-receipt there shows a link to the server that answers 404.
   *Steps:* training, Garlic Bread, Pay, Exact; tap Confirm cash payment, and End training (top right) within 0.1 s.
   *Likely file:* `features/checkout/ui/checkout_page.dart` (not read): the Paid card probably opens after the payment's
   await without asking whether the book is still the one it paid through.
3. **End training first, Confirm just after: "Order TR-T1-0021 is no longer on this ticket" on the real ticket** (low,
   wrong words). No payment is taken, which is right, but the toast names a practice order to a real screen and doesn't
   say the payment wasn't taken. Ending from Checkout alone gives no toast, as `checkout_page.dart` intends ("an order of
   the other mode left with the mode"). *Steps:* as 2, End tapped first and Confirm at once or 0.05 s later.
   *Likely file:* `features/checkout/ui/checkout_page.dart`, the gone handler: `ofBook` compares with the book of that
   moment, which in this race is still the practice one.

Worth a thought, not defects against the map:
- A practice order's QR e-receipt shows `http://10.0.2.2:8004/r/<token>`, which answers 404 (call 11, T12).
- Ended sessions' open practice orders stay (call 8): 13 are left open in `practice_orders`, never seen again on screen.
- The Truffle Mayo Dip tile, alone in its row, reports bounds to accessibility half a tile right of where it is drawn, so
  a tap there by those bounds does nothing. Not training's; seen in both modes.

## Not tried

- A refund in training (not reachable) and a merge, Move table, discounts or a member on a practice order.
- The server refusing `TrainingStarted`; unpairing in training; two tablets; a closed day.
- An open drawer: none was opened (no drawer movements wanted in `genie_pos`), so the cash sale's flag and a drawer's
  float across training weren't seen.
- TalkBack, Malay and Chinese.

## Left behind

**`genie_pos`**, Thu 17 Dec, Counter 1, all completed, no flag:

| Order | What |
|---|---|
| T1-0016 | takeaway RM 2.86, held before training, card (R33333) |
| T1-0017 | T5 RM 9.33, round sent before training, card (R44444) |
| T1-0018 | takeaway RM 6.78, note "REALNOTE", card (R22222) |
| T1-0019 | T6 RM 9.33, split: offline card, then card (R77777) |
| T1-0020 | takeaway RM 13.57, split: offline card, then card (R55555) |
| T1-0021 | takeaway RM 13.57, 2× Garlic Bread added in the races, card (R66666) |
| T1-0022 | takeaway RM 2.86, card (R88888) |

19 training sessions of this device, all ended. The Queue counts 11: T1-0009 in Preparing (this check's Start), ten under
New. Their CDP events wait in the POS's outbox for a worker (not looked at). No open real order; the tablet's outbox is
empty. `practice_orders` holds TR-T1-0001 to 0022 (13 open, of ended sessions).

**Running:** emulator-5556 (network on, training off, app stopped, English, `t16a-dev.apk`), the POS server, Keycloak.
Scripts and films in `/private/tmp/claude-502/s/960804821398/scratchpad/chk16a` (cleared on a reboot).

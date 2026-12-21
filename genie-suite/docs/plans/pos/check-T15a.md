# T15a check on the emulator, against the real backend (2026-12-17)

**Passed. No new defect found.** The set-up, what was left behind and what still runs are in [check-T11.md](./check-T11.md);
the two were one run, on `t15a-dev.apk`. Screens in [screens-T15a](./screens-T15a/). "Matches" below means the order's
`rounds` in `genie_pos` had the same status after the press.

| # | Step | Result |
|---|---|---|
| 1 | Lock before anything: "In kitchen queue" | pass: 4, Wednesday's sold orders; Tuesday's leftovers, of a closed day, aren't counted |
| 1 | End of day for Wednesday | pass: "4 orders still waiting for pickup"; View orders opens the Queue with those 4 (`1-end-of-day-count.png`, `1-view-orders-queue.png`) |
| 1 | Collect one, go back to End of day | pass: "3 orders" |
| 1 | Close Wednesday with the reason "Other" | pass: the 3 cards left leave the board. No drawer had been opened that day, so there was nothing to count |
| 2 | Orders, not rounds | pass on Thursday: 5 cards of 4 orders read "4 orders" (`3-end-of-day-4-orders-5-rounds.png`). On Wednesday each order had one round |
| 2 | The unpaid row's View orders | pass: opens Order history |
| 8 | A paid takeaway | pass: under New at once, "POS", 0 min |
| 8 | Start, Ready, Collected, Undo | pass, each matches. Undo works from the Tables tab, and the card returns at "Ready 0 min" |
| 8 | A table with two rounds | pass: "Dine-in, T7, round 1" and "round 2"; options, "Takeaway" on a packed item, item and order notes all show (`3-two-rounds.png`). With one round, no number |
| 8 | Ready on round 2 | pass: the ticket reads Served for its item, Preparing for the others (`3-ticket-served.png`) |
| 8 | Ages | pass: they grow by the minute; amber seen at 6 min, "10 min late" in red at 10 (`2-offline-amber.png`, `4-three-columns-late.png`). 5 min wasn't caught on screen |
| 9 | Start and Ready offline, then online | pass: they wait in the outbox, then match, with the times of the presses |
| 9 | A moved table | pass: its cards follow to "T8" |
| 9 | Void a round's only item | pass: struck through, and the button is Clear (`5-all-voided-clear.png`) |
| 9 | Void the order (Faizal) | pass: its card goes |
| 9 | Refund a paid order whole | pass: the card stays, "Refunded" in red (`5-refunded-card.png`) |
| 9 | A quick double tap on Collected | pass, twice: with 2 and with 3 cards in Ready, taps about 150 ms apart, one card goes |
| 9 | Restart with a card in each column | pass: the same board |
| 9 | The lock's figure | pass: 3 for 2 New and 1 Preparing, the Ready card left out; the same after the restart (`4-lock-figure.png`) |
| 10 | Malay and Chinese | pass: nothing cut (`6-queue-malay.png`, `6-queue-chinese.png`) |

At the end the Queue is empty and End of day's kitchen check reads Done.

**Not tried:** two tablets on one board; an order voided by another till while this one was offline (`queueGone`); a
merged order's cards; training.

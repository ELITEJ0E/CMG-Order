# Training mode, and Counter & modes (`hub`, section `counter`)

Screenshots: `g14-counter-modes.png`, `h01-training-on.png`, `h02-offline.png` (training and offline together, not offline alone), `h03-back-to-normal.png` (the Order screen with both off). How to read the numbers: [index.md](index.md).

Training is one flag for the counter (`S.training`, HTML 3919). It changes the banner, one tag on the Paid card, and whether cash payments add to the drawer. Everything else works as in a real sale.

## Counter & modes (g14; HTML 6759–6768)

Cash & Setup tab, last item in its side list. Page card 264, 78, 1000×706, white, radius 18, padding 24 28.

| Part | Box | Look |
|---|---|---|
| Title `Counter & modes` | 293, 103 | 28/800/33.6 `#0F172A` |
| `Counter 1` | 293, 136.6 | 16/600/23.2 `#4B5565`; line `#EAEEF5` under it at y 174 |
| Settings card | 293, 192.8, 600×283 | white, border 1.5 `#DCE2EE`, radius 14; rows 56 high (Menu sync 57), padding 8 16, parted by 1 px `#EDF0F6` |

| Row, y | Title (18/800/22 `#0F172A`) and line (14/600/16 `#4B5565`) | Right side |
|---|---|---|
| 194 | `Training mode`, `No sales recorded` | switch 828, 207, 48×28 |
| 250 | `Offline mode test`, no line | switch 828, 263, 48×28 |
| 306 | `Menu sync`, `Synced 2:10 pm` | button `Sync now` 780, 314, 96×40, white, border 1.5 `#C5CDDF`, radius 10, 16/700/23.2 |
| 363 | `Counter assignment` | `Counter 1`, 18/600/26.1 `#334155`, right edge 876 |
| 419 | `Language` | `EN` 706, 427, 46×40; `BM` 760, 50×40; `中文` 818, 58×40; chosen: fill `#EEF0FF`, border 1.5 `#3A31D8`, text `#261FA8`; others `#ECEFF6`, `#0F172A`; radius 10 |

Switch: radius 14, off `#CBD3E3`, on `#3A31D8`; knob 20×20 white, 4 px from the left when off, 24 when on (CSS 1323–1324, 1606–1609). The whole row is the target.

**Side list** (HTML 6737–6740): dark card 16, 78, 232×706, `#161C30`, radius 18. Group heads `Cash management` (25, 91) and `Manager settings` (25, 277), 14/700/20.3 `#8290AD`. Items 214×48, radius 12, icon 20×20, 16/700/23.2 `#CBD5E1`: `Current drawer` y 121, `Drawer history` 173 (badge `3`, the log's rows), `End of day` 225 (`3 open`, or `Closed`), `Devices` 314 (`1 issue`), `Counter & modes` 366, selected: white, 16/800, `#0F172A`. Badge: 28 high, round, white at 12%, 14/700/20.3 `#CBD5E1`.

| Tap | What happens (HTML 4511, 4625–4626) |
|---|---|
| Training mode | Turns on or off at once. Toast `Training mode on` / `Training mode off`, green dot. Stays on this page |
| Offline mode test | Toast `Connection lost: offline mode` (amber dot) / `Back online, 3 orders synced` (green dot) |
| Sync now | Toast `Menu updated (65 items, 2 changes)`, green dot. `Synced 2:10 pm` stays |
| A language | Toast `Language set to English for this counter` (`Bahasa Malaysia`, `Chinese`), green dot. No text changes |

## Starting and ending

| | Where | Who and what is asked |
|---|---|---|
| Start | Only the switch in Counter & modes | Anyone signed in (the sample user is a Cashier). No PIN, no confirmation |
| End | The same switch, or `End training` on the banner | Anyone. On the lock screen, nobody needs to be signed in. No confirmation |

Ending from the banner keeps the screen and the open order; its toast `Training mode off` has an amber dot (HTML 4616), the switch's a green one.

An approval exists in the code but no screen opens it: `Turn on training mode`, button `Approve training mode`, then the home screen and `Training mode on` (HTML 4599, 4604, 7513). Its buttons were on the old Home (4038, 4685).

Training stays on through screen changes, locking, signing in as anyone, and closing the day. Only ending it, or a fresh start of the prototype, clears it.

## Banner (HTML 5291–5299; CSS 1752–1754, 1835–1837)

| Part | Box | Look |
|---|---|---|
| Strip | 0, 62, 1280×48 | fill `#FFFBEB`, 1 px line `#F3CF7A` at the bottom |
| Graduation cap | 16, 75.5, 20×20 | `#92400E`, stroke 2 |
| Text | 44, 74 | 16/700/23.2 `#92400E`, one line, cut with `…` |
| `End training` | 1159, 65.5, 117×40 | white, border 1.5 `#F3CF7A`, radius 10, 16/700/23.2 `#0F172A`, padding 0 14 |

| State | Text |
|---|---|
| Training | `Training mode: practice orders won't count as sales or open the cash drawer` |
| Training and offline (h02) | `Training mode, offline since 2:28 pm. 3 orders waiting to sync.` Same colours, cap icon and button. The bar's status says `Offline (3)` |
| Offline alone (no screenshot) | `Offline since 2:28 pm. Cash and kitchen printing still work, and 3 orders are waiting to sync.` White on `#161C30`, Wi-Fi-off icon, no button |

It shows on every staff screen: Tables, its floor plan editor, Order, Checkout, the split screens, all of Orders, all of Cash & Setup, Day closed and Lock. A dialog's backdrop covers it, so `End training` cannot be tapped while a dialog or the Paid card is open. The customer screen never shows it.

**What moves.** The page starts 48 lower and is 48 shorter; nothing else changes size except:

| Screen | Without | With the banner |
|---|---|---|
| Order: category list, menu, ticket | y 78, 710 high | y 126, 662 high; the first category starts 4 px nearer its head, items stay 48 |
| Checkout (no top bar; banner at y 0): both panels | y 16, 768 high | y 64, 720 high; keypad keys 87 → 75 high; Confirm stays at 457, 710, 790×56 |
| Tables, Orders, Cash & Setup: page card | y 78, 706 high | y 126, 658 high |
| Cash & Setup side list | items 48 high | items 40 high |
| Lock (no top bar; banner at y 0): both cards | y 16, 768 high | y 64, 720 high |

**Side rail layout** (CSS 3691–3698): an inset strip, radius 12, no border: 120, 16, 1144×48 on other screens, 368, 16, 896×48 in Cash & Setup. `End training` is at 1143, 20.

## What a practice order looks like

| Place | In training |
|---|---|
| Ticket, held orders, tables | No mark. Order numbers come from the real run (T-0420, then T-0421) |
| Checkout | No mark but the banner. All methods, split, discounts, vouchers and points work. Card still says `Waiting for customer on the card terminal` |
| Paid card | Tag `Training mode (nothing charged)`: 384, 445, 225×24 for a cash payment, 16 under the payment rows; fill `#FFDF68`, radius 6, padding 0 8, 14/700/20.3 `#0F172A` (HTML 7588). Otherwise the same: `Amount paid`, `Change due`, `+160 pts for Farah Z.`, Print, Email, QR e-receipt, Tax invoice, No receipt |
| Toasts after paying | The same, e.g. `No receipt. Order T-0421 is ready` |
| Receipt, QR e-receipt, customer screen | No mark. The customer screen says `Thank you!` and `RM 107.25 paid by Cash` |
| Queue | A normal card in New; counts in Queue's badge and the lock screen's `In kitchen queue` |
| Order history | First row, `Paid`, real number and total, no tag and no filter. The detail offers Reprint and Refund, with `The refund comes out of the Counter 1 drawer.` |
| Table | Paying frees it, as for a real order |

## Money and reports

| What | In training | HTML |
|---|---|---|
| Cash payment, whole or part | Not added to Cash sales or Expected in drawer | 4575, 4929 |
| Refund of one part of a split, cash | Not taken off the drawer | 4940 |
| Refund from Order history | Status becomes `Refunded`; the drawer does not change, in training or out | 4608 |
| Add float, Cash pickup, Open drawer | Work for real: change the drawer, write Drawer history, usual approval and toasts | 4609–4611 |
| Count & close drawer, Close day | Work for real; the banner stays on Day closed | 4612, 6616–6618 |
| End of day, Day closed, Summary report | Fixed sample figures (`RM 4,820.50`, `142` orders); no line for practice orders. A practice order in the Queue keeps `Kitchen & pickup orders cleared` open | 6539–6550, 6562 |
| Tax invoice | Can be issued: `Tax invoice INV-2026-00418 issued` | 4607 |

**Blocked in training: nothing.** No button is off and no text says something is unavailable.

**Clearing practice orders: not drawn.** After ending training they stay in the Queue and Order history, with nothing to tell them apart.

## Lock screen (no screenshot)

Banner at 0, 0, 1280×48, with `End training` at 1159, 3.5, working before anyone signs in. Cards: left 16, 64, 456×720; right 488, 64, 776×720. The rest is unchanged (`Locked. Orders in progress are kept.`, the keypad, the four counts). Signing in: `Signed in as Aisyah R.`, with training still on. The banner also shows on the store closed and previous day states.

## Toasts

48 high, pill `#161C30`, 16/700/23.2 white, padding 12 24, dot 8×8 (green `#10B981`, amber `#F59E0B`), 2.6 seconds. `Training mode on` is 543, 728, 194×48; `Training mode off` is 541, 728, 197×48, on Order 451, 728, and on Checkout 753, 651.

## Open or contradictory

- The banner says practice orders `won't … open the cash drawer`, but Open drawer, Add float and Cash pickup still work and are logged.
- The flag is read when money is taken, not when the order starts. An order built in training and paid after ending it counts as a sale; a real order paid with training on never does (both checked).
- A cash part paid in training and refunded after ending it takes RM 50.00 off the drawer that was never added (checked).
- `nothing charged` stands beside `Amount paid` and `Change due`; nothing says whether the card terminal, DuitNow QR or e-wallet is called.
- Nothing says whether kitchen tickets print, or whether points, vouchers, stock and platform orders accepted in training are real.
- `No sales recorded` (the switch), the banner's sentence and `Practice orders without counting sales or opening the drawer` (older page, 5220) are three wordings of one rule.
- Practice orders use real order numbers, so ending training leaves them in the run.
- With training and offline both on, the banner drops `practice orders won't count`, and `3 orders waiting to sync` does not say if practice orders are among them.
- The customer screen says nothing about training. An older version had `Training mode (nothing is charged)` (HTML 4341); the current one (8112) does not.
- `h03` shows T-0422 with five items: the practice order of h01, kept after training ends.

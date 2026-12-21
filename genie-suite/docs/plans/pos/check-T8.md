# T8 check on the emulator, against the real backend (2026-12-15)

The dev app (`app.genie.pos.terminal.dev`, HEAD 8254f2e5) installed fresh on the headless `pos_tablet_headless`
(emulator-5556, 2560×1600 = 1280×800) with `fvm flutter run --flavor dev --dart-define-from-file=config/dev.json -d
emulator-5556`; the POS server on :8004 as already running (`bin/dev pos`), `genie_pos`, business day 2026-12-15 open.
Dev PINs from apps/pos/README.md. Driven with `adb shell input`; screens in `screens-T8/` (1280 px wide,
`<step>-<what>.png`). Every row below was read with SELECT only. Every command this tablet sent was accepted
(device `01a278c7`, sequences 1 to 13, none refused). `flutter run` ended by itself at step 2's force-stop ("Lost
connection to device"); the app was launched from then on with the launcher intent.

Before the check: orders 4, order_lines 4, payments 3, refunds 0, drawer_sessions 1 (Counter 1, `counted`: float
20000, cash_sales 2620, pickups 6000, expected 16620, counted 16000, variance -620), drawer_movements 4, commands 31,
clock_entries 3, devices 2. There is no `payment_refunds` table: a refund's parts are `refunds.payments` (jsonb).

## Steps

| # | Step | Result | Server |
|---|---|---|---|
| 1 | Pair with `QWERASDF` | pass (`1-pairing-code.png`, `1-paired.png`: "This tablet is Counter 1 at Mid Valley Megamall."), then paired again after the interruption below (`1-repaired.png`) | 08:10:20 UTC pos_tablet's `01a27260` revoked, `01a278c0` paired; after the interruption, 08:18:11 `01a278c1` revoked and `01a278c7` paired: the one active device, on Counter 1 |
| 2 | Cold start (force-stop, launch, sign in as Aisyah), straight to Cash & Setup | pass: the drawer-reasons bug (T7 bug 1) is fixed | see below |
| 3 | Photos online, file count, offline restart | pass: 58 files online, 58 offline, photos drawn offline | none needed |
| 4 | Cash and card sale; Order history: rows, search, status, Clear filters | pass, with **bug 1** (the list stays stale); load more not reachable (6 rows, page 50) | T1-0005 cash 2618 + rounding 2, received 3000, `drawer_session_id` set; T1-0006 card 2735, provider visa, no drawer |
| 5 | Refund the cash sale (Customer cancelled, Mei Ling approves) and the card sale (Order prepared wrongly, Faizal approves) | pass | see below |
| 6 | Refund an already refunded order | pass: not offered | none sent |
| 7 | Offline Order history, Try again | pass (`7-history-offline.png`, `7-history-after-retry.png`), see the note | none needed |

### Step 2, drawer reasons from a cold start

After force-stop and launch, sign in, Cash & Setup without opening the Order screen. Today's drawer was counted (the
T7 session), so the tablet read "Drawer closed" with Cash pickup and Open drawer disabled and Add float the one action
allowed (`2-cash-setup.png`). Add float listed "Opening float" and "Top up change" (`2-add-float-sheet.png`). I opened a
new drawer with it, RM 200.00, Opening float, Faizal approving (`2-add-float-approval.png`, `2-drawer-open.png`); then
Cash pickup listed "Scheduled pickup" and "Drawer over limit" (`2-cash-pickup-sheet.png`) and Open drawer "Change
money", "Cash count check", "Random check", "Wrong change given" (`2-open-drawer-sheet.png`); both cancelled.

Server: a second `drawer_sessions` row for Counter 1, `01a278c9`, `open`, float 20000, opened 08:19:48 UTC; movement 0
`opening_float` 20000; `DrawerOpened` accepted (sequence 1). The counted T7 session is untouched.

### Step 3, photos

- Online, after the catalogue sync: Combo Meals tiles show their photos (`3-menu-photos.png`); Desserts: Vanilla Ice
  Cream Sundae (DES-003) shows the icon, the other two photos (`3-desserts.png`); Add-ons: the + icon on every item but
  Garlic Bread, which has its photo (`3-addons.png`).
- `run-as app.genie.pos.terminal.dev ls files/catalog-photos | wc -l`: **58** right after the first pairing, 58 after
  the second, 58 before going offline.
- `svc wifi disable`, `svc data disable`, force-stop, launch: "Offline since 4:20 pm", sign in, Takeaway: every photo
  still drawn (`3-offline-menu.png`); still 58 files. Network back on in step 7.

### Step 5, refunds

- T1-0005 (cash RM 26.20): Details, "The refund comes out of the Counter 1 drawer.", Refund RM 26.20, reasons (six),
  Customer cancelled, Mei Ling approves; toast "Order T1-0005 refunded" (`5-refund-toast.png`); the row reads Refunded
  (`5-refunded-row.png`). Current drawer: Cash sales RM 26.20, Cash refunds −RM 26.20, Expected RM 200.00
  (`5-drawer-after-cash-refund.png`).
- T1-0006 (card RM 27.35): "The refund goes back to the card.", Order prepared wrongly, Faizal approves; row Refunded
  (`5-card-refunded-row.png`). Status: Refunded lists both (`4-history-status-refunded.png`).
- Server: `refunds` T1-0005 kind sale, amount 2618, rounding 2, refunded 2620, reason "Customer cancelled", payments
  `[{tender cash, amount 2618, rounding 2, payment_id …}]`, `drawer_session_id` set, staff Aisyah, approved_by Mei
  Ling; T1-0006 amount 2735, rounding 0, card part, `drawer_session_id` null, approved_by Faizal. Orders `refunded`,
  `refunded` 2620 and 2735, `flagged` false. `OrderRefunded` sequences 12 and 13 accepted. Drawer `01a278c9`:
  cash_sales 2620, cash_refunds 2620, expected 20000, unchanged by the card refund.
- No drawer movement for the cash refund: `MovementKind` has no refund kind (opening_float, float_added, cash_pickup,
  no_sale, count); the refund is the session's `cash_refunds`, as a cash sale is its `cash_sales`. As designed.

### Step 6, refusing a second refund

T1-0005's Details after the refund: "Refunded, paid by cash at 4:22 pm, Takeaway", Reprint only, no Refund button
(`6-refunded-detail.png`). The app refuses before anything is sent, so there is no message to record; the server's
own refusal was not reached from the device.

### Step 7, offline

With wifi and data off, Orders → Order history: "Order history needs a connection." / "Orders show here when the
tablet is back online." / Try again (`7-history-offline.png`). Network on: the status turned Online within seconds but
the page kept the offline message for 10 s and more (`7-online-before-retry.png`): it does not reload by itself. Try
again loaded the day's rows (`7-history-after-retry.png`). Meets the step as written; reloading on reconnect would be
kinder (a note, not a bug).

## Interruption: Counter 1 paired again from elsewhere, and the re-pair

Steps: after step 1, force-stop the app and launch it (step 2's cold start). The lock screen showed, Offline, and
about 25 s later the pairing screen, "Set up this tablet" (`2-cold-start.png`).

Server: at 08:11:07.696 UTC `01a278c0` was revoked and at 08:11:07.721 `01a278c1` paired on Counter 1. Not this
tablet: the user paired emulator-5554 (`pos_tablet`) with the dev bypass to look at it, which by design ends the
counter's earlier device. The check paused until the coordinator relayed the user's go, then this tablet paired again
(08:18:11, `01a278c1` revoked). Not an app bug.

How the app took the revocation:
- It went to "Set up this tablet" on its own, without a crash or an error screen, the language switch and status
  still there.
- What it kept, read with `run-as` after the revocation: `pos.sqlite` with every table empty (devices, staff,
  sync_state, outbox, orders, business_days, drawer_sessions, clock_entries, training_sessions, tax_invoices,
  catalog: 0 rows each); `FlutterSecureStorage.xml` an empty map (no device token). Only `files/catalog-photos/` stayed
  (58 files). Harmless here (the same Tenant paired again and kept them; T8p's fill deletes what a new catalogue no
  longer lists), but a tablet re-paired to another Tenant keeps the first one's photos until its first fill: worth
  a line in T8p's notes if that matters.
- The second pairing's code field kept a stray "8" typed before the field had focus ("8QWERASD"); cleared and retyped.
  An adb artefact, not the app's.

Side effect on the server from 5554's pairing: `01a278c1` sent 4 commands (LinesAdded, PaymentTaken, RoundSent,
OrderCompleted, all accepted) for T1-0004, pos_tablet's unsent commands carried over to the new pairing, adding 1
order line and 1 payment. Not this check's rows.

## Bugs

### Bug 1: Order history does not show sales made since it was first loaded

Steps: open Orders → Order history (it loads T1-0001 to T1-0004). Go to Takeaway, sell T1-0005 (cash) and T1-0006
(card). Back to Orders → Order history: still the four old rows (`4-history-stale.png`). Leave for Takeaway and come
back: still four. Picking Status: Paid reloads, and both new rows show (`4-history-status-paid.png`); Clear filters
then lists all six (`4-history-cleared.png`).

Server: T1-0005 and T1-0006 `completed` and paid (above), `OrderCompleted` accepted at sequences 6 and 11 before the
page was opened again. Code: `OrderHistory` (`lib/features/orders/domain/order_history.dart:331`) reads the first page
in `build()` and again only on a filter change, Try again, a refund or a new business date; the Orders page stays
mounted between tabs, so `build()` does not run again. Nothing reloads it when the tablet completes an order or the
feed advances. A cashier who opens history after a sale doesn't see it, and has no visible refresh but changing a
filter.

## Rows this check created on genie_pos

devices 2 (`01a278c0`, revoked by the interruption, and `01a278c7`, active), drawer_sessions 1 (open, Counter 1),
drawer_movements 1, orders 2 (T1-0005, T1-0006), order_lines 2, payments 2, refunds 2, commands 13 (sequences 1 to
13). Not this check's: `01a278c1` (5554's pairing, revoked) and its 4 commands, 1 order line and 1 payment on T1-0004.
Business day still open; `z_reports` empty; nothing closed.

The emulator was left running with the app open (Order history, signed in as Aisyah), wifi and data on.

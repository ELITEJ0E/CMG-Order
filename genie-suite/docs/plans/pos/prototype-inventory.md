# POS hi-fi prototype v0.8: screen and flow inventory

Source of truth: `reference/20261207 - POS Hi-Fi Prototype v0.8 (local preview).html` (one inline script, about 4,900 lines once the data URIs are stripped). Read alongside `reference/20261207 - POS Changes Summary (v0.1 to v0.8).md`.

Screenshots: `reference/screens/`, 160 PNGs at 1280×800, taken from the prototype panel's jump states (`window.__pos.jump(group, index)`), plus a few states reached by clicking. The prototype panel (`#pt`) is hidden in every shot.

How to read this file:
- Names in `code` are the prototype's own: views `V.<screen>`, overlays `O[<type>]` (keyed on `S.ov.type`), actions `A[<name>]` (bound through `data-a`), and helper functions.
- The script is layered: packages v0.2 to v0.8 redefine or wrap earlier views and actions, so the last definition wins. Everything below describes the last definition.
- "Inference:" marks anything not read directly from the code or the screen.

## 1. Shell and navigation

### Global state and routing
- All state lives in one object, `S`, built by `fresh()`.
- `nav(screen)` sets `S.screen`; `render()` draws `V[S.screen]` and then, if `S.ov` is set, `O[S.ov.type]`.
- `toast(text, {ok})` shows a toast; some toasts carry an Undo.
- Each overlay has a fixed dialog width, set in `DLGW4[type]`.

### Navigation tiers
- **Tier 1, the top bar (the default).**
  - It is drawn by `NAV02()`, and `act02()` decides which tab is lit.
  - The four tabs are Tables, Takeaway, Orders (its count badge is incoming online orders plus queue cards) and Cash & Setup.
  - On the right of the bar: the Online/Offline status, the clock (fixed at 2:31 pm), the staff chip (`g15-staff-chip-menu.png`: switch staff, clock in/out) and Lock.
  - In code the default is `MODE02.lay="top"`, with the comment "Top bar by default (brief)".
- **Tier 1, the side rail (an alternate).**
  - An 88px dark rail, turned on by `?lay=side` or the localStorage key `pos07modes`. On the Order screen the categories move to horizontal tabs above the menu.
  - Screens: `j01`–`j05`; `j06` is the top bar for comparison.
  - The designer's summary calls the side rail the preferred option, which disagrees with the code default (see Q24).
- **Tier 2, inside a workspace.**
  - Orders hub: a segmented switch, Incoming / Queue / Order history, drawn by `o08Hub`.
  - Cash & Setup: a dark left menu with Current drawer, Drawer history, End of day, Devices and Counter & modes (`S.hub4`).
  - Order screen: the category rail on the left. It groups "Core menu" (Popular plus the 11 categories) and "Drinks & extras".
  - Tables: area tabs (Main Hall, Outdoor, Private Room, and in the banquet preset Banquet Hall).
- **Tier 3:** modals and sheets (section 3).
- **Nav hidden.**
  - `hide08()` hides the nav on the `NODOCK4` screens (checkout, splitbills, lock) and while the floor plan is being edited (`S.fe30`).
  - `closed08` replaces tables, order, home and qrsession while `S.eod==="done"`.
- **Service mode** is always full service (`svc:"full"`), so signing in lands on Tables (`b28`).

## 2. Screens (`S.screen`)

| # | Screen | Workspace / tier | What it shows | Actions | States | Screenshots |
|---|---|---|---|---|---|---|
| 1 | `lock` (Lock and sign-in) | No nav | Outlet and counter (Mid Valley Megamall, Counter 1); KPIs (occupied tables, pending online, kitchen queue, staff on shift); device issues; staff switcher (`S.sw40`); 6-digit PIN keypad; language EN / BM / 中文; Clock in/out, Summary report, End of day | `pick-staff`, `kp` / `key` (PIN), `p40-switch`, `p40-pin`, `p40-eod`, `lang`, `ov clock` / `clock-sheet`, `ov report` | Normal; wrong PIN (000000, 3 tries); previous day not closed (`S.overdue`, a manager closes it); offline; store closed / day closed → open business day | a01–a08 |
| 2 | `tables` (Tables floor plan) | Tables tab | Floor board 1600×1100 with pan and zoom ("100%", Fit); table tiles placed by `FL30B` (Square, Circle, Long); a ring colour by dining time (`tbar30`); a QR badge; a Bill badge; area tabs with counts; Key legend; "Table display" (⋯ menu, at most 2 of Amount / Dining time / Guests) | `table`, `tarea`, `p30-move`, `p30-merge`, `p30-props` / `p30-prop`, `p30-edit` (manager), `p30-z` (zoom) | Free, busy, qr, bill; 1h+ crimson; names-only at 35% zoom | b01, b21, b23, b24, b36 |
| 2a | Move / Merge mode (`S.mv30`) | Tables, mode | A banner with steps: pick a seated table, then a free table (move) or a second seated table (merge), then confirm | `p30-ok` → `go30()`, `p30-unpick`, `p30-cancel` | step 1, step 2, ready, done (toast) | b03–b11 |
| 2b | Floor plan editor (`S.fe30`) | Tables, mode, no nav | Studio panel 288px; tools (select, hand, stamp a shape); per-table seats, shape and rotation; area add; multi-select; Undo; Lock | `fe30-tool`, `fe30-stamp`, `fe30-sel`, `fe30-seat`, `fe30-shape`, `fe30-rot`, `fe30-dup`, `fe30-del`, `fe30-areaadd` / `fe30-newarea`, `fe30-undo`, `fe30-save`, `fe30-cancel` | Nothing selected, one selected, several selected, hand tool, area-name dialog (`p30-area`) | b12–b17, b22, b25, b26 |
| 3 | `order` (Order ticket and menu) | Takeaway tab, or a table | Left: category rail. Middle: menu grid (tile, price, sold-out and daypart states, Search menu, 86 button). Right: ticket (order no. or table, dining option, Add member / "Points and vouchers", lines grouped "New, not sent" and by kitchen round "Sent to kitchen 2:05 pm", each round "Preparing" or "Served"; order note; totals line "+SST 6%" or "+10% SC & SST"). Buttons: Hold + Pay (takeaway) or Pay bill + Send n new (table) | `tap-item`, `cat`, `fs` (search), `sel-line`, `qty`, `remove`, `edit-line`, `p80-tk` (one line to takeaway), `send`, `pay`, `p08-hold`, `ov ordermenu4`, `ov order-note`, `ov avail86`, `find-member`, `undo` | Empty; with items; item added + Undo (`c07`); no search results; sold out / breakfast-only; held; table with rounds; a line flipped to takeaway | c01–c12, b02, b30–b37, e21 |
| 4 | `qrsession` (QR pay-later table) | Tables → a QR table | Guest rounds from the Mini Program (`QR30`, for T4 and T9) with time and kitchen state; the bill priced by `qrBill30`; Add items (a POS round); member | `settle-qr` (→ checkout), add items, link member | QR tables can't be moved or merged | b18–b20 |
| 5 | `checkout` | No nav | Left panel 408px: order lines, Subtotal, Service charge 10%, SST 6%, Total, Discounts & vouchers (count), Tax invoice, Split bill. Right: tender tabs (`TABS60`) Cash / Card / DuitNow QR / E-wallet / Offline; Cash shows "Cash due (rounded)", Change, Received, Rounding, smart chips (Exact plus 3), keypad, Confirm cash payment | `tender`, `cash-quick`, `key`, `paid`, `card-decline` / `card-retry` (simulated), `p60-offpay`, `p60-split`, `ov disc`, `ov taxinv`, `ov cancel` | Cash; card waiting / approved / declined; DuitNow QR; e-wallet scan; points; offline card; offline e-wallet; a toast above Confirm; a staff meal needing approval | e01–e06, e08–e14, e17–e20, e32, e34 |
| 5a | Split bill setup (`S.tender==="split"` / `sp4-*`) | Checkout mode | Equally (2–6), By item, By amount; Continue to pay; then a parts strip above the tenders ("Change split" until the first payment, then locked) | `sp4-mode`, `sp4-n`, `sp4-charge`, `parts-amount`, `p60-change`, `p60-payrest`, `p60-exitsplit`, `part-refund` | Setup; paying part n; part paid; leaving a By item split asks "Discard these checks?" | e07, e22–e27 |
| 6 | `splitbills` (By item assignment) | No nav | Unassigned lines on one side and checks on the other; move a line to a check, share a line across checks; add a check | `sb-sel`, `sb-move`, `sb-share`, `sb-add`, `sb-out`, `sb-done`, `split-pay` | Assigning; checks ready; check n paid ("Continue to Check 2") | e28–e31 |
| 7 | `paid` (Payment completed) | No nav | Amount paid, Change due, Payment method, Received; Receipt: Print, Email, QR e-receipt, Tax invoice, No receipt; points earned (member) | `print-rcpt`, `ov email`, `ov receipt-qr`, `ov taxinv`, `p80-done` → `done80()` | Takeaway: starts the next order. Table: back to Tables, the table freed | e15, e16, e33, e35 |
| 8 | `online` (Orders › Incoming) | Orders tab, tier 2 | Cards sorted by `k10Sort` (new, then accepted, then rejected; soonest rider or pickup first); channel tags GrabFood / ShopeeFood connected (in code) | `accept`, `o08-reject`, `ov online-detail`, `ov link` (Find delivery order) | new / acc / rej | f01, f02, f09, f10, f15 |
| 9 | `pickup` (Orders › Queue) | Orders tab, tier 2 | Three columns: New, Preparing, Ready. A card shows the number, source, an age or due tag (late at 10 min or more, soon at 5 or more), items with options; one primary (the longest-waiting late order) | `advance` (Start → Ready → Collected, with Undo) | Empty column "No orders" | f03 |
| 10 | `history` (Orders › Order history) | Orders tab, tier 2 | A table of orders: number, time, type, channel, payment, total, status; search; filters for Period, Channel, Status; sort | `p20-sort`, `o08-menu` / `o08-pick`, `o08-clear`, `ov hdetail` | Filters on; no results | f04, f05, f11–f13 |
| 11 | `hub` (Cash & Setup) with `S.hub4` | Cash & Setup tab | `drawer`: Current drawer (cash, float, sales, refunds, pickups, expected); `dhist`: Drawer history log; `eod`: End of day; `devices`; `counter`: Counter & modes | `hub4`, `ov open-drawer` / `pickup-cash` / `float` / `p45-count`, `eod-close`, `p45-test`, `training-off` | EOD with open checks / ready; previous day | f06–f08, g01, g04–g09, g11–g14 |
| 12 | `closed08` (Day closed) | No nav | Z-report card (Z-20261130-01): Print Z-report, Back to Cash & Setup, Lock POS for night; Open business day (manager) | `p45-zprint`, `p45-night`, open day → approval | Current day; previous day | g02, g10, g19 |
| 13 | Customer screen (`S.cv=1`, `V.customer`) | Second display | idle, live (ticket with options and tax), card, qr, thanks; then email entry or e-receipt QR (`S.k80rc`); themes in `K70_BRANDS` | `p80-cvstep`, `p80-cvmail`, `p80-cvsend`, `p80-cvback`, `cv` | Hungry House / Beely | i01–i14 |
| – | Mode banners | All screens | Training: "practice orders won't count as sales or open the cash drawer". Offline: "Cash and kitchen printing still work, and 3 orders are waiting to sync" | `training-off` | — | h01–h03 |

Not real screens:
- `V.eod` redirects to `hub` with `hub4="eod"`.
- `home` is a pre-v0.8 landing page; full service never shows it.

**Count:** 13 screens (16 with the three modes 2a, 2b and 5a), plus the mode banners and about 40 overlay types.

## 3. Overlays (`O[type]`)

| Overlay | Opened from | What it does | Screenshot |
|---|---|---|---|
| `item` | Menu tile with options; editing a line | Option groups (MOD-xxx), "n of n complete" pills, required groups, qty steppers in multi-select groups (`opt-step`), item note, Selected options with prices, Quantity, "Add to order, RM x" | c03–c06, b32 |
| `p80-pick` | Dining option → Dine-in on a counter ticket | "Pick a table": free tables by area; the unsent items go to the table picked | b29 |
| `p08-type` | Dining option chip | "Dining option": Dine-in / Takeaway; on a table, "all items to takeaway" (`p80-alltk`) | b33, c12 |
| `p08-sent` | Tapping a sent line | Serving option (dine-in / takeaway), Void item → approval | b31 |
| `p08-held` | ⋯ › Held orders (n) | List of held walk-in orders; resume (`p08-resume` puts the current one on hold) | c10 |
| `ordermenu4` | Ticket ⋯ | Print bill (tables, toast only), Move table (not on QR tables), Held orders, Clear new items, Cancel order | b37, c11 |
| `p50-clear` / `p50-clrnew` / `clear-basket` | Ticket ⋯ › Clear new items | Confirm removing the unsent lines | — |
| `order-note` | "Add order note" on the ticket | Free-text order note (`save-onote`, `clear-onote`) | not captured |
| `cancel` | ⋯ › Cancel order, or checkout | Cancel reasons (Customer changed mind, Duplicate order, Wrong order type, Other); no manager PIN | e13 |
| `member-find` | Add member / Find | Phone, email or member no.; Not found → "Create and link member" (`p55-create`); linking | d01–d04 |
| `disc` (Member & Benefits sheet, 640px) | "Points and vouchers", Discounts & vouchers | Tabs (`p64-tab`): Vouchers & points, Discounts, Partner; a staff member sees the staff meal first; guardrails (one bill discount; vouchers need a connection; minimum spend) | d05–d11, e08, e09, e32, b27 |
| `approve` (Manager approval, 848px) | `needApproval(text, next, reasons)` | Left: reason tiles (1 or 2 columns). Right: manager switcher (Faizal R. / Mei L.), 6 PIN dots, keypad; the confirm button is named after the action | e11, b35, g16–g18 |
| `pin` | Change PIN (Counter & modes) | Old / new PIN (`p45-pin*`) | g05 |
| `clock`, `clock-sheet` | Lock / staff chip | Clock in/out for the current staff, or the staff sheet | a05, g09 |
| `taxinv` | Checkout / Paid | "Full tax invoice": Company or name, Tax ID (TIN), Registration number, Email, Address; "Sent to MyInvois once a manager approves"; Issue tax invoice → manager PIN → toast "Tax invoice INV-2026-00418 issued" | e14 |
| `email`, `receipt-qr` | Paid | Email receipt (touch keyboard), QR e-receipt | e16, e33 |
| `p60-part`, `p60-disc` | Split checkout | Part paid; leaving a split ("Discard these checks?") | e26, e27, e31 |
| `online-detail` | Incoming card | Order detail; step `reject` with reasons Item sold out / Too busy to prepare / Closing soon / Other (`K10WHY`) | f09, f10 |
| `link` | Find delivery order | Pick a platform + type the order id (`p10-plat`, `p10-find`); adds a sample order to Incoming | f02 |
| `hdetail` (560px) | History row | Ledger (lines, Subtotal, adjustments, SC, SST, Rounding, Total); Reprint; Refund (Paid, non-platform) or Void (Unpaid) → reason step (void reasons) → manager PIN; "GrabFood handles refunds for its orders" | f05, f13 |
| `avail86` | 86 button beside Search menu | Item availability per channel (`p20chan`: POS, Kiosk, Mini Program, Mobile App); one toggle for all channels (`avail-all`); category filter; "GrabFood and Foodpanda stock is managed in Back Office" | f14 |
| `p30-area` | Floor editor | Name a new area | b16 |
| `open-drawer`, `pickup-cash`, `float`, `p45-count`, `p45-clockout` | Current drawer, EOD | Drawer reason → approval; cash pickup amount + reason; add float; count and close (variance needs a reason); clock out staff | f07, f08, g09, g12, g18 |
| `report` | Lock, End of day | Summary report: counter (All counters or one), date, Print | g03 |
| `devices` | Devices | Receipt printer (Epson TM-m30III USB), Kitchen printer (network 192.168.1.41), Card terminal, Cash drawer, Barcode scanner, Customer screen; Test / Reconnect | g06 |

## 4. Key flows

### 4.1 Sign-in, lock and opening the business day
1. `lock` shows the KPIs and the staff list. Pick staff (`pick-staff`), then type a 6-digit PIN.
   - Prototype rule: any PIN except 000000 signs in. 000000 is wrong, with 3 tries (`a04`).
2. If the previous day isn't closed (`S.overdue`, `a02`), the lock screen offers "Close <day>". `p40-eod` asks for a manager PIN and opens End of day for that day (`g08`).
3. If the day is closed (`S.eod==="done"`), signing in lands on `closed08`. "Open business day" needs a manager PIN (`g19`, `a08`).
4. Signing in lands on Tables (full service, `b28`). Lock returns to `lock` (`A.lockout`).
5. Clock in/out is separate from sign-in (`O.clock`, `a05`). "Staff will clock out after cleaning" is one of the reasons for closing the day with open checks.

### 4.2 Dine-in table order
1. On Tables, tap a table (`A.table`). A free table opens an empty ticket for that table; a seated one opens its record (`ensure30` seeds `t[7].lines` from `SEED30`).
2. Add items.
   - Tiles with no required options add straight to the ticket, with an Undo toast (`c07`).
   - Others open `item`: required groups have `min>0` or `req:true`; MOD-015 Packaging is hidden for dine-in (`groupsFor`).
3. Identical unsent lines are merged (`group52`). The key is the item, its options, the note, the takeaway flag and any discount. Lines are never merged once sent, when a voucher added them, or once a split or payment has started.
4. A line can be flipped to takeaway (`p80-tk`, `b34`), or all lines at once (`p80-alltk`). Takeaway lines carry no service charge.
5. "Send n new" (`A.send`) marks the unsent lines `sent=1`, gives them the next round (round key = table × 100 + round; `RT` maps the round to its sent time) and sets `kst="Preparing"`. The table turns busy.
6. Tapping a sent line opens `p08-sent`, with the serving option and Void item. Voiding a sent line needs a void reason and a manager PIN (`b35`).
7. "Pay bill" opens `checkout` for the table's lines (`e34`).
8. Paid, then `done80()`: the table goes back to free and the screen to Tables.

Gaps in the prototype:
- No action ever marks a line "Served"; that state comes only from the seed.
- "Print bill" is only a toast and never sets the `bill` table state; that state is only seeded (T6).

### 4.3 Takeaway (pay first)
1. The Takeaway tab opens a counter ticket numbered `T-0<S.orderNo>`, starting at T-0420.
2. Add items as above. Packaging (MOD-015) is offered.
3. Pay takes you to `checkout`. There is no service charge; SST is 6%.
4. Paid, then a receipt choice. `done80` starts the next order and `S.orderNo` goes up by one.
5. The kitchen card appears in Queue › New (seeded example: T-0419).
   - Inference: on payment. The prototype's queue is mostly seeded.
6. Dining option › Dine-in on a counter ticket opens "Pick a table" (`p80-pick`). The unsent items move to the table picked.

### 4.4 Held orders
1. Hold (`p08-hold`) is offered only for walk-in (non-table) orders, before any payment.
2. The ticket moves to `S.held` and a new ticket starts.
3. ⋯ › "Held orders (n)" opens `p08-held`. Resuming (`p08-resume`) puts the current ticket on hold in its place (`c10`).
4. A held order has no expiry, and no end-of-day rule covers it (Q20).

### 4.5 Move or merge a table
1. Tables header › Move table (`p30-move`) or Merge (`p30-merge`) sets `S.mv30={mode,from,to}`.
2. Move: pick a seated table, then a free table. Merge: pick two seated tables. Then confirm (`p30-ok` → `go30()`).
   - Move copies the state, guests, seated time, duration and lines to the new table, re-keys the rounds (`rekey30`) and re-prices it (`bill30`).
   - Merge joins the lines into the second table, adds up the guests and keeps the earlier seated time.
   - The source table is freed.
3. A move can also start from the ticket (⋯ › Move table, `p30-movefrom`, `b07`).
4. QR tables can't be moved or merged.
5. If the tables changed meanwhile, the prototype says "The tables changed, pick them again".

### 4.6 Floor plan editor
1. Tables ⋯ › Edit floor plan needs a manager PIN. It sets `S.fe30` and hides the nav.
2. The board is 1600×1100 on a 24px grid.
   - Shapes: Square 104, Circle 136, Long 176×104 (only Long turns, `fe30-rot`).
   - Tools: select, hand (pan), stamp (add a table of a shape).
   - Seats, shape, duplicate, delete, multi-select (`b25`), Undo, Lock.
3. Areas: Main Hall, Outdoor, Private Room. "Add area" asks for a name (`p30-area`, e.g. Terrace). A Banquet Hall preset has 32 tables, B1 to B32 (`b21`, `b22`).
4. Save (`fe30-save`) or Cancel.
   - The code notes that where positions are stored is "an open question for the PM".

### 4.7 Online orders: accept or reject, then the queue
1. Incoming (`online`) lists the `S.online` orders: `{no, ch, type, items, mods, n, total, pay, st:"new"|"acc"|"rej", wait, due}`.
   - Due text comes from `k10Due`: "Rider in n min", "Pickup in n min", or "Takeaway, n min ago" against the fixed clock 2:31 pm (`K10NOW`).
2. Accept (`A.accept`) sets `st="acc"` and adds a card to Queue › New (`f15`). `k10Sync` keeps orders that are not yet accepted off the board.
3. Reject (`o08-reject`): pick a reason (`p10-why`), then `p10-reject` sets `st="rej"` and `why`, and removes any queue card. No manager PIN.
   - Inference: the platform refunds the customer; the POS does not.
4. Find delivery order (`link`): pick a platform, type the id (`p10-find`). A known id jumps to it. An unknown one adds a sample order to Incoming.
   - Inference: this stands in for pulling a missed order from the platform.
5. Queue (`pickup`), `advance`:
   - New → Preparing (Start) → Ready (the customer is notified) → Collected (removed, with Undo).
   - Late is 10 min or more of age, soon is 5 or more; the one longest-waiting late card gets the filled button.
6. Table QR orders (Q-T4) show the live table bill (`k10Total` → `qrBill30`) and are paid at the table (`settle-qr`).

### 4.8 Checkout and each tender
The tenders are `TABS60` = cash, card, duitnow, ewallet, ocard (Offline). `NET60` = card, duitnow, ewallet need the network.

- **Cash**
  - Shows Cash due (rounded) = `r05(total)`, with the Rounding line.
  - Smart chips: Exact plus up to 3 round-ups (e.g. RM 152 / 155 / 160). Keypad for the amount received.
  - Confirm cash payment → `paid`, showing the change due.
  - Inference: cash opens the drawer and adds to `S.drawer.sales`.
- **Card**
  - "Waiting for card" (`e02`). The prototype has Simulate approved / declined buttons.
  - Declined → "Card not approved" with Retry / another method (`e03`). `p60-cancelcard` cancels.
- **DuitNow QR**
  - Shows a dynamic QR on the POS and the customer screen (`e04`, `i03`). Payment confirmation is simulated.
- **E-wallet**
  - Scan the customer's code (`e05`, `p60-scan`).
- **Offline** (`ocard`, `p60-offpay`)
  - For when the terminal or network fails.
  - Card: pick a reason (Card terminal disconnected from POS / Terminal not responding / Store internet outage), card type (Visa, Mastercard, MyDebit, Amex), approval code and trace number from the standalone terminal's slip.
  - E-wallet: reasons QR code failed to generate / Store internet outage / Paid directly to merchant QR stand; provider (Touch 'n Go eWallet, GrabPay, Boost, ShopeePay, Maybank QR) and reference number.
  - Screens: `e12`, `e17`, `e18`, `e19`.
- **Points and vouchers**
  - Applied as adjustments before tender (see 4.10), not as a tender. Points can bring the bill to RM 0 (`e06`).
- **Cancel order** from checkout uses the cancel reasons, with no PIN (`e13`).

### 4.9 Split bill
1. In checkout, Split bill (`p60-split`) offers three modes.
   - **Equally:** 2–6 guests; the parts are equal and the last one absorbs the sen (`e24`, `e25`).
   - **By amount:** type each part's amount; "Pay the rest" (`e22`, `e26`).
   - **By item:** opens `splitbills`. Assign lines to checks, or share a line across checks, which divides it. Each check carries its own discount share (in proportion to its subtotal), its own service charge and SST (`e28`–`e31`).
2. "Continue to pay" shows a strip of parts. Each part takes any tender, and cash parts are rounded.
3. "Change split" works until the first payment; after that the split is locked.
4. A paid part can be refunded with void reasons and a manager PIN (`part-refund`).
5. Leaving a By item split asks "Discard these checks?" (`e27`).
6. Changing a line on a part-paid order needs approval (void reasons).

### 4.10 Member and benefits
1. Add member / Find (`member-find`): search by phone, email or member no.
   - Found → linked; the ticket shows the name and tier ("Farah Z. (Gold)").
   - Not found → "Create and link member" (`p55-create`).
   - A staff account (Ken T.) shows "(Staff)".
2. Member & Benefits sheet (`disc`):
   - **Vouchers & points**
     - Vouchers: item-type (Birthday Cheesecake DES-001, which adds the item, `voucher-add-item`) or amount-type (RM10, minimum spend RM50).
     - Points slider: 100 pts = RM1, capped at the bill (`use-pts`).
     - Point rewards (`claim-item`): Americano 350, Café Latte 450, Loaded Fries 500. Each adds the item as a "Points reward" line, priced off.
   - **Discounts** (`DISCOUNTS`)
     - Senior 10% of the bill, at most RM20; the member is eligible.
     - Mall Tenant 15%, at most RM30.
     - Student Combo RM5 off one item.
     - Burger Tuesday 20%, item level, locked "Only on Tuesdays".
     - Service Recovery RM5 on the bill, manager PIN.
     - One bill discount per order.
   - **Partner:** Mid Valley Gift Voucher, RM10 off. The serial is scanned or typed; one per bill.
   - **Staff:** staff meal (Combo Meals, 1 left; the first combo is free) with a manager PIN (`e10`, `e11`); allowance 64 of 100. Staff earn no points.
   - Guardrail: "Vouchers need an internet connection" when offline (`d09`).
3. Points earned = `floor(total × rate)` (Gold 1.5 per RM), shown on `paid`.

### 4.11 Manager approval
- `needApproval(text, next, reasons?)` opens `approve` (`AP60`).
- The reason is picked either in the approval dialog or in the step before it (P9: "approval is a step after the action").
- Any 6 digits approve. The manager switcher offers only the staff with `mgr` set (Faizal R. HH-0098, Mei L. HH-0103).

Actions that need a reason and a PIN:
- Void a sent line
- Refund or void from history
- Refund one paid part
- Change a line on a part-paid order
- Open the drawer (drawer reasons)
- Cash pickup (pickup reasons)
- Add float (float reasons)
- Close the drawer with a variance (variance reasons)
- End of day with open checks (3 reasons)

Actions that need only a PIN:
- Discount d5
- Staff meal
- Tax invoice
- Training mode
- Counter & modes ("Open Counter & modes")
- Edit floor plan
- Close the previous day from Lock
- Close the day when it is clean
- Open the business day

### 4.12 Void and refund
- **Unsent line:** delete it freely (row control).
- **Sent line:** `p08-sent` › Void item, with void reasons and a manager PIN (`b35`).
- **Whole open order:** Cancel order, with cancel reasons and no PIN (`e13`).
- **History, Paid POS or own-channel order:** Refund RM x, then a reason step, then a manager PIN. `p20back` says where the money goes:
  - cash: "comes out of the Counter 1 drawer"
  - card: "goes back to the card"
  - DuitNow: "the account that paid"
  - e-wallet: "the e-wallet"
  - points: "the member's points"
  - mixed: "each part goes back the way it was paid"
- **History, Unpaid:** Void order ("The order also leaves the kitchen").
- **Platform orders (GrabFood / Foodpanda):** no refund; "GrabFood handles refunds for its orders".
- **Statuses** go Paid → Refunded and Unpaid → Voided. The Unpaid status filter was removed in v0.8.

### 4.13 Cash drawer
- `S.drawer`: `{cash 1284.60, float 200, sales 1912.40, refunds 27.80, pickups 800, log[[time,text,staff,amt]]}`.
- Current drawer (`g11`) actions:
  - Open drawer: reason, then manager PIN (`p45-open`). Drawer reasons: Change money, Cash count check, Random check, Wrong change given.
  - Cash pickup: amount and reason (Scheduled pickup / Drawer over limit), then PIN.
  - Add float: Opening float / Top up change, then PIN.
  - Count & close (`p45-closedrawer`): type the counted cash. A difference against the expected cash needs a variance reason (Change given wrongly / Cash taken out / Other) and a PIN.
- Drawer history (`dhist`, `g13`) lists the log.

### 4.14 End of day and Z-report
1. Cash & Setup › End of day (`eod45`, `g01`) runs pre-close checks.
   - Blocking:
     - Kitchen & pickup orders cleared (View orders)
     - All tables & bills paid (View tables)
     - Staff clocked out (Clock out, `p45-clockout`)
   - Ready & automatic:
     - Cash pickups reconciled
     - Card terminal settlement "Auto"
2. Day summary:
   - Gross sales RM 4,820.50 (`GROSS45`)
   - Cash expected
   - Card & e-wallet RM 3,535.90 (`CARD45`)
   - Orders completed 142 (`ORDERS45`)
   - Print summary
3. "Close with manager PIN" (`eod-close`).
   - With open checks it needs a reason: Staff will clock out after cleaning / Unpaid order written off / Other.
   - Otherwise only a PIN.
   - Sets `S.eod="done"`.
4. `closed08` shows the Z-report Z-20261130-01: Print Z-report, Back to Cash & Setup, Lock POS for night ("The business day stays closed"), Open business day (manager).
5. Previous-day variant: when `S.overdue`, closing from Lock (`g08`, `g10`).
6. Summary report (`report`, `g03`): pick a counter (All counters or one) and a date.

### 4.15 Receipts and tax invoice
- **Receipts:** on `paid` (and after each split check): Print, Email (`email`, typed on the POS or entered by the customer on the customer screen), QR e-receipt, No receipt (`done80`).
- **Reprint:** from History, `hdetail` › Reprint (a toast).
- **Tax invoice:** a full tax invoice (`taxinv`) from checkout or Paid.
  - Fields: Company or name, TIN, Registration number, Email, Address.
  - It needs a manager PIN; "Sent to MyInvois once a manager approves"; it issues INV-2026-00418.

### 4.16 Item availability (86)
- The 86 button beside Search menu opens `avail86` (`f14`); it moved out of Cash & Setup in v0.8.
- `S.avail[code]={pos,kiosk,mp,ma}`. Each item has a per-channel toggle, or one toggle for all channels (`avail-all`).
  - Seeded: PAS-003 sold out everywhere; DRK-013 off on the kiosk.
- Sold-out tiles are greyed on the menu. Daypart items (e.g. Breakfast 07:00–11:00) show as unavailable outside their time (`c09`).
- GrabFood and Foodpanda stock "is managed in Back Office".

### 4.17 Training and offline
- **Training mode**
  - Counter & modes › Training needs a manager PIN.
  - A banner says practice orders "won't count as sales or open the cash drawer"; `training-off` turns it off (`h01`).
- **Offline mode test**
  - `S.offline`: the status turns to Offline, the platform tags turn red, network tenders are disabled and Offline is the way to take card and e-wallet.
  - Vouchers are blocked. The banner says "Cash and kitchen printing still work, and 3 orders are waiting to sync" (`h02`).
- **Counter & modes** (`g14`) also holds Menu sync ("Sync now"), Counter assignment, Language and Change PIN. PINs are reset in Back Office.

## 5. Domain model implied by the mock data

### Entities
| Entity | Fields in the prototype | Notes |
|---|---|---|
| Outlet / Counter | `OUTLET="Mid Valley Megamall"`, `COUNTER="Counter 1"` | Single counter in the prototype; the summary report offers "All counters". |
| Staff | `{id "HH-0142", n, s (short name), role Cashier / Kitchen Crew / Outlet Manager / Assistant Manager, in (clocked in), mgr}` | 6 seeded; a 6-digit PIN; clock in/out. |
| Category | 11: combos, burgers, pizza, grill, breakfast, sides, coffee, cold, desserts, addons, merch (+ a computed Popular) | Grouped on the rail into "Core menu" and "Drinks & extras". |
| Item | `{code "BUR-001", name, cat, pc, price, size, station Grill / Fryer / Pizza Oven / Beverage…, daypart, status Core / New / Limited edition, mods:[{g,req}], desc, contents (combos), defs (defaults)}` | 65 items; the station is the kitchen routing (inference). |
| Modifier group | `{id "MOD-001".."MOD-020", name, full, min, max, slot, opts:[{n, p, d}]}` | Required when `min>0` or when the item link sets `req`; multi-select with qty; MOD-015 Packaging is for takeaway only. |
| Availability | `avail[code]={pos,kiosk,mp,ma}` | Per item per own channel. |
| Table | `[no, state, guests, amt, since, cap, dur, {lines}]` | States: free, busy, qr, bill. |
| Floor position | `FL30B[no]=[area, x, y, shape, rot]` | Areas: main, outdoor, private, banquet. |
| Order / ticket | `S.cart` lines, `S.orderType` Dine-in / Takeaway, `S.table`, `S.member`, `S.disc`, `S.vouchers`, `S.partner`, `S.staffMeal`, `S.pts`, order note | Number `T-0<n>`, one counter sequence. |
| Order line | `{id, code, qty, opts:[{g, n, p, def}], note, sent, round, kst "Preparing" / "Served", tk}` | Price = item price + option prices. |
| Kitchen round | key `table×100+round`, `RT[key]` = sent time | Shown as "Sent to kitchen 2:05 pm". |
| QR session | `QR30[t]={rounds:[[round, time, kst, [[code, qty]]]]}`, channel Mini Program | Pay later at the table. |
| Online order | `{no, ch, type, items, mods, n, total, pay Paid / Unpaid, st new / acc / rej, why, wait, due}` | Channels: GrabFood, ShopeeFood, Foodpanda, Mini Program, Mobile App, Kiosk, Table QR. |
| Queue card | `{no, ch, type, age, due, items:[{t, s}], col 0 / 1 / 2}` | New, Preparing, Ready, then collected. |
| History record | `{no, t, type, ch, pay "Cash" / "Card" / "Card + Cash" / "DuitNow QR" / "E-wallet" / platform name, total, st Paid / Voided / Refunded / Unpaid, items:[[qty, name, amt]]}` | Prefixes: T- POS, K- Kiosk, M- Mini Program, A- Mobile App, GF- GrabFood, FP- Foodpanda, Q-T4 QR table. |
| Payment / tender | method (cash, card, duitnow, ewallet, offline card, offline e-wallet), amount, received, change, rounding; offline adds card type + approval code + trace no., or provider + reference no. | A split adds parts / checks. |
| Split | mode (equal / items / amount), parts / checks with a share of the lines, paid flags | Locked after the first payment. |
| Member | `{id "MBR-000145", name, tier Gold, pts, rate, phone, email, elig[], vouchers[{id, type item / amt, n, v, min, code}], staff, meal {left, item}, allowance}` | Seeded: farah, ken (staff). |
| Discount | `{id d1..d5, n, lvl bill / item, pct, amt, max, cat, elig, locked, mgr}` | One bill discount per order. |
| Point reward | `{code, n, pts}` | 350 / 450 / 500 pts. |
| Partner voucher | serial, RM10 | One per bill. |
| Reason lists | `REASONS.void / drawer / offline / cancel`, `K10WHY`, `RSN45` | Fixed lists in the prototype. |
| Drawer | `{cash, float, sales, refunds, pickups, log[[time, text, staff, amt]]}` | One per counter (inference). |
| Business day | `S.eod` null / "ready" / "done", `S.overdue` | Z-report no. `Z-YYYYMMDD-nn`. |
| Tax invoice | Company or name, TIN, Registration no., Email, Address; id `INV-2026-00418` | Goes to MyInvois. |
| Device | name, model or connection, status | 6 kinds. |
| Brand theme | `K70_BRANDS` | Customer screen. |

### Status transitions
- **Table:** free → busy (first Send) → (bill: seeded only) → free (paid, or moved or merged away). qr is a table holding a QR session.
- **Line:** new (unsent) → sent / Preparing (Send) → Served (seed only). A line can be voided once sent (with approval), or deleted while unsent.
- **Online order:** new → acc (accept, a queue card) or rej (reject with a reason).
- **Queue card:** col 0 New → 1 Preparing → 2 Ready (the customer is notified) → collected (removed, with Undo).
- **History:** Paid → Refunded; Unpaid → Voided.
- **Card payment:** wait → approved or declined → retry, or another tender.
- **Split:** setup → paying (change allowed) → the first part paid (locked) → all paid.
- **Business day:** overdue (previous day open) → open → ready (checks clear) → done (Z-report) → open business day.

### Money rules (`totals()`, overridden in package 80; `bill30()` for table records)
1. `lineUnit` = item price + the sum of the chosen option prices. `sub` = Σ `lineUnit × qty`.
2. Adjustments, each negative, in this order:
   - Discount:
     - Bill level: `min(sub × pct, max)`, or a flat amount.
     - Item level: on the first line of the discount's category only; `unit × pct`, or `min(amt, unit)`.
   - Member vouchers:
     - Amount type: when `sub ≥ min`.
     - Item type: the item's base price.
   - Partner −10.
   - Staff meal = the first combo line's unit price.
   - Points = `pts / 100` RM.
   - Point rewards = the reward line's unit price.
3. `net = max(0, sub + adj)`.
4. Service charge = 10% of net, on Dine-in only.
   - Takeaway-flagged lines are excluded: `sc = net × (1 − tks / sub) × 0.10`.
   - The UI then reads "Service charge 10% (dine-in items)".
5. SST = 6% of (net + sc). SST is charged on takeaway lines too.
6. `total = net + sc + sst`, rounded to the sen with `r2` at each step.
7. Malaysian 5-sen rounding: `r05 = v => Math.round(v*20)/20`.
   - Only cash is rounded: "Cash due (rounded)", with `round = r05(total) − total` on its own line.
   - Card and e-wallet pay the exact total.
   - Example: T3 total RM 151.58 → cash RM 151.60, rounding +0.02 (`e34`).
8. Split: discounts are shared by subtotal; each check gets its own SC and SST; the last check absorbs the sen.
9. Points earned = `floor(total × rate)`, none for staff. Points redeem at 100 pts = RM1.
10. Smart cash chips: Exact plus up to 3 rounded amounts above it.

### Identifiers
- Ticket: `T-0` + a counter starting at 420.
- Channel orders: K-, M-, A-, GF-, FP-, and Q-T<n> for a table QR session.
- Item: `CAT-nnn` (BUR-001, PAS-003, DRK-013, DES-001).
- Modifier group: `MOD-nnn`.
- Staff: `HH-nnnn`. Member: `MBR-nnnnnn`.
- Z-report: `Z-YYYYMMDD-nn`. Tax invoice: `INV-YYYY-nnnnn`.
- Tables: T1–T12, B1–B32.

## 6. Design tokens (from the summary and the CSS)
- **Type sizes:** 14 / 16 / 18 / 28 / 44 (`--t-xs` … `--t-xl`). Font: Urbanist, embedded as a data URI. Icons: Lucide.
- **Button heights:** 40 / 48 / 56 (`--b-sm` / `--b-md` / `--b-lg`). Spacing on a 4px grid.
- **Colours:**
  - Indigo #3A31D8: primary action and focus
  - Emerald #066B49: confirmed or positive
  - Amber #B45309: attention
  - Crimson #BE123C / #E11D48: destructive or overdue
  - Slate: everything else (about 90% of the surface)
  - Dark navy: the side menus and the cash display
- **Widths:** checkout left panel 408px; Member & Benefits sheet 640px; Find member 760px; approval 848px; history detail 560px; Pick a table 560px; floor editor studio panel 288px.
- **Motion:** keycap press 45ms; spring release 160ms. Keypad keys have a raised bottom edge.
- **Table ring colours:** under 30 min slate, 30–60 min amber, 1h+ crimson.

### Customer screen themes (`K70_BRANDS`)
| Theme | Background | Primary | Radius |
|---|---|---|---|
| Hungry House (default) | #FFF4E8 | #F25A24 | 20px |
| Beely | #F4F6FB | #3A31D8 | 16px |

The customer screen's states:
- idle (brand and logo)
- live (the order with options, SC and SST, total)
- card (waiting for the card)
- qr (DuitNow QR)
- thanks (receipt choice)
- email entry (the customer types it) or e-receipt QR

In a real build the theme comes from Back Office (per the code comment).

## 7. What the prototype fakes: open questions for a real build

1. **Card terminal:** which terminal and SDK? The approved / declined outcome is simulated. "Card terminal settlement: Auto" at EOD needs a real batch-settlement model.
2. **DuitNow QR and e-wallets:** which acquirer generates the dynamic QR and confirms payment? How is "scan the customer's code" for e-wallets reconciled?
3. **Printing:** receipt, kitchen tickets per station (items carry `station`), bill print, Z-report, reprint. All are toasts today. Which printer protocol is used, and is kitchen routing by station?
4. **Kitchen:** the Queue is a KDS-lite with three columns.
   - Is there a real KDS?
   - Who marks lines Served (nothing in the POS does)?
   - Does flipping a sent line to takeaway notify the kitchen?
   - How does "Ready" notify the customer?
5. **Delivery platforms (GrabFood, Foodpanda, ShopeeFood):** order ingestion, accept and reject callbacks, prep-time and rider times, the platform refund on reject, menu and stock sync ("managed in Back Office"), and the real "Find delivery order" lookup. The code names ShopeeFood in the status tags while history uses Foodpanda (FP-).
6. **MyInvois (LHDN e-invoice):** submission, the manager approval step, TIN validation, consolidated invoices for walk-ins (inference: required by the e-invoice rules), the invoice numbering.
7. **Offline:** a local store and queue, "3 orders are waiting to sync", order-number allocation offline, conflict handling. How are offline card and e-wallet records reconciled later?
8. **Identity and PINs:**
   - Any 6 digits pass for staff and managers today.
   - Where do staff, roles, PINs and manager rights come from (Back Office / Keycloak, ADR-047)?
   - What is the lockout after 3 wrong tries? What does Change PIN do on the backend?
9. **Floor plan storage:** per outlet; who may edit it; syncing between counters. The code says "open question for the PM".
10. **Tax configuration:**
    - Should SST be 6% on all items including takeaway (Back Office D4, "Ivy's default until the PM rules")? Should the rate be configurable (5% / 6% / 8%)?
    - Is the service charge 10% and Dine-in only, and per outlet?
    - Rounding applies to cash only: confirm.
11. **Discounts engine:** eligibility (the Senior member flag), day locks (Burger Tuesday), caps, stacking rules (one bill discount, vouchers, partner, points), and where discounts are defined (Back Office?).
12. **Members and loyalty backend:** lookup, "Create and link member", points rate per tier, voucher redemption state, the partner voucher serial check, staff meal allowance, and confirmation from the member app.
13. **Business day:** the day boundary and timezone (Asia/Kuala_Lumpur, inference), what "overdue" means, the Z-report numbering, the source of the EOD summary figures (hard-coded `GROSS45`, `CARD45`, `ORDERS45`), and the summary report "All counters".
14. **Several counters and drawers:** one drawer per counter? Counter assignment? Shared tables across counters?
15. **Training mode:** how its data is kept apart (separate ledger, excluded from reports, no drawer kick).
16. **QR pay-later (Mini Program) backend:** session open and close, rounds pushed to the POS, paying at the table from the phone versus at the counter.
17. **Customer screen:** hardware (a second HDMI display, or a separate tablet?), how it pairs with the counter, how the theme is fetched from Back Office, and the customer typing their email.
18. **Menu sync** from Back Office ("Sync now"): items, modifiers, dayparts, prices per outlet, images.
19. **Availability (86):** per channel for own channels; does it push to Kiosk, Mini Program and Mobile App in real time? Is there stock counting, or only on/off?
20. **Held orders:** do they live per device or per outlet? Do they expire, and what happens to them at EOD?
21. **Table "bill" state:** Print bill never sets it. Should printing the bill lock the table or mark it?
22. **Order numbering:** one sequence per outlet or per counter? Daily reset? The prefixes for each channel.
23. **Language scope:** EN, BM and 中文 are offered on Lock. Is the whole UI translated, and are receipts translated?
24. **Default nav layout:** the summary prefers the side rail; the v0.8 code defaults to the top bar ("brief"). Which ships?
25. **Refund mechanics:** card and e-wallet refunds back to the original method need the acquirer. Cash refunds come out of the drawer. The partial refund of a split part.
26. **Audit:** approvals record the manager, reason and action. Where is the audit log kept, and who sees it?

## 8. Screenshot index by group
- a01–a08: start of shift (lock, previous day, sign-in, wrong PIN, clock, offline, store closed, open day)
- b01–b37: tables, move and merge, floor editor, QR tables, banquet, table ticket controls, void approval, Table display menu, table order menu
- c01–c12: ordering, item options, Undo, search, sold out, held orders, the takeaway ⋯ and dining option menus
- d01–d11: members and the Member & Benefits sheet
- e01–e35: checkout, every tender, offline, split bill (equally, amount, items), discounts, staff meal approval, cancel, tax invoice, paid, email; e34–e35 are a table paid in cash
- f01–f15: Orders hub (Incoming, find delivery, Queue, History, refund, drawer dialogs, online detail and reject, filters, 86, after accept)
- g01–g19: End of day, Day closed, summary report, Counter & modes, Change PIN, devices, clock out, drawer, count and close, drawer history, staff chip, approval variants, open business day
- h01–h03: training and offline
- i01–i07: customer screen, Hungry House; i08–i14: Beely
- j01–j06: side-rail layout and top bar

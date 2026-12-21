# Orders hub: header, switch and Incoming (`online`)

Screenshots: `f01-online-orders.png` (three waiting orders), `f15-incoming-after-accept.png` (after accepting the first; the pointer rests on row 1's Accept, so the row and the button show their hover colours). How to read the numbers: [index.md](index.md).

## Opening it

- The Orders tab of the top bar opens the part last seen: Incoming, Queue or Order history. The first time it is Incoming (HTML 5396–5397).
- The Orders tab's badge counts only orders waiting to be accepted (HTML 5390–5391). Queue cards are not in it.
- The Orders tab stays lit on all three parts (HTML 5393–5394).
- The switch changes part at once. Each switch closes an open dialog (HTML 4648).

## Page frame

| Part | Box | Look |
|---|---|---|
| Page | 0, 62, 1280×738 | `#E5E9F1`, padding 16 |
| Panel | 16, 78, 1248×706 | `#FFFFFF`, border 1 `rgba(15,23,42,.12)`, radius 18, padding 16 / 24, gap 16 between header and table |
| Header row | 41, 95, 1198×48 | gap 16 |
| Title "Orders" | 41, 102, 87×34 | 28/800/33.6, `#0F172A` |
| Switch track | 144, 95, 381×48 | `#EEF1F6`, radius 12, padding 4, gap 4 |
| "Incoming" | 148, 99, 128×40 | see below |
| "Queue" | 280, 99, 109×40 | |
| "Order history" | 393, 99, 127×40 | never has a badge |
| "Find delivery order" button | 1050, 99, 189×40 | `#ECEFF6`, radius 10, padding 0 12, gap 8, text 16/700/23.2 `#0F172A`, search icon 20×20 at 1063, 109 |

Switch button: radius 8, padding 0 16, gap 8, 16/700/23.2. Selected: `#FFFFFF`, text `#0F172A`, shadow `0 1px 3px rgba(15,23,42,.12)`. Not selected: transparent, text `#334155`. (CSS 1288 asks for weight 800 when selected; a later rule makes it 700.)

Badge: 22×22 at least, round, 14/700/20.3. Incoming: `#E11D48` with white text, selected or not. Queue: `#E5EAF3` with `#0F172A` text. The badge is 8 px right of the label.

ARIA: the track is `role="tablist"`, label `Orders`; each button is `role="tab"` with `aria-selected`.

## Badge counts (HTML 5460)

| Badge | Counts | At 0 |
|---|---|---|
| Incoming | orders with status new | hidden |
| Queue | every card on the Queue board: New, Preparing and Ready | hidden |
| Order history | nothing | none |

## Table

Box 41, 159, 1198×608: white, border 1 `#E2E7F2`, radius 14. It scrolls inside itself; the column heads stay (`position: sticky`). While rows are hidden below, a soft shadow about 24 px high shows at the bottom edge (CSS 1996).

Column heads: 44 high, 14/700/20.3 `#4B5565`, white, bottom border 1.5 `#DCE2EE`, padding 8 12. A 1×20 line `#DCE2EE` stands at each column's left edge except the first, 12 px from the top.

Rows: 57 high, bottom border 1 `#EDF0F6`, none on the last. Padding 8 12. Hover: `#F8FAFD`. Row 1 is y 204–261, row 2 261–318, row 3 318–375.

| Head | x, w in f01 | x, w in f15 | Cell |
|---|---|---|---|
| Order | 42, 96 | 42, 84 | 16/700 `#0F172A` |
| Channel | 138, 141 | 126, 143 | grey tag |
| Due | 279, 158 | 270, 161 | grey tag, or amber (see below) |
| Items | 437, 407 | 430, 407 | 16/600/23.2 `#0F172A`, one line |
| Total (right) | 844, 98 | 837, 100 | 16/700 `#0F172A`, `RM 51.40` |
| Payment | 942, 84 | 937, 86 | green or amber tag |
| Action (right) | 1026, 212 | 1023, 216 | two buttons |

Column widths follow the content (an auto table; Items asks for 34%), so they move with the data.

Tags: 28.3 high, round, padding 4 12, 14/700/20.3. Grey `#EEF1F6` / `#334155`. Amber `#FEF3C7` / `#92400E`. Green `#DEF7EE` / `#066B49`.

Buttons, each 84×40, gap 8, radius 10, 16/700/23.2; in row 1 at y 212.5:

| Button | x | Look |
|---|---|---|
| Reject | 1050 | `#FFF5F7`, border 1.5 `#F2B8C6`, text `#B01238` |
| Accept, first row | 1142 | `#3A31D8`, no border, white text; hover `#433AE3` |
| Accept, other rows | 1142 | white, border 1.5 `#C5CDDF`, text `#0F172A` |

## Rules

**Which orders show:** only status new. Accepted and rejected orders leave the list (HTML 5470).

**Sort** (HTML 5443–5444): fewest minutes to the rider or pickup first; orders with no time go last; a tie goes to the one that has waited longest.

**Minutes to due** (HTML 5436–5437): the record's `due` if it has one, else the clock time in its type minus the fixed clock 2:31 pm, never below 0.

**Due text** (HTML 5438–5441):

| Order type | Text |
|---|---|
| Delivery with a time | `Rider in 12 min` |
| Pickup with a time | `Pickup in 14 min` |
| Delivery or pickup without a time | `Delivery, 2 min ago` (minutes since it arrived) |
| Other | `Takeaway, 4 min ago`; for a table, `Dine-in T4, 18 min ago` |

**Amber Due tag** (HTML 5471): only on the first row, and only when it is due in 15 minutes or less. Checked: 15 is amber, 16 is grey. The second row stays grey even at 14 minutes.

**Filled Accept:** only the first row.

**Payment tag:** `Paid` is green; any other text, such as `Unpaid`, is amber.

**Items text** (HTML 5465–5467): the first item with its quantity, then how many more lines: `2× Spicy Chicken Combo, +1 more`. "+1" counts lines, not pieces. Too long: cut at a whole word and ended with `…` (HTML 5568–5573), for example `1× Family Feast Combo with a very long name that…`; then "+1 more" is lost.

**Table QR total:** read from the table's bill, not the record (HTML 5448–5449).

## Actions

| Tap | What happens | HTML |
|---|---|---|
| A row | Opens the order's detail | 5472 |
| Reject | Opens the detail dialog straight on its reason step | 5515 |
| Accept | Accepts at once (below) | 4619, 5510–5514 |
| Find delivery order | Opens its dialog; the button is on all three parts | 5463 |

**Accept**, in a row or in the detail. No confirmation, no PIN, no Undo:
1. The status becomes accepted. An open dialog closes.
2. A card goes to the end of the queue list with status New: same number and channel; age is the minutes the order had waited; `due` is copied; the options go on the first item. A pickup keeps its time (`Pickup 2:45`); a delivery keeps only `Delivery`.
3. The row leaves, the badges on Incoming and on the Orders tab drop by 1, and Queue's rises by 1. The next order becomes first.
4. Toast with a green dot: `Order GF-88213 accepted and sent to kitchen`.

The staff member stays on Incoming. Nothing is added to Order history.

Elsewhere: the Lock screen's "Pending online" counts orders waiting to be accepted, and its kitchen queue counts New and Preparing cards (HTML 6427–6428). End of day's "Kitchen & pickup orders cleared" needs an empty queue (HTML 6540–6545).

Toast (both f15 and CSS 1884–1889): bottom centre, 24 px up, 48 high, at most 520 wide, round, `#161C30`, padding 12 24, gap 12. In f15 it is 443, 728, 394×48. Dot 8×8: `#10B981` for success, `#F59E0B` for information. Text 16/700/23.2 white. Shadow `0 16px 36px -10px rgba(15,23,42,.48)`. It goes after 2.6 seconds, or when the screen is left.

## Other states (no screenshot)

**Empty.** The same box with, centred:
- a circle 48×48 `#ECEFF6` at 616, 383 with the inbox icon 24×24 `#4B5565`;
- `No incoming orders`, 18/800/26.1 `#0F172A`, y 439;
- `New GrabFood, Foodpanda, Mini Program and Mobile App orders show here as they come in.`, 16/600/23.2 `#4B5565`, at most 320 wide, three lines from y 473.

**Offline.** A banner 0, 62, 1280×48 pushes the page down 48 px (panel at y 126; the table is then 560 high). `#161C30`, white 16/700, wifi-off icon 20×20 at 16: `Offline since 2:28 pm. Cash and kitchen printing still work, and 3 orders are waiting to sync.` The top bar says `Offline (3)`. Nothing in the hub is disabled: Accept, Reject and Find delivery order work as usual.

**Training mode.** The same banner in `#FFFBEB`, bottom border `#F3CF7A`, text `#92400E`, graduation cap icon: `Training mode: practice orders won't count as sales or open the cash drawer`, and the button `End training` (1159, 65.5, 117×40; toast `Training mode off`). Incoming orders look and act the same.

**Both.** The training colours: `Training mode, offline since 2:28 pm. 3 orders waiting to sync.` and `End training`.

**Side rail layout.** Panel 120, 16, 1144×768; header at y 33; table 145, 97, 1094×670.

There is no loading state, no error state and no late state on this page.

## Sample data (HTML 5546–5551)

Clock 2:31 pm, staff Aisyah R.

| No. | Channel | Type | Items | Options of the first item | Total | Pay | Status | Waited | Due |
|---|---|---|---|---|---|---|---|---|---|
| GF-88213 | GrabFood | Delivery, rider 2:43 pm | 1 × Pepperoni Pizza Combo | Cheese Burst Crust, Iced Lemon Tea | 51.40 | Paid | new | 6 | (12 from the time) |
| M-2291 | Mini Program | Pickup 2:45 pm | 2 × Spicy Chicken Combo, 1 × Regular Fries | Upgrade to Large Fries, Less Ice (Extra chilli packets) | 58.20 | Paid | new | 2 | 14 |
| A-0433 | Mobile App | Pickup 2:53 pm | 1 × Smoky BBQ Beef Burger, 1 × Coca-Cola | Add Cheese Slice, Less Ice | 30.70 | Paid | new | 3 | 22 |
| K-1242 | Kiosk | Takeaway | 1 × Chicken Chop Combo | Soup of the Day, Iced Lemon Tea | 37.70 | Paid | accepted | 4 | |
| Q-T4 | Table QR | Dine-in, T4 (pay later) | 3 orders from guests' phones | Opened at 2:02 pm | 61.70 | Unpaid | accepted | 18 | |

## Open or contradictory

- f01 shows Queue 5 and f15 shows 6. The seed data gives 4, then 5 after accepting (f09 and f10 do show 4). The two shots carry one extra card from an earlier step.
- The minutes never count down: no timer changes them. A time already past reads `Rider in 0 min`.
- A rejected order's reason is stored but shown nowhere.
- ShopeeFood is in the code's status tags, which no screen draws (HTML 5451). Every visible text names GrabFood and Foodpanda.
- The inventory says the Orders badge includes queue cards, and that accepted and rejected orders are listed. The code does neither.
- Nothing says what happens when a platform cancels an order, when accepting fails, or whether a new order makes a sound.

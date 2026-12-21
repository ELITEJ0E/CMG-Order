# Find delivery order (`link`), order detail and reject (`online-detail`)

Screenshots: `f02-find-delivery-order.png`, `f09-online-orders-order-detail.png`, `f10-online-orders-reject-an-order.png`. How to read the numbers: [index.md](index.md).

## The dialog frame all three share

560 wide, centred on the screen, `#FFFFFF`, radius 18, shadow `0 4px 8px -4px rgba(17,17,24,.10), 0 28px 48px -20px rgba(17,17,24,.32)`. Scrim over the whole screen, top bar included: `rgba(17,24,39,.46)`. The height follows the content. It opens in 0.16 s.

| Part | Look |
|---|---|
| Header | padding 24 24 8; title 28/800/35 `#0F172A`; 4 px below, subtitle 16/600/23.2 `#4B5565` |
| Round × (detail and reject only) | 40×40, `#ECEFF6`, icon 20×20 `#334155`, 24 px from the top and right. ARIA label and title `Close` |
| Body | padding 8 24 16, gap 16 |
| Footer | 89 high, top border 1 `#EAEEF5`, padding 16 24 24, gap 8; buttons 48 high, radius 12, padding 0 16, 18/26.1 |

Footer button colours: filled `#3A31D8`, white, weight 800. Grey `#ECEFF6`, `#0F172A`, 700. Red `#FFF5F7`, border 1.5 `#F2B8C6`, `#B01238`, 700. Disabled: the same at 45% opacity.

A tap on the scrim closes any of them. Nothing is kept: opened again, the dialog starts empty.

## Find delivery order (HTML 5501–5508, 5521–5526)

Dialog 360, 208, 560×384. No ×.

| Part | Box | Text and look |
|---|---|---|
| Title | 384, 232 | `Find delivery order` |
| Subtitle | 384, 271 | `Look up a delivery order that didn't come through automatically` |
| Label | 384, 310 | `Platform`, 14/700/20.3 `#334155` |
| Platform tile 1 | 384, 339, 252×56 | `GrabFood` |
| Platform tile 2 | 644, 339, 252×56 | `Foodpanda` |
| Label | 384, 411 | `Order ID`, 14/700/20.3 `#334155` |
| Field | 384, 439, 512×48 | placeholder `e.g. GF-88219` |
| Cancel | 684, 520, 90×48 | grey |
| Find order | 781, 520, 115×48 | filled |

- Tile: white, border 1.5 `#C5CDDF`, radius 12, padding 8 12, text 16/700/23.2 `#0F172A`, left, centred vertically. Selected: `#EEF0FF`, border `#3A31D8`, text `#261FA8`. One at a time.
- Field: white, border 1.5 `#C5CDDF`, radius 12, padding 0 12, text 18/700/26.1 `#0F172A`, placeholder `#4B5565`. Focused: border `#3A31D8` and a 3 px ring `#EEF0FF`. No autocomplete, no spell check.
- Both start empty. Nothing is focused on opening.
- Find order is disabled until a platform is picked and the ID has a character other than a space. No text explains why: the code has `Pick a platform and enter the order ID to continue`, `Pick a platform to continue` and `Enter the order ID to continue`, but the dialog frame hides help lines of that kind (HTML 5281–5283).

**Find order** trims the ID and makes it upper case, then looks for that number among all online orders. The platform picked is not compared.

| Found | Toast | Goes to |
|---|---|---|
| waiting | `Order GF-88213 is already in Incoming` | Incoming |
| accepted | `Order K-1242 is already accepted, see Queue` | Queue |
| rejected | `Order GF-88213 was rejected earlier` | Incoming |
| nothing | `Order GF-88219 added to Incoming` (green dot) | Incoming |

The first three have the amber dot. "Nothing" always adds this sample order, with the ID and platform entered: Delivery, rider 2:58 pm; 1 × Classic Burger Combo, 1 × Onion Rings; options Regular Fries, Coca-Cola; RM 38.60; Paid; waited 0. It shows as `Rider in 27 min`. It has to be accepted like any other.

## Order detail (HTML 5482–5499)

Opened by a tap on an Incoming row. In f09 (GF-88213) the dialog is 360, 179, 560×441.

| Part | Box in f09 | Text and look |
|---|---|---|
| Title | 384, 203 | `Order GF-88213` |
| Subtitle | 384, 242 | `GrabFood, Delivery, Paid RM 51.40` |
| × | 856, 203, 40×40 | |
| Label | 384, 281 | `Items`, 14/700/20.3 `#334155` |
| Items box | 384, 310, 512×92 | white, border 1 `#DCE2EE`, radius 14 |
| Quantity | 401, 323, 28×20 | `1×`, 16/700/20 `#0F172A` |
| Item name | 437, 323 | `Pepperoni Pizza Combo`, 16/700/20 `#0F172A` |
| Options | 437, 351 and 371 | `Cheese Burst Crust`, `Iced Lemon Tea`; 14/600/18 `#4B5565`, 2 px apart |
| Facts box | 384, 418, 512×98 | border 1 `#DCE2EE`, radius 14; two rows 48 high, line between 1 `#EDF0F6` |
| Fact label | x 401, 96 wide | `Customer`, `Rider`; 16/600/23.2 `#4B5565` |
| Fact value | x 513 | `Daniel L.`, `Arrives 2:43 pm, in 12 min`; 16/700/23.2 `#0F172A` |
| Reject order | 384, 549, 132×48 | red, at the far left |
| Accept order | 758, 549, 138×48 | filled, at the far right |

**Items box.** One row per line: padding 12 16, gap 8, line between rows 1 `#EDF0F6`; every second row `#F8FAFD`. A row without options is 44 high. The order's options are all drawn under the first item, one per line. Text in brackets at the end of the options is a note: pencil icon 13×13 and text 14/700/20.3, both `#92400E`, gap 4 (M-2291: `Extra chilli packets`). No item prices and no total line.

**Subtitle:** channel, then Delivery / Pickup / Dine-in / Takeaway, then payment and total. An accepted order adds `, accepted`; a rejected one `, rejected`.

**Second fact:**

| Type | Label | Value |
|---|---|---|
| Delivery | `Rider` | `Arrives 2:43 pm, in 12 min`, or `Time not given` |
| Pickup | `Pickup` | `2:45 pm, in 14 min`, or `Time not given` |
| Other | `Order type` | `Takeaway, placed 4 min ago` |

**Customer** (HTML 5446): GF-88213 `Daniel L.`, M-2291 `Mei Ling T.`, A-0433 `Arif H.`, K-1242 `Kiosk order, no name given`, Q-T4 `Table T4 guests`, GF-88219 `Siti N.`; any other order `No name given`. No phone number is shown.

**Footer by status:** waiting: Reject order and Accept order. Accepted: one button `Print slip`, white, border 1.5 `#C5CDDF`, printer icon 18×18, 384, 129×48; toast `Reprinted slip for K-1242`. Rejected: no footer. Incoming lists waiting orders only, so no tap in v0.8 reaches the last two.

**Accept order** does what Accept in the row does: see [orders-incoming.md](orders-incoming.md). **Reject order** turns the same dialog into the reject step.

## Reject step (HTML 5481–5487, 5515–5519)

Reached by Reject in a row or Reject order in the detail. In f10 the dialog is 360, 170, 560×461.

| Part | Box in f10 | Text and look |
|---|---|---|
| Title | 384, 194 | `Reject order GF-88213?` |
| Subtitle | 384, 233, 456 wide, two lines | `GrabFood tells the customer, and the channel refunds the paid order` |
| × | 856, 194, 40×40 | |
| Label | 384, 298 | `Reason`, 16/700/23.2 `#0F172A` |
| Pill | 444, 295, 80×28 | `Required`, 14/700/20.3, `#FEF3C7` / `#92400E`, round |
| Reason list | 384, 331, 512×194 | white, border 1.5 `#D5DDEA`, radius 12 |
| Reason rows | y 332, 380, 428, 476; 48 high | `Item sold out`, `Too busy to prepare`, `Closing soon`, `Other`; text x 431, 16/700/23.2 `#0F172A`; line between 1 `#E4E9F2` |
| Radio dot | x 399, 20×20 | white, border 2 `#9CA8C2` |
| Back | 683, 558, 73×48 | grey |
| Reject order | 764, 558, 132×48 | red, disabled |

- Subtitle of an order that is not paid: `Foodpanda tells the customer`. The channel's name is always first, for Mini Program and Mobile App too.
- No reason is picked at first.
- Picked: the row is `#EEF0FF` with text `#261FA8`; the dot has a `#3A31D8` border and a 10×10 `#3A31D8` centre; the pill becomes `Selected`, `#DEF7EE` / `#066B49` (79 wide); Reject order turns on. Nothing moves.
- `Other` asks for no text.
- The code's `Pick a reason to continue` is hidden, as above.

**Back** goes to the order's detail and forgets the reason, also when the step was opened from the row's Reject button. **×** closes the dialog.

**Reject order**, no PIN and no Undo:
1. The status becomes rejected and the reason is stored.
2. Any queue card with that number is removed.
3. The dialog closes and the row leaves; the badges on Incoming and on the Orders tab drop by 1.
4. Toast with the amber dot: `GF-88213 rejected`.

It adds nothing to Order history and changes no item's availability.

## Open or contradictory

- The customer name is a list in the prototype, not part of the order record.
- A note such as `(Extra chilli packets)` is drawn as a note here, but on the Queue card after accepting it stays inside the option text: `Less Ice (Extra chilli packets)`.
- Looking up an ID never fails: there is no "not found", loading, offline or wrong-platform state.
- Options belong to the whole order in the record, so options of a second item cannot be shown.
- The toast for an accepted order says `see Queue`, but the order may already have been collected.
- `Item sold out` does not lead to the availability dialog.
- The refund is only a sentence: no refund record, and nothing says who refunds a paid Mini Program or Mobile App order.

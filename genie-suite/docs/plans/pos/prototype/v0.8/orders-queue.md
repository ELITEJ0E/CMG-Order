# Orders hub: Queue (`pickup`)

Screenshot: `f03-pickup-control.png`. Page frame, header, switch, badges and banners: [orders-incoming.md](orders-incoming.md). How to read the numbers: [index.md](index.md).

## Board

Three equal columns from y 159, 608 high, gap 16 (HTML 5536–5541).

| Column | Box | Fill | Pill text and colour |
|---|---|---|---|
| `New` | 41, 159, 389×608 | `#ECEFF6` | `#0F172A` |
| `Preparing` | 446, 159, 389×608 | `#FEF7E6` | `#92400E` |
| `Ready` | 850, 159, 389×608 | `#E6F5EE` | `#066B49` |

- Column: radius 18, padding 12, gap 12 between cards. Each column scrolls by itself, its head included.
- Head: 37 high. Pill: white, round, 31 high, padding 4 12, gap 8, text 16/700/23.2, with an 8×8 dot in the text's colour. In New it is 57, 173, 73×31.
- Count, 8 px right of the pill: 16/700/23.2 `#4B5565`. It shows at 0 too.

## Card

In New, T-0419 is 53, 220, 365×255: white, border 1 `rgba(15,23,42,.07)`, radius 14, padding 12, gap 8, shadow `0 2px 6px rgba(15,23,42,.06)`. The height follows the content. A card itself does nothing when tapped.

| Part | Box in T-0419 | Look |
|---|---|---|
| Number | 66, 234 | 18/800/26.1 `#0F172A` |
| Source | 131, 233, 43×28 | 14/700/20.3 `#334155` on `#EEF1F6`, radius 6, padding 4 8 |
| Age tag, at the right | 353, 233, 51×28 | 14/700/20.3, radius 6, padding 4 8; colours below |
| Item | 66, 270 | `1× Classic Burger Combo`, 16/700/23.2 `#0F172A` |
| Options | 66, 300 and 320 | 14/600/18 `#4B5565`, one per line, 2 apart, cut with `…` |
| Note | 66, 342 | pencil 13×13 and text 14/700/20.3, both `#92400E`, gap 4 |
| Button | 66, 422, 339×40 | full width, radius 10, 16/700/23.2 |

Source is the channel (`POS`, `Kiosk`, `GrabFood`, …), or for dine-in the type: `Dine-in, T7`.

**Late card:** border 2 `#E11D48`, fill `#FFFBFB`. In f03, T-0418 is 458, 220, 365×232; its content sits 1 px further in.

## Age tag (HTML 5529–5531)

Checked in this order:

| Case | Text | Colours (fill / text) |
|---|---|---|
| In Ready, a pickup | `Pickup ready` | `#DEF7EE` / `#066B49` |
| In Ready, any other | `Ready 0 min` | `#DEF7EE` / `#066B49` |
| Has a due time | `Pickup 2:45 pm`, or `Pickup in 14 min` when the card has no clock time | `#F1F4F9` / `#4B5565` |
| Waited 10 min or more | `12 min late` | `#FDE3E9` / `#B01238`, and the late card |
| Waited 5 to 9 min | `6 min` | `#FEF0CE` / `#8A4A00` |
| Waited 0 to 4 min | `0 min` | `#F1F4F9` / `#4B5565` |

A card with a due time is never late or amber, whatever its age. Late counts in New and Preparing only.

## Order of the cards (HTML 5539)

New and Preparing: late cards first, then cards without a due time, then cards with one; within each, the longest wait first. Ready is not sorted: cards stand in the order of the list behind the board.

## Buttons

| Column | Label | Look |
|---|---|---|
| New | `Start` | grey `#ECEFF6`, `#0F172A` |
| Preparing | `Ready` | grey |
| Ready | `Collected` | filled `#3A31D8`, white, on every card |

One more is filled: the button of the late card that has waited longest, over New and Preparing together (HTML 5538). So T-0418's `Ready` is filled in f03 and K-1242's is grey. With no late card, only Collected is filled.

## Actions (HTML 4621, 4561)

Nobody is asked for a PIN or a confirmation.

| Tap | What happens |
|---|---|
| Start | The card moves to Preparing. No toast. Its age stays |
| Ready | The card moves to Ready and its age becomes 0. Toast, green dot: `Order T-0418 ready, customer notified` |
| Collected | The card leaves the board; Queue's badge drops by 1. Toast with Undo: `Order T-0418 collected` |
| Undo | The card comes back in Ready with its age, at the end of the list. The toast goes |

Undo stays for 5 seconds (checked: there at 4 s, gone at 5.3 s); other toasts 2.6 seconds. Leaving the screen ends it at once. Only the last collected order can be undone. Start and Ready cannot be taken back.

Toast with Undo: 480, 712, 319×64. `Undo` is 68×40, white, round, 16/700/23.2 `#0F172A`, 18 px after the text. The rest of the toast is as in [orders-incoming.md](orders-incoming.md).

## How a card gets here

| From | Card | HTML |
|---|---|---|
| Accepting an incoming order | New; age is the minutes it had waited; keeps a due time only if the record has one | 4619, 5512–5514 |
| Taking payment at the till | New, first in the list, age 0, source POS or `Dine-in, T…`; only lines not sent to the kitchen before. No such lines, no card | 4577, 8280 |
| An order note at the till | One more line `Order note` with the text as a note | 7703–7704 |

- An online order still waiting is taken off the board on every redraw (HTML 5454).
- Sending a table's round to the kitchen adds no card.
- Rejecting an order removes its card.

## Other states (no screenshot)

**Empty column:** a block 160 high at least, centred: a white circle 48×48 (211, 259 in New) with the inbox icon 24×24 `#4B5565`, then `No orders`, 18/800/26.1 `#0F172A`, y 315. The other columns stay as they are. With all three empty each says `No orders`, and Queue's badge is hidden.

**Many cards:** the column scrolls. There is no "more" mark and no shadow at its edge.

**Offline and training:** only the banner; all buttons work and the texts are the same, `customer notified` included.

**After accepting all three sample orders and the found order FP-1**, New holds, top to bottom: GF-88213 `6 min`, T-0419 `0 min`, FP-1 `0 min`, A-0433 `Pickup 2:53 pm`, then M-2291 `Pickup 2:45 pm`.

## Sample data (HTML 5552–5557)

f03 shows these without M-2291, with Incoming at 2 (M-2291 accepted) and Queue at 4.

| No. | Channel | Type | Age | Due | Items | Column |
|---|---|---|---|---|---|---|
| T-0419 | POS | Takeaway | 0 | | 1 × Classic Burger Combo: Onion Rings, Coca-Cola, note `No pickles`; 1 × Vanilla Ice Cream Sundae: Chocolate Sauce | New |
| M-2291 | Mini Program | Pickup 2:45 | 2 | 14 | 2 × Spicy Chicken Combo: Upgrade to Large Fries, Less Ice, note `Sauce on the side`; 1 × Regular Fries | New (removed while it waits to be accepted) |
| K-1242 | Kiosk | Takeaway | 6 | | 1 × Chicken Chop Combo: Soup of the Day, Iced Lemon Tea | Preparing |
| T-0418 | POS | Dine-in, T7 | 12 | | 2 × Café Latte: Regular, Less Sugar; 1 × Chocolate Lava Cake: Vanilla Ice Cream Scoop | Preparing |
| A-0429 | Mobile App | Pickup | 9 | | 1 × Kids Nuggets Meal: Regular Fries, Hot Chocolate | Ready |

## Open or contradictory

- `12 min late` is the whole wait, not the time past the 10-minute limit.
- A delivery loses its rider time when accepted: the card shows only its age and can turn late, while a pickup never can.
- A-0433 (due in 22 min) stands above M-2291 (due in 14) because cards are sorted by wait, not by due time.
- The code comment says f03's M-2291 card shows in New (HTML 5564). It does not: it was removed while waiting, and the demo step only changes its status.
- M-2291's seed card has the note `Sauce on the side`; the order record says `Extra chilli packets`.
- Ages never grow; no timer runs.
- `customer notified` shows for every order, dine-in and till orders included. Nothing says how.
- A dine-in card (T-0418) exists only as seed data or by paying at the till: table rounds never reach the board.
- The older names "Pickup control" and "Pickup" remain in the code and the screenshot's file name; the screen says Queue.

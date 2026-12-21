# Item availability, the 86 dialog (`avail86`)

Screenshot: `f14-item-availability-86-dialog.png`. How to read the numbers: [index.md](index.md).

## Opening it

A round button at the right of the Order screen's "Search menu" field, with a pencil icon (HTML 6863, 7117): 792, 78, 40×40, `#ECEFF6`, icon 20×20 `#334155`. ARIA label and title: `Item availability`. No text and no "86" is drawn. It is on the Order screen for takeaway and for a table. Any staff member may open it and change it: no PIN.

It lies over the Order screen, so the ticket is kept.

## Frame

Dialog 120, 100, 1040×600 (at most the screen less 48 wide and 32 high), `#FFFFFF`, radius 18, same shadow and scrim as the other dialogs. Its size does not change with the content. No ×; a tap on the scrim closes it.

| Part | Box | Text and look |
|---|---|---|
| Title | 144, 120 | `Item availability`, 28/800/35 `#0F172A` |
| Subtitle | 144, 159 | `Mid Valley Megamall, changes update right away` (the outlet's name), 16/600/23.2 `#4B5565` |
| Category list | 144, 198, 160×40 | `All categories`, 16/700/23.2 `#0F172A`, `#ECEFF6`, radius 10, padding 0 36 0 12, chevron at the right. ARIA label `Category` |
| Sold out filter | 312, 198, 102×40 | `Sold out` and the count `2`; 16/700/23.2 `#0F172A`, `#ECEFF6`, radius 10, gap 8 |
| Search | 836, 198, 300×40 | white, border 1.5 `#BFC7D8`, round; icon 18×18 `#4B5565` at 851; placeholder `Search items`, 16/600/23.2 `#4B5565`. ARIA label `Search item` |
| Table | 144, 250, 992×357 | white, border 1 `#E2E7F2`, radius 14; scrolls inside |
| Footer | 120, 619, 1040×81 | top border 1 `#EAEEF5`, padding 12 24 20 |
| Footer text | 144, 646 | `Manage GrabFood and Foodpanda stock in Back Office.`, 14/600/20.3 `#4B5565` |
| Refresh menu | 882, 632, 173×48 | grey `#ECEFF6`, refresh icon 20×20, 18/700/26.1 `#0F172A`, radius 12 |
| Done | 1062, 632, 74×48 | `#3A31D8`, white 18/800/26.1, radius 12 |

Sold out filter when on: `#EEF0FF`, border 1.5 `#3A31D8`, text and count `#261FA8`. Search when focused: border `#3A31D8` and a 3 px ring `rgba(58,49,216,.14)`.

## Table

Heads: 44 high, 14/700/20.3 `#4B5565`, bottom border 1.5 `#DCE2EE`; the 1×20 lines between columns as in Incoming. They stay while the rows scroll. A soft shadow shows at the bottom while more rows are below.

| Head | x, w in f14 | Cell |
|---|---|---|
| `Item` | 145, 291 | photo 44×32, radius 6, then 12 px, then the name 16/700/23.2 `#0F172A` |
| `Category` | 436, 144 | 16/600/23.2 `#4B5565` |
| `POS` | 580, 78 | switch, centred |
| `Kiosk` | 659, 78 | switch |
| `Mini Program` | 737, 119 | switch |
| `Mobile App` | 856, 106 | switch |
| (no text; ARIA label `Quick action`) | 962, 173 | button, right |

- Rows are 57 high, the first at y 295; bottom border 1 `#EDF0F6`, none on the last. Column widths follow the content, so they move when the list is filtered.
- No photo: the same 44×32 box in `#ECEFF6` with a bowl icon 18×18 `#4B5565`.
- Switch: 48×28, radius 14, with a tap area of 64×40. On `#3A31D8`, knob at the right; off `#CBD3E3`, knob at the left. Knob 20×20 white, 4 px from the edge, moves in 0.15 s.
- A switch is `role="switch"` with `aria-checked` and a label like `Classic Beef Burger on Mini Program`.
- Button: `Mark sold out` (124×40) when all four channels are on, else `Mark available` (135×40). White, border 1.5 `#C5CDDF`, radius 10, 16/700/23.2 `#0F172A`. The row itself does nothing when tapped.

## Filters (HTML 5684–5689)

- Category choices, in this order: All categories, Combo Meals, Burgers, Pizza & Pasta, Grill & Salads, Breakfast, Sides & Snacks, Coffee & Hot, Cold Drinks, Desserts, Add-ons, Merchandise. It is the browser's own list.
- Sold out shows items with any channel off. Its count is over the whole menu, whatever else is filtered.
- Search looks in item names only, at every key, ignoring capitals and accents.
- The three work together.
- The category, the Sold out filter and the search are kept when the dialog is closed and opened again.
- Rows stand in the menu file's order (burgers first, combos near the end), not in the order of the category list.

## Actions

| Tap | What happens | HTML |
|---|---|---|
| A switch | That item turns on or off on that one channel, at once. No toast | 4622 |
| Mark sold out | All four channels off. Toast: `Classic Beef Burger sold out on POS, Kiosk, Mini Program and Mobile App` | 5711–5713 |
| Mark available | All four channels on, also when only one was off. Toast: `Seafood Marinara available on POS, Kiosk, Mini Program and Mobile App` | 5711–5713 |
| Refresh menu | Toast with a green dot: `Menu updated (65 items, 2 changes)`. The dialog stays open; nothing changes | 4625 |
| Done | Closes the dialog. Nothing is left to save | 5701 |

No confirmation and no Undo. The scroll position stays. With the Sold out filter on, an item made fully available leaves the list at once.

The sold-out toasts have the amber dot and take two lines: 520 wide, 70 high, at 290, 706, below the dialog.

## What follows on the Order screen

Only the POS switch matters there (HTML 6840–6843, 4533–4534):
- The item's tile is at 50% opacity and has the line `Sold out`, 16/600/23.2 `#4B5565`, between name and price.
- A tap adds nothing and shows `Seafood Marinara is sold out. Try Pepperoni Pizza instead.` The suggestion is the first other item of the same category in the menu file's order that is on for POS and not breakfast-only. With none: `Seafood Marinara is sold out`.
- Lines already on a ticket do not change.

The other three switches change nothing visible.

## Empty states (no screenshot)

In the table's box, centred, without column heads; checked in this order. Circle 48×48 `#ECEFF6` with a 24×24 icon; title 18/800/26.1 `#0F172A`; text 16/600/23.2 `#4B5565`, at most 320 wide; button grey, 40 high.

| When | Icon | Title | Text | Button |
|---|---|---|---|---|
| A search is typed | search | `No items match “zzz”` | `Try another name, or clear the search.` | `Clear search` (clears the search only) |
| Sold out is on | bowl | `Nothing is sold out` | `Items marked sold out on any channel show here.` | none |
| Otherwise | bowl | `No items in this category` | `Pick All categories to see every item.` | `Show all` |

Offline and training: the dialog has no state for either; every switch works.

## Sample data

65 items, all on for all four channels, except (HTML 3916–3917):

| Code | Item | Category | POS | Kiosk | Mini Program | Mobile App |
|---|---|---|---|---|---|---|
| PAS-003 | Seafood Marinara | Pizza & Pasta | off | off | off | off |
| DRK-013 | Vanilla Milkshake | Cold Drinks | on | off | on | on |

Hence `Sold out 2`. f14 shows BUR-001 to BUR-005, all `Burgers`: Classic Beef Burger, Smoky BBQ Beef Burger, Crispy Chicken Burger, Spicy Crunch Burger, Plant-Based Burger; then the top of Pepperoni Pizza. Seven items have no photo: Vanilla Ice Cream Sundae, Add Cheese Slice, Add Beef Patty, Upgrade to Large Fries, Upgrade to Large Drink, BBQ Sauce and Truffle Mayo Dip. Behind the dialog: the Order screen, Takeaway, empty ticket.

## Open or contradictory

- The button's icon is a pencil; nothing on it says sold out or 86.
- Searching with the Sold out filter on and finding nothing says only that the name does not match.
- `Nothing is sold out` also shows when another category does have a sold-out item, while the count beside it is not 0.
- One switch is silent, but the row's button shows a toast.
- The placeholder is `Search items`; its ARIA label is `Search item`.
- An item sold out for one channel looks the same in the count as one sold out everywhere.
- A combo is its own item: marking a burger sold out does not touch combos that hold it.
- Options (a sold-out crust or drink inside an item) cannot be marked.
- There is no stock number, no "until tomorrow" and no record of who changed it.
- GrabFood and Foodpanda are sent to the Back Office, though Incoming takes their orders.

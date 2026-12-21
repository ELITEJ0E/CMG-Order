# Full tax invoice (`taxinv`)

Screenshot: `e14-tax-invoice.png` (opened from Checkout, before paying). How to read the numbers: [index.md](index.md). The last definition wins: HTML 7532–7536; the older one at 4426–4428 is never drawn.

## Ways in

| From | Button | Box and look | HTML |
|---|---|---|---|
| Checkout, foot of the bill | `Tax invoice` | 275, 731, 132×40, `#ECEFF6`, radius 10, receipt icon 16×16, 16/700/23.2 `#0F172A` | 7341 |
| Paid card, foot, left | `Tax invoice` | 384, 594, 171×48 (cash payment), `#ECEFF6`, radius 14, icon 20×20, 18/800/26.1 | 7591 |

- Both are always on: no rule on the amount, the payment method, the member, offline or training.
- On Checkout it shows with every tender, and in a split with every guest or check. It is missing on the By item screen where items are put on checks, and it is under the card while `Guest 1 paid` shows.
- **Not offered:** Order history and its order detail, the Queue, Tables, the ticket's `⋯` menu, and the customer screen. A menu holding it exists in the code (5069) but nothing opens it.
- So once the Paid card is left (Print, Email, QR e-receipt or No receipt), there is no way to ask for one for that order.

## Dialog (e14)

Sheet 360, 120, 560×560, white, radius 18. Backdrop `rgba(17,24,39,.46)`. No round ×. From the Paid card it has the same box and takes the card's place.

| Part | Box | Look |
|---|---|---|
| Title `Full tax invoice` | 384, 144 | 28/800/35 `#0F172A` |
| `Order T-0421 (RM 107.27)` | 384, 183 | 16/600/23.2 `#4B5565` |
| Foot line | y 591 | 1 px `#EAEEF5` |
| `Sent to MyInvois once a manager approves` | 384, 612, 207 wide, two lines | 14/600/20.3 `#4B5565` |
| `Cancel` | 599, 608, 106×48 | `#ECEFF6`, radius 14, 18/800/26.1 `#0F172A` |
| `Issue tax invoice` | 713, 608, 183×48 | `#3A31D8`, white, radius 14, lip 4 px `#1D158A`, 18/800/26.1 |

### Fields

| Label | Label y | Input box | Placeholder | Type |
|---|---|---|---|---|
| `Company or name` | 222 | 384, 250, 512×48 | `e.g. Your Company Sdn Bhd` | text |
| `Tax ID (TIN)` | 314 | 384, 343, 248×48 | `e.g. C20880012345` | text |
| `Registration number` | 314 | 648, 343, 248×48 | `e.g. 201901023456` | text |
| `Email` | 407 | 384, 435, 512×48 | `e.g. you@yourcompany.com` | `email` |
| `Address` | 499 | 384, 527, 512×48 | `e.g. Your street, postcode and city` | text, one line |

- Label: 14/700/20.3 `#334155`, 8 px over the input. 16 px between rows and columns.
- Input: white, border 1.5 `#C5CDDF`, radius 12, padding 0 12, 18/700/26.1 `#0F172A`; placeholder the same size in `#4B5565`. In focus: border `#3A31D8` and a 3 px ring `#EEF0FF` (CSS 1728–1730, 3045, 3121).
- All start empty. A linked member's name and email are not filled in. No field has the focus when the dialog opens.
- Keyboard: the device's own, the email one for Email, the ordinary one elsewhere (no number keyboard is asked for). Enter does nothing.

**Checks and error words: none.** No field is marked required or optional, no length limit, no format check. `Issue tax invoice` is always on and goes forward with everything empty; `notanemail` is accepted.

**With the touch keyboard open** (checked at 320 px): the sheet moves to y 8 and is 464 high; title and foot stay, the body between them scrolls to the field, and the buttons end 20 above the keys (HTML 8470–8560).

## Actions

| Tap | What happens | HTML |
|---|---|---|
| Cancel | Closes. Typed values are lost. From the Paid card, the Paid card comes back | 4508, 7576 |
| The backdrop | Nothing | 7532, 5283 |
| Issue tax invoice | The manager approval takes the dialog's place | 4600, 7536 |
| Approve | Toast `Tax invoice INV-2026-00418 issued`, green dot. Back to Checkout, or to the Paid card | 4607 |

The toast is 322×48: at 691, 651 on Checkout, at 479, 666 on the Paid card. Its look is in [training.md](training.md#toasts).

## Manager approval (no screenshot for this one; the same layout as `g18`)

One column, no reason step (HTML 7839–7853; CSS 3425–3455). Sheet 420, 109, 440×582, white, radius 20.

| Part | Box | Look |
|---|---|---|
| `Manager approval` | 444, 133 | 28/800/32.2 `#0F172A` |
| `Full tax invoice for Order T-0420` | 444, 169 | 16/600/23.2 `#334155` |
| `Manager PIN` | 444, 209 | 18/800/26.1 `#0F172A` |
| `Faizal R.`, `Mei L.` | 444 and 644, 252, 192×48 | radius 12, border 1.5 `#D5DCEB`, 14/700/20.3; initials in a 32×32 circle `#161C30`; chosen: fill `#EEF0FF`, border and circle `#3A31D8`, text `#261FA8`. The first is chosen at the start |
| Six dots | 568 to 712, 320, 14×14 each, 12 apart | ring 2 `#B5C0D6`; entered: filled `#3A31D8` |
| Keys `1`–`9`, `Clear`, `0`, delete | 444, 354, each 125×52, 8 apart | white, border `#D5DDEA`, radius 12, lip 3 px `#C4CEE0`, 28/800; `Clear` 16/700 `#334155` with no fill |
| `Cancel` | 505, 627, 106×48 | `#ECEFF6` |
| `Approve tax invoice` | 623, 627, 213×48 | `#3A31D8`; at 45% until six digits are in |

Any six digits pass; no wrong PIN is drawn. Cancel, or a tap on the backdrop, closes the approval and drops the typed invoice: it returns to Checkout or the Paid card, not to the form.

## After sending

| State | Drawn? |
|---|---|
| Sending, pending | No |
| Issued | Only the toast |
| Refused or failed, by MyInvois or the network | No |
| The invoice number, a QR code or a link shown anywhere | No |
| Printing, emailing or resending it | No |
| A mark on the order, Paid card, receipt or history | No. The button still says `Tax invoice` and can be used again; the form opens empty and gives the same number |
| Cancelling it, or a credit note after a refund | No |

**Offline:** the same dialog and words; approving still says `issued`. **Training:** the same; see [training.md](training.md).

## Which amount and order it names

| Case | Second line |
|---|---|
| Checkout, nothing paid before | The bill's exact total: `RM 107.27` |
| Paid card, cash | The rounded amount: `RM 107.25` |
| Paid card, other methods | The exact total: `RM 107.27` |
| A check or a guest in a split | The whole order: `RM 191.34` while the check on screen is `RM 95.61` |
| A table | `Order T-0420`, never the table's name |

## Sample data

e14: T-0421, Takeaway: 1 × Spicy Chicken Combo `35.10`, 2 × Classic Beef Burger `39.40`, 1 × Vanilla Ice Cream Sundae `11.80`, 1 × Café Latte `14.90`; Subtotal `RM 101.20`, SST 6% `RM 6.07`, Total `RM 107.27`. Invoice number: always `INV-2026-00418`. Managers: Faizal R., Mei L.

## Open or contradictory

- **A wrong amount and number from the second order on.** The last paid order is never cleared (HTML 7532, 4600). With T-0420 paid, the dialog on T-0421 (a RM 12.90 latte) says `Order T-0421 (RM 107.25)`, and its approval says `Full tax invoice for Order T-0420` (checked).
- It can be issued before the order is paid, and the order can still change or be cancelled afterwards.
- `Sent to MyInvois once a manager approves`, but the toast says `issued` at once, offline too.
- It is unclear which fields are required, and whether `Company or name` with a `Registration number` covers a person (IC or passport number).
- No field for phone, SST number, state or country; the address is one line.
- Split bills: no invoice per guest or check, though each guest pays apart.
- Approval is asked for every invoice; nothing says why.
- The title says `Full tax invoice`, the buttons `Tax invoice`.

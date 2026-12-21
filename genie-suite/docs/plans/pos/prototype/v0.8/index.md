# POS prototype v0.8: reference pages

Open this file first, then only the page you need. Each page states what the prototype draws and does, so its HTML need not be opened.

- **HTML** means `docs/plans/pos/reference/20261207 - POS Hi-Fi Prototype v0.8 (local preview).html`; numbers after it are its lines. Lines can be very long: cut them with `cut -c`.
- **Screenshots** are in `docs/plans/pos/reference/screens/`, 1280×800, one image pixel per logical pixel.
- Boxes are written `x, y, w×h`, in logical px on the 1280×800 screen. Type is `size/weight/line height`. The font is Urbanist everywhere.

How the numbers were taken: the HTML was run in headless Chromium at 1280×800 and each box's position and computed style was read, so the CSS rule that wins in the cascade is the one listed. The result was compared with the screenshots by script: boxes and fills agree, and text sits within about 1 px. Borders written 1.5 px come from the CSS rule; the screenshots show them as one full and one half-tone pixel.

## Pages

| Page | Screen ids | Covers | HTML lines | Screenshots | Written |
|---|---|---|---|---|---|
| [orders-incoming.md](orders-incoming.md) | `online` | Orders header, the Incoming / Queue / Order history switch and its badges, the Incoming table, sorting, Accept, empty, offline and training | 4619, 5390–5397, 5429–5478, 5510–5514, 5546–5551, 5568–5573; CSS 979, 1284–1301, 1980–2035, 3716–3717, 3763 | f01, f15 | yes |
| [orders-find-detail-reject.md](orders-find-detail-reject.md) | `link`, `online-detail` (and its `reject` step) | Find delivery order, the incoming order's detail, the reject step | 5446, 5480–5508, 5515–5526; CSS 1723–1740, 1780–1790, 1895–1905, 1975–1976, 2015–2029 | f02, f09, f10 | yes |
| [orders-queue.md](orders-queue.md) | `pickup` | Queue board: New, Preparing, Ready; age tags; Start, Ready, Collected, Undo | 4561, 4577, 4621, 5454, 5528–5541, 5552–5557, 8280; CSS 1152–1170, 1948–1951, 1983–1984, 2012, 2034–2035 | f03 | yes |
| [training.md](training.md) | `hub` (section `counter`), and every screen while training is on | Counter & modes (menu sync, language, offline test), starting and ending training, the banner, practice orders on each screen, drawer and day end, the lock screen | 3919, 4511, 4575, 4599–4626, 4929–4940, 5291–5299, 6737–6768, 7588; CSS 1323–1324, 1606–1609, 1748–1754, 1835–1837, 2482–2488, 3691–3698 | g14, h01, h02, h03 | yes |
| [tax-invoice.md](tax-invoice.md) | `taxinv`, `approve` (for a tax invoice) | Ways in from Checkout and the Paid card, the form, the manager approval, what is missing after sending | 4600, 4607, 7341, 7498–7501, 7531–7536, 7591, 7620–7623, 7839–7853; CSS 1726–1730, 3043–3045, 3121, 3425–3455 | e14 | yes |
| [availability-86.md](availability-86.md) | `avail86` | Item availability dialog, the button that opens it, what a sold-out item looks like on the menu | 3916–3917, 4533–4534, 4622–4625, 5625, 5682–5714, 6840–6843, 6863, 7117; CSS 1323–1324, 1606–1609, 2065–2104 | f14 | yes |

## Shared parts these screens use

| Part | What it is | HTML lines | Written |
|---|---|---|---|
| Colour and size tokens | `--accent`, `--ink*`, `--k-*`, `--t-*` | CSS 874, 1686, 1862 | no |
| Shell, top bar | Four tabs, the Orders tab's badge, status, clock, staff, Lock; 1280×62 | 5390–5407; CSS 1866–1880, 3716 | no |
| Shell, side rail layout | The same pages in an 88 px rail | 8324–8332; CSS 3683–3698 | no |
| Status banner | Offline and training line, 48 px, under the top bar | 5291–5299; CSS 1752–1754, 1834–1837, 3691–3698 (side rail) | yes, in training.md |
| Buttons | `k-btn` and its `sm`, `pri`, `tonal`, `danger`, `off` forms | CSS 949–962 (base, hover, pressed), 1556, 1803, 1857, 1944–1946 | no |
| Dialog frame | `sh()`, `shx()` (round ×), footer help text, scrim | 5281–5289; CSS 261–273, 1780–1795, 1936–1941, 1975–1976, 3817–3821 | no |
| Reason list | `reasons08()`, radio rows with the Required / Selected pill | 5344–5351; CSS 1215–1217, 1895–1910, 1926–1931 | no (measured in orders-find-detail-reject.md) |
| Manager approval | `needApproval()`, `O.approve`: an optional reason column, then the manager, six dots and the keypad | 4503, 4599–4612, 7512–7514, 7828–7853; CSS 3425–3455 | one column in tax-invoice.md; with reasons, no |
| Paid card | `paid`, the receipt choices and what each ends with | 7575–7591, 8249–8275 | no (its training tag is in training.md, its Tax invoice button in tax-invoice.md) |
| Form fields | `fld60()`, `in60()`, `k-fld`, `k-in` | 7498–7501, 7620–7623; CSS 1726–1731, 3044–3048 | yes, in tax-invoice.md |
| Touch keyboard lift | A dialog moves up or shrinks so the field stays above the keys | 8470–8568 | no (one case measured in tax-invoice.md) |
| Cash & Setup side list | `hubRail4()`, `rail4()` | 6737–6740 | yes, in training.md |
| Toast | `toast()`, dark pill at bottom centre | 4473–4478, 5227–5229; CSS 1881–1893 | no (measured in orders-incoming.md and orders-queue.md) |
| Empty state | `k-emp` | CSS 1757–1760, 1775 | no |
| Tags | `k-oh-tag` (round), `k-tag` | CSS 1297–1301, 3730–3732 | no |
| Item option lines | `strMods08()`, `modLines08()` | 5357–5371; CSS 1543–1544, 1967, 1983–1984 | no |
| Order history | `history`, `hdetail` | 5575–5680 | no |

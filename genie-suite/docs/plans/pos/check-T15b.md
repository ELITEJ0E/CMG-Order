# T15b check on the emulator, against the real backend (2026-12-17)

**Passed, with one medium and four low findings.** No change was lost after the server took it, and the app's stored menu
and the server agreed after each change compared. The medium one: a double tap under the Sold out filter also puts the next item
back on sale.

`t15b-dev.apk` (built from T15b) over `t15a-dev.apk` on emulator-5556, 1280×800 logical, its data kept; the POS server on
:8004; Keycloak up, the CDP stopped, no queue worker. Signed in as Aisyah (cashier), at the end as Faizal. "Matches" means the item's rows
in `pos.item_availability` and the menu stored on the tablet (`catalog` in `pos.sqlite`) both had what the screen showed.
Screens in [screens-T15b](./screens-T15b/).

| # | Step | Result |
|---|---|---|
| 0 | The upgrade | pass: still paired to Counter 1, the same menu |
| 1 | The pencil, from a takeaway and from a table; as a cashier | pass: opens at once, no PIN. The server records Aisyah as who changed it |
| 1 | Mark sold out | pass, matches: four switches off, the toast, the count 2 to 3 (`1-sold-out-toast.png`) |
| 1 | Done: the tile and the ticket | pass: the tile reads Sold out, a tap suggests Smoky BBQ Beef Burger, the line stays (`1-tile-sold-out-line-kept.png`) |
| 1 | Change and pay an order whose item is sold out | pass: one more, a sauce added, RM 39.64 paid (T1-0009). On a table: sent, opened again, RM 18.77 paid (T1-0010). Both completed at the server, no flag |
| 2 | Four switches on four items in under a second | pass, matches (`2-quick-switches.png`) |
| 2 | Ten taps on five items, 0.3 to 0.6 s apart, on then off, filmed | pass, matches: no switch went back |
| 2 | Two channels of one item, quickly | the second tap is lost: finding 2 |
| 3 | Each change stored at the server | pass |
| 3 | Refresh menu | pass: "Menu is up to date"; pressed straight after a change, before the new menu had come, "Menu updated (65 items, 1 change)" |
| 4 | Airplane mode with the dialog open | pass: dims, "Changing availability needs a connection.", filters still work, a tap does nothing, unlocks by itself (`4-offline.png`). It took 10 to 25 s to notice, as the app does elsewhere; a tap meanwhile is taken back with the toast |
| 5 | The network cut between a tap and its answer, 8 times | pass: the toast (`5-no-connection-toast.png`), the switch goes back. At least 7 times the server had made the change. In the 4 runs that were timed the switch was right within 8 s of airplane mode going off; in an earlier one it was still wrong after about 5 s |
| 6 | Search with the keyboard up | pass: "cafe" finds Café Latte; one row and most of a second show, the buttons stay. See findings 3 and 4 |
| 7 | The category list | pass: all 12 fit |
| 7 | Labels for a screen reader | pass, read from Android's accessibility tree: "Classic Burger Combo on Kiosk", on or off. TalkBack itself wasn't run |
| 9 | Filters | pass: the three work together, and stay after Done, a tap outside and a change of staff |
| 9 | The app killed right after a tap, then restarted | pass, matches: the last tap too |
| 9 | Malay and Chinese | one column head cut in each: finding 5 |
| 9 | The app's log | pass: no error from Flutter or the app's process, no crash; no error or warning in the server's log |

## Findings (all in the app)

1. **With the Sold out filter on, a double tap on Mark available puts two items back on sale** (medium, wrong behaviour).
   The item leaves the list at once, the next one moves up under the finger and takes the second tap. Only the second
   item's toast stays, so nothing says the first changed with it, or that the second wasn't meant.
   *Steps:* Crispy Chicken and Spicy Crunch off on one channel each, Sold out on, double tap Mark available on Crispy
   Chicken (taps about 0.2 s apart): both are on at the server, on all four channels (`2-double-tap-two-items.png`, taken
   after). Leaving the list at once is as the map and the prototype have it. *Likely file:*
   `features/availability/domain/item_availability.dart`: `_change` ignores a second tap only for the same item.
2. **A second switch on the same item is ignored for about half a second, and nothing shows it** (low, as the map's call 3).
   POS then Kiosk on one item: lost with the taps 0.1 and 0.4 s apart, taken at 0.8 s. This was against a server on the same machine;
   a slower network makes it longer. The switch just doesn't move. *Likely file:* the same `_change`, `state.saving.containsKey`.
3. **The toast is behind the keyboard** (low). With a search typed and the keyboard up, Mark sold out works but its toast
   is covered (`6-toast-under-keyboard.png`). A failure's toast sits in the same place, so a change taken back would go
   unexplained; that case wasn't tried. *Likely file:* `core/widgets/toasts.dart`, placed from the bottom of the screen.
4. **"Clear search" is cut off with the keyboard up** (low): only its top edge shows under "No items match “cafe”"
   (`6-clear-search-cut.png`). *Likely file:* `features/availability/ui/availability_dialog.dart`, `_Empty`.
5. **A column head is cut in Malay and in Chinese** (low): "Aplikasi Mudah Al…" (`9-malay-head-cut.png`) and "自助点…" for
   自助点餐机 (`9-chinese-head-cut.png`). *Likely file:* `features/availability/ui/availability_table.dart`, `_Columns.of`:
   the width adds the two paddings but not the 1 px line each head draws beside its text, so a head that sets its column's
   width is 1 px short (read in the code, not tried).

## Not tried

- **Two tills** (point 3): a second pairing would revoke this one. So a change made elsewhere, by a pull or by Refresh
  menu, was not seen arriving; Refresh menu was seen only with this till's own change.
- **Training** (point 8): Training mode is still "Not available yet" in Counter & modes, so it can't be turned on.
- An options sheet open while its item is sold out elsewhere (`item_unavailable`); an item deleted (404), 422, 429, 5xx;
  a slow answer with the till still online; TalkBack.

## Left behind

**Availability:** as before the check: Seafood Marinara off on all four, Vanilla Milkshake off on Kiosk, everything else
on, and the menu has its earlier version again (`fb881f12…`). `item_availability` has 9 more items with rows, all
"available": BUR-001 to 005, COM-001, COM-002, APP-001, SID-001.

**`genie_pos`**, Thu 17 Dec, Counter 1:

| Order | What |
|---|---|
| T1-0009 | takeaway RM 39.64, paid by e-wallet (TB15001) |
| T1-0010 | table T1, RM 18.77, paid by e-wallet (TB15002) |
| T1-0011 | table T2, RM 146.22, cancelled |
| T1-0012 | table T3, RM 18.77, cancelled |

T1-0009 and T1-0010 are still under New in the Queue ("In kitchen queue" 2). No open order, the tablet's outbox is empty.
The CDP is stopped, so these sales' events may be waiting in the POS's outbox for its next worker (not looked at).

**Running:** emulator-5556 (network on, app stopped, English, `t15b-dev.apk`), the POS server, Keycloak.

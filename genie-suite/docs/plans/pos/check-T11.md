# T11 check on the emulator, against the real backend and CDP (2026-12-17)

**Passed, with four low findings and one about leftover data in the tablet's store file.** No wrong customer, lost sale or
lost member in any case tried.

The dev app (`app.genie.pos.terminal.dev`) on the headless `pos_tablet_headless` (emulator-5556, 1280×800 logical), first
`t11-dev.apk` (the upgrade), then `t15a-dev.apk` over it. The POS server on :8004 and the CDP on :8002, each with a queue
worker, no scheduler; Keycloak on :8180. `genie_pos` and `genie_cdp_customer` read with SELECT only. Screens in
[screens-T11](./screens-T11/). The Queue, checked in the same run: [check-T15a.md](./check-T15a.md).

## The upgrade (first session)

| Step | Result |
|---|---|
| The old version before the upgrade | Counter 1, Mid Valley Megamall, "Wednesday is still open"; the ticket has a placeholder "Add member" row (`1-before-ticket.png`) |
| `adb install -r` over it, first launch | pass: same lock screen, still paired (`1-upgraded-lock.png`) |
| The store | pass: schema 6 to 7, `integrity_check` ok, the 11 tables keep their rows and values. `devices.members` is new, and 0 |
| No member row before the server has answered | pass (`1-upgraded-no-member-row.png`) |
| Force-stop and launch again | pass |
| The row appears once `GET /device` has answered | pass: `devices.members` is 1, the row is there (`2-member-row.png`) |
| The upgrade with an open order or unsent commands in the store | **not tried**: it needs the old APK on a fresh install |

## Members

| # | Step | Result |
|---|---|---|
| 2 | 4 digits; a landline (3 1234 5678) | pass: "Enter the full mobile number"; "That isn't a Malaysian mobile number" |
| 2 | Find an unregistered number, sign up with WhatsApp unticked | pass: one customer, `join_source` pos. Consents: SMS and email yes, WhatsApp no, source `pos`, with the outlet and Faizal's staff ID (`2-not-found.png`, `2-linked-row.png`) |
| 2 | Sign up a number that became a member while the step was open | pass: "Already a member, now linked", one customer. Their name and consents stay as they were, as ADR-023 wants (`3-already-a-member.png`) |
| 2 | Find again after a sale | pass: name, Bronze, 28 points (`2-found-28-points.png`) |
| 3 | Pay a takeaway with the member | pass: the CDP has the sale for that customer, 28 points for RM 28.51 |
| 4 | CDP stopped: save a number, pay, start the CDP | pass: "Can't look up members now"; the customer is made once, with the sale and the consents given (`3-cant-look-up.png`) |
| 4 | The CDP paused during a sign-up, so it makes the customer after the till gave up | pass: the till saves the number, the sale goes to the same one customer |
| 5 | Network off during a sign-up | pass: what was typed and ticked stays, "Save to order" (`4-offline-during-signup.png`). Sold offline, then online: one customer, one sale |
| 5 | Offline, a saved number that is already a member, the app restarted before paying | pass: the number survives, the sale goes to that customer, no second one, consents unchanged |
| 6 | The keyboard over the sign-up step | partly: Email and the footer stay above it. Suggestions do show (finding 2), and the address error is cut (finding 3) |
| 6 | × during a search; Android's back with the dialog open | pass: closes at once, the late answer changes nothing |
| 7 | A draft's member sent with the first item (takeaway and table) | pass: `OrderOpened`, `LinesAdded`, `MemberLinked` in one batch |
| 7 | Move T7 to T8; change; remove; Undo; hold and resume | pass, each matching the server |
| 7 | Restart with a member on the order | pass: "Member linked, Change", as planned |
| 7 | Search and link over a saved number | pass: the POS drops the stored number |
| 7 | The Discounts & vouchers sheet's head and Switch | pass (`3-benefits-sheet.png`) |
| 7 | A whole refund of a member's sale | pass: the CDP takes the points back |
| 8 | Privacy: logs | pass: no phone, name or email in the app's logcat, the POS's or the CDP's laravel.log, or the workers' output. The POS also blanks the stored command and keeps a waiting number encrypted |
| 8 | Privacy: the tablet | the outbox table is empty and no table holds any of it, but see finding 1 |
| 10 | Malay and Chinese | pass: nothing cut in the dialog or the step (`5-signup-malay.png`, `5-signup-chinese.png`). Checkout's header is cut in Malay too (finding 4) |

## Findings (all in the app)

1. **A saved number can stay readable in the store file after it was sent** (low to medium, privacy). The row is deleted
   from `outbox`, but its bytes stay in a free page of `app_flutter/pos.sqlite`: `"phone":"+60170001113"` was still there
   after the sale was delivered, and after a restart. A name and email would stay the same way. SQLite wipes deleted rows
   only with `PRAGMA secure_delete = ON`; `app_database.dart` sets only `foreign_keys`. The file is private to the app.
   *Steps:* offline, save a number on an order with an item, force-stop, open, pay offline, go online, then
   `strings pos.sqlite`. One of the five numbers saved in this check stayed (the one with the restart).
2. **The keyboard offers suggestions for First name and Email** (low): Gboard suggests from the first letters typed, e.g.
   "Amina", "Amish" (`2-suggestions-while-typing.png`). It is in incognito mode, so it learns nothing, and it didn't change
   what was typed. The fields ask for none, but the request reaches Android as `inputType` 0x800f1 and 0x800b1: Flutter
   joins "visible password" to the name and email kinds, which Gboard doesn't read as either. Probably fixed by the plain
   text kind in `PosTextField.personal`; not tried.
3. **A bad email address is poorly explained** (low). With the keyboard up, "Enter a full email address" is cut in half by
   the footer (`2-error-cut-and-suggestions.png`). With the keyboard closed by Android's back, the field keeps the focus,
   so the button is grey and nothing says why (`2-bad-address-keyboard-closed.png`).
4. **Checkout's header cuts the member** (low): "Takeaway, Test Aminah (Bron…" with an 11-letter name
   (`3-checkout-name-cut.png`); in Malay "Bawa pulang, Nombor disimp…".

Worth a thought, not defects against the map:
- Android's back on the sign-up step closes the whole dialog, and what was typed is gone. "Back" in the step keeps it.
- The till and the CDP both take an 017 number with a digit too many (`^1\d{8,9}$`); only 011 numbers are that long. One
  slip of a finger makes a second customer.
- Takeaway is "Bungkus" on the Malay tab and ticket, "Bawa pulang" at Checkout and on the Paid card.

## Not tried

- The same order on two tablets; a Tenant without the CDP; 429; a merge; split bills with a member.
- The sweep that retries a waiting sale runs each minute from the scheduler. None ran, so `pos:cdp-outbox` was run by hand.

## Left behind

**`genie_cdp`**, customers of Tenant 3, made through the app:

| Phone | Name | Points |
|---|---|---|
| +60 17 000 1111 | Test Aminah, test.aminah@example.com | 28 |
| +60 17 000 1112 | Test Badrul | 45 |
| +60 17 000 1113 | Test Chitra, test.chitra@example.com | 62 |
| +60 17 000 1114 | Test Devi | 28 |
| +60 17 0001 1111 1 (stored 601700011111) | none | none |

The last was this check's own slip (taps out of step), not planned: one digit too long for a real 017 number.

**Also in `genie_cdp`, not planned:** 13 events from Tuesday's and Wednesday's test sales had been waiting in the POS's
outbox, as the CDP had never been up. The first run of the worker sent them with this check's sale. They are 11 walk-in
orders dated 15 and 16 December (two of them refunded), with no customer. This check's own sales are 6 more.

**`genie_pos`**, Thu 17 Dec, all on Counter 1:

| Order | What |
|---|---|
| T1-0001 | takeaway RM 28.51, paid, Test Aminah |
| T1-0002 | takeaway RM 45.69, paid, saved number (Test Badrul) |
| T1-0003 | takeaway RM 34.24, paid offline, saved number (Test Chitra) |
| T1-0004 | table T7, moved to T8, voided |
| T1-0005 | takeaway RM 45.69, held, paid, refunded whole, Test Badrul |
| T1-0006 | takeaway RM 28.51, paid, saved number (Test Devi) |
| T1-0007 | takeaway RM 28.51, paid offline, saved number (Test Chitra) |
| T1-0008 | takeaway, cancelled, Test Aminah |

Wed 16 Dec is closed (Faizal, reason "Other", Z-20261216-01); Thu 17 Dec is open. No open or held order, no saved number
waiting, every CDP event delivered.

**Running:** emulator-5556 (network on, app stopped, English), the POS server (pid 8832), Keycloak. Stopped: the CDP server
and both queue workers. Scripts in `/private/tmp/claude-502/s/692773174652/scratchpad` (cleared on a reboot): `a.sh`
(adb helpers), `ui.py` (reads the screen as text), `q.php` and `qc.php` (read-only queries on the two databases).

## The fixes tried again (17 December 2026)

**All five fixes work where they could be reached, with no new finding.** Not reachable with the CDP stopped: the "New
member" form of the step, and Checkout with a named member and a tier.

`fix-t11-dev.apk` over the app on emulator-5556, its data kept (still paired to Counter 1), signed in as Faizal. The POS
server on :8004, the CDP stopped, no queue worker. What to try:
[notes-T11.md](./notes-T11.md), "The emulator check's fixes".

| # | Step | Result |
|---|---|---|
| 1 | +60 17 000 1115 saved offline with a name and an email, on an order with an item; force-stopped, opened, paid offline, then online until the outbox was empty. Three orders | pass, 3 of 3: number, name and email are in `pos.sqlite` while waiting, and in no file once sent. Searched: every file in the app's data folder but `flutter_assets` and `code_cache`. The same after the last restart, with the app stopped; after the second order the one free page was all zeros |
| 1 | A `-wal` or `-journal` file | pass: none, each time it was listed |
| 2 | How far the step is reached | partly: offline, and online with the CDP stopped, the lookup says "Can't look up members now", and "Save number" opens the same step with other words. "New member" needs a "not found" answer: **not reachable** |
| 2 | A bad address with the keyboard up | pass: "Enter a full email address" is whole, beside the label, in English, Malay and Chinese. It shows once the Email field is left; while typing in it only the button is grey (`6-bad-address-keyboard-up.png`) |
| 2 | The keyboard closed by Android's back, from the Email field | pass: the message shows, whole (`6-bad-address-keyboard-closed.png`). English only |
| 3 | Checkout with a saved number | pass: Malay whole on two lines (`6-checkout-malay.png`), Chinese on one (`6-checkout-chinese.png`); also on a split bill in both |
| 3 | A named member with a tier | **not reachable**: the app keeps names in memory only, so it forgot Test Aminah on restart, and finding her again needs the CDP |
| 4 | Android's back on the step | pass: the keyboard, then the keypad, then the dialog closes. On the way back into the step the name, address and an unticked WhatsApp were still there |
| 5 | 017 and ten digits | pass: "That isn't a Malaysian mobile number", in Chinese too |
| 5 | 011 and ten digits | pass: taken, as far as the lookup ("Can't look up members now"). With nine: "Enter the full mobile number" |

The app's log has no phone, name, email, error or crash.

**For when the CDP runs again:** "New member" with a bad address and Android's back; Checkout with a named member and a
tier in the three languages; a real answer for an 011 number.

### Left behind

`genie_pos`, Thu 17 Dec, Counter 1, all takeaway, completed, with the saved number +60 17 000 1115:

| Order | What |
|---|---|
| T1-0013 | RM 14.73, cash RM 14.75 ("Recheckone"). Flagged `cash_without_drawer`: no drawer was open, this check's own doing |
| T1-0014 | RM 11.34, offline card ("Rechecktwo") |
| T1-0015 | RM 7.95, offline card ("Recheckthree") |

- **Waiting at the POS server, as expected:** the three saved numbers (encrypted, in `pos.member_captures`) and five CDP
  events: these three sales and two that were already waiting. The next CDP with a worker gets them, and makes one
  customer for +60 17 000 1115.
- The Queue counts 5 in the kitchen. No open order, the tablet's outbox is empty. Nothing was written to `genie_cdp`.
- **Running:** emulator-5556 (network on, app stopped, English, `fix-t11-dev.apk`), the POS server (pid 8904).

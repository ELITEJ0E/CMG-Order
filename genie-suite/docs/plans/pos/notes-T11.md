# Notes: T11 (members)

*Map: [slice-T11.md](./slice-T11.md). After a compaction, read this and the map before any code.*

## Progress

- [x] `pos_rules`: `MemberCommand` (sealed), `OrderReducer._member`, `OrderStatus.isSold`; `members.json` runs
- [x] Store: `Devices.members`, schema 7; `pair`, `refresh`, `loadReducerContext`
- [x] `members/domain`, `members/data`, `TicketController.setMember` / `removeMember`, `UndoRemoveMember`
- [x] Strings, dialog, sign-up step, ticket row, Checkout, sheet
- [x] Tests (`test/features/members/`, drift v6 to v7, `device_repository_test`)
- [x] Goldens (`test/goldens/t11_golden_test.dart`) and the comparison with the references

## Decisions and departures from the map

- **A draft's member at a table ends when the table gets an order** (another till opened it first). The note's life would carry it to the next party's draft there, and earn their points for someone else. On the takeaway ticket it lives as the note does.
- **A draft's member also goes on unpairing and when the business date changes** (call 20's reason for `knownMembers`).
- **A draft's member is left out of the opening batch once `Devices.members` is false**: the refusal would lose the item with it.
- **Undo of a member taken off a draft** names the ID the draft's order will take (`_draftId`), so it still works once the first item is on.
- **The takeaway draft's member lives as its note does**: it stays when a held order is resumed over an empty draft, and is sent with the next first item.
- **The sheet always comes back after Find member**, also when it was cancelled (the map says as for an approval, which ends both when cancelled).
- **Find member stays enabled with no digits**; a tap says "Enter the full mobile number". The dialog is not closed by a tap beside it: what was typed would go.
- **A linked member this tablet has no name for** reads "Member linked" on the ticket, Checkout and the sheet, "Member" in the dialog.
- **The form (name, email, consent) is kept on Back, and cleared when the number changes**: another number is another customer.
- **A 422 on neither the phone nor the email** (say `staff_id`) is treated as can't look up, so the number can be saved.
- **Keys beyond §5**: `memberBack`, and the joining ones (`memberNameTier`, `memberNumberPoints`, `memberCheckout`).
- **`PosTextField.personal`** (no suggestions, no keyboard learning) for the name and the email (call 20).
- **`CheckoutScope.toast` takes an action**, for Undo over Checkout's console.
- **The keypad's small flat key** ("Clear") has 4 px at each side, not 14: "Kosongkan" was cut on every dialog's 99 px key, the approvals' too. No golden changed.
- **`member_not_linked` from the server** is only logged, as the engine does for every refusal it can't resolve: the order ends with no member either way.

## Not built

- What §1 leaves out (QR, vouchers, staff card, eligibility, points earned). The four questions of §8 are built as their defaults (a).
- Every other row of §2, §5 and §6 is built.

## Visible differences from the references

Each edge measured in d02, d03 and b27's head is within 2 px, with these left on purpose:
- d01, d02: no scan card, so the status slot is 112 higher; another subtitle; no demo links; the number typed is another.
- d03: no "5 vouchers".
- b27: no "(= RM 24.80)", no Vouchers & Points tab or counts, drawn over Checkout.

The three goldens of T10 still fail (`t10c_six_guests_paying`, `t10d_four_checks`, `t10d_share_dialog`); no committed golden was remade.

## Tests and checks (17 December 2026)

- `pos_rules`: 2803 pass. App: 1479 pass, 3 fail (the goldens above). Both analyze clean.
- Output of the final runs: `/private/tmp/claude-502/s/692773174652/scratchpad/t11-final.txt` (cleared on a reboot). The comparison script, `cmp.py`, is beside it: the box of a colour in a region, reference against golden.
- Helpers: `test/helpers/fake_members.dart` (`FakeMembers`, the B11 routes; `asServer` for a screen test), `test/helpers/member_screen.dart` (`pumpMemberOrder`, `searchMember`, `linkMember`).

## For the emulator check

- The Android keyboard over the sign-up step: the Email field and the footer stay above it, and it offers no suggestions.
- A real CDP: found, not found, signed up (201) and signed up again (200), then its points on the row.
- Wi-Fi off: save a number, pay, Wi-Fi on; the CDP gets the member. Off during a sign-up: the step keeps what was typed and offers Save to order.
- Find member over a slow connection, closed mid-search.
- An installed schema 6 store upgraded: the row appears once `GET /device` has answered.
- The same order on two tablets: link on one, change on the other.

## For later slices

- T12, T13: `order.member` has the ID only; the name is in `knownMembersProvider`, and only on the tablet that searched.
- T16: practice orders take no member; the row and Find member toast `trainingEndFirst`.
- Question 2 (b): `showFindMember` takes an order ID, but `TicketController.setMember` needs the order open (`_openOrder`); a paid order needs a way round that.
- Once the CDP serves vouchers: the Vouchers & Points tab goes in `_SheetTab`.

## For the code index

- `lib/features/members/`: the order's member. `ui/find_member_flow.dart` `showFindMember` (the one way in), `domain/member_finder.dart` (the dialog's state), `domain/known_members.dart` (names and points in memory, `membersOnProvider`), `data/members_repository.dart` (B11's routes).
- `lib/core/widgets/pos_tick.dart`: the 20 px tick box.

## The emulator check's fixes (17 December 2026)

*From [check-T11.md](./check-T11.md), findings 1, 3 and 4 and two of its "worth a thought".*

1. **The store file keeps no deleted text.** `PRAGMA secure_delete = ON` beside `foreign_keys` (`app_database.dart`; the schema version is unchanged).
   - *The write-ahead log:* there is none. Neither the app nor drift sets a journal mode, so SQLite uses its default, a rollback journal deleted at each commit; nothing had to be closed. In a log, the text would stay readable while the app is open (tried), so keep the default: a comment says so, and the test fails if the mode changes.
   - *Test:* `outbox_store_test`, a file store with 60 saved numbers: sent or refused after a restart, then the bytes of every file beside the store searched while open, closed and opened again.
   - *Limit:* the pragma is set after a migration has run. A later migration that rebuilds the outbox table must set it first.
2. **A bad email address is explained.** The message stands at the right of the label "Email", above the field (`member_sign_up.dart`). Closing the keyboard now leaves the Email field, so the message shows beside the grey button. *Tests:* `find_member_test`, in each language with a 377 px keyboard, and the keyboard closed.
3. **Checkout's header** (`NameInText` in `member_parts.dart`, used by `checkout_bill.dart`) takes a second line when it must, and then cuts the name, never the tier. "Takeaway, Test Aminah (Bronze)" and "Bawa pulang, Nombor disimpan" are whole on two lines. *Tests:* `find_member_test`, each language: an 11- and a 100-letter name, a long tier, no name, a saved number.
4. **Android's back on the sign-up step** is the step's Back (`PopScope` in `find_member_dialog.dart`), and waits for a sign-up in flight as Back does. The × still closes the dialog from either step: `DialogCloseButton` takes an `onPressed` for it. *Tests:* `find_member_test`, "Android's back".
5. **Phone numbers** (`my_phone.dart`): 11 and 15 numbers have exactly ten digits, every other prefix exactly nine. This replaces the pattern in the map's call 6. A nine-digit 011 number, taken before, now reads "Enter the full mobile number". The keypad still takes a tenth digit of any number, so that a slip is refused ("That isn't a Malaysian mobile number"); stopping at nine would silently keep a wrong number. No other copy of the rule in the app. *Test:* `my_phone_test`.

**Checks:** analyze clean; the app's suite without goldens 1418 pass. Each test was seen to fail with its fix taken out. Goldens: 14 fail, the same 14 with and without these fixes (T8's Order history, T9c's lock screen, T10's three), so none is newly out of date.

**Left open:** the server and the CDP still take `^1\d{8,9}$`. With the keyboard up, the sign-up's "Can't look up members now" notice, under the Email field, can be below the fold; the button does change to "Save to order".

**For the next emulator check:**
- Save a number offline, force-stop, open, pay, go online, then search `pos.sqlite` for it; list the folder for a `-wal` or `-journal` file.
- A bad address with the keyboard up, then closed by Android's back: the message both times. Typing on after tapping the field again.
- Android's back on the step: first the keyboard, then the keypad, then the dialog; the form still there in between.
- Checkout with "Test Aminah (Bronze)" and a saved number, in Malay and Chinese (the tests have no Chinese font), and on a split bill.
- 017 and ten digits: refused. A real 011 number: found.

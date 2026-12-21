# Slice T11: members

*The map for T11's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`. Read also [pixel-rules.md](./pixel-rules.md), [notes-B11.md](./notes-B11.md) ("What the Dart side must follow") and "Members" in the sync contract's README. Don't open the prototype's HTML. Line numbers: 6ad41f93. Notes: `notes-T11.md`.*

## 1. Goal

On a takeaway or a table's order, before or at Checkout, a cashier can:
- find a customer by mobile number and link them, or sign them up with the privacy notice and consent;
- change or remove the member;
- with the CDP out of reach, save the number and consent, for the CDP to resolve once the order is paid.

**Left out, because no endpoint gives it** (plan C3):

| In the references | Missing |
|---|---|
| Scan member QR (d01, d02) | lookup is by phone only |
| "5 vouchers", "(= RM 24.80)", Vouchers & Points tab (b27) | no vouchers, rewards or points value |
| Staff card, allowance, Staff meal (d04) | no staff flag or allowance |
| "Eligible" tags, the Discounts badge | no eligibility |
| Points earned (Paid card), the email filled in (Email receipt) | neither is returned |

Also not here: printing (T12), the customer screen (T13), practice orders (T16), linking after payment (question 2).

## 2. Calls

1. **One dialog, `showFindMember`**, finds, signs up, saves a number, changes and removes. It opens from the ticket's member row, linked or not, and the Discounts & vouchers sheet's button. The prototype opens the benefits sheet from a linked row and has no Remove (question 3).
2. **A found member is shown**, then linked (prototype).
3. **Where the member shows:** the ticket's row, Checkout's bill header ("Takeaway, Farah Z. (Gold)") and the sheet's head.
4. **The row reads `order.member`, plus a name held in memory** (`knownMembersProvider`, `member_id` to `MemberProfile`):

   | `order.member` | Row |
   |---|---|
   | null | as today |
   | linked, profile known | name · tier · points |
   | linked, unknown (another till's, or after a restart) | Member linked · Change |
   | `captured` | Number saved · Added once paid · Change |

   The CDP has no lookup by ID, so a name stays unknown until the number is searched again. A null `first_name` reads "Member".
5. **Points** are `points_available` with `points_name`, shown only if the programme is `active` and `pos` is in `earn.channels`. Fetch it with the first search and again once an hour old; memory only, no ETag. If it fails, show no points.
6. **Phone.** The state holds local digits: no +60, no leading 0, at most 10. Shown "12 345 6789", or four in the middle for 10 digits or an 11-number ("11 2345 6789"). Sent as `+60…`. Find needs 9 digits. One not matching `^1\d{8,9}$` is refused on the tablet, also offline: the CDP would silently make the order a walk-in.
7. **Searching** disables the keypad and main button ("Finding…"). Cancel and × close at once and drop the call.
8. **Answers:**

   | Answer | The dialog |
   |---|---|
   | 200 | the member's card |
   | 404 `member_not_found` | not found |
   | 422 | not a Malaysian mobile |
   | 429 | too many searches |
   | none, 5xx, unreadable, or already offline (don't call) | can't look up |
   | 409 `training_mode` | close, toast `trainingEndFirst` |
   | 403 `cdp_not_entitled` | `deviceRepository.refresh()`, close, toast |

9. **Sign-up is a second step in the same card.** The prototype signs up the number alone; ADR-023 requires the notice under the phone and an answer per channel. SMS, WhatsApp and Email start ticked; email consent stands without an address. Name and email are optional; a bad address holds the button (`ReceiptRequested.isEmail`).
10. **Its `Idempotency-Key`** is made at the first send and kept for retries of the same body; a changed body gets a new one. On 409 `request_in_progress`, retry after 1 s, at most 3 times. A 422 shows on the email or, for the phone, back at the keypad. 201 and 200 both link. With no answer the step stays filled in and its button becomes "Save to order" (a capture): same number, so nobody is created twice.
11. **Don't use the generated `terminalMembersStore`**: it fails on 201 (a new member) and takes no key. `MembersRepository` posts `/members` on `terminalDioProvider` inside `apiCall`, accepts 200 and 201, and reads `TerminalMembersStoreResponse200`.
12. **A capture is not looked up later.** Once the CDP is back, searching and linking replaces it.
13. **A draft ticket** keeps the choice beside `_draftNote`, with the same life, and sends it last in the batch that opens the order.
14. **`TicketController.setMember(choice, {orderId})` and `removeMember({orderId})`** go through the ticket's queue; Checkout passes its order's ID, as `applyDiscount` does. No approval. Linking the same member again sends nothing.
15. **Remove** toasts with Undo, which links the same ID again if the order still has no member. A capture has no Undo: its number is gone.
16. **The order's states.** The bill doesn't change, so the split and discounts stay.
    - *Held*: stays; changed after resuming.
    - *Split, part paid*: one member per order, never per payer; changing it is allowed with money held.
    - *Moved*: goes along. *Merged*: the target's member, else the source's (already in the reducer), with no warning, as the prototype.
    - *Completed*: off the ticket, so no control.
17. **Another till changes the link:** the row follows the record; the last command wins. `member_not_linked` on Remove counts as done.
18. **A Tenant without the CDP** (`members` false): no row, no name at Checkout, and the sheet's head is its title with ×, without `discountMemberHelp`.
19. **Training:** the row and Find member toast `trainingEndFirst`; no dialog, no call.
20. **Privacy.**
    - *Memory only:* name, tier, points, typed digits, a draft's choice. `knownMembers` empties on unpairing and when the business date changes.
    - *Stored:* `member_id` or `captured` on the order. A capture's phone, name and email sit in the outbox until the server answers, then `OutboxStore` strips them (built).
    - *Never* in logs (a failure's code and request ID only), `toString`, routes or preferences.

## 3. Files

**`packages/pos_rules`:** `order_reducer.dart` gets a `_member` branch copying PHP's `OrderReducer::member` (561), with `members_not_offered` before `order_not_found`; `commands.dart` drops the three `deferredTo`; `test/sync/support/sync_cases.dart` runs `members`.

**New, `lib/features/members/`**
- `domain/`: `member_profile.dart` (and `MemberChoice`, sealed: `LinkMember`, `CaptureMember`), `my_phone.dart`, `known_members.dart` (and `membersOnProvider`, the programme), `member_finder.dart` (the dialog's state).
- `data/members_repository.dart`: `lookup`, `signUp`, `programme`, with a sealed result.
- `ui/`: `find_member_dialog.dart`, `member_sign_up.dart`, `member_row.dart` (from `ticket_panel.dart` 277), `member_words.dart`.

**Changed**
- `tables.dart`: `Devices.members`, default false; `schemaVersion` 7 with its step and schema file. `device_repository.dart` (`pair`, `refresh`); `local_context.dart` 40 (`membersOffered`).
- `ticket_controller.dart`, `ticket.dart` (a draft's member too), `ticket_panel.dart`, `checkout_bill.dart` (217).
- `discounts_sheet.dart`: the strip (405), and `showDiscountsSheet` (33), which closes for Find member and reopens after, as for an approval.
- `core/widgets/pos_tick.dart`: the 20 px tick box out of `check_items.dart`, drawn the same.
- Tests: `testDevice` with `members: true`, so existing goldens keep the row; `FakeSyncServer.membersOffered = true` in its device answer (463) and context (663).

## 4. Screens (1280×800, px in the reference)

### d01, d02: the dialog
Use `ApprovalCard`, `ApprovalFooter` and `KeypadGrid` (`KeypadCard` takes only money). The card keeps its size in every state.

| Piece | Where | Look |
|---|---|---|
| Card | x 260–1019, y 161–638 | 760 wide, radius 20 |
| Left | to x 659, padding 24, gaps 16 | white |
| Title | caps y 190–211 | 28/800 on 1.15 |
| Subtitle | y 227–239 | 16/600 #334155 |
| Status slot | 352×72; d02's y 381–452 becomes y 269–340 (no scan card) | radius 12, padding 0 16, gap 12 |
| Right | from x 661, padding 24 | #F6F8FC, left edge #E2E7F2 |
| "Mobile number" | x 686, y 192–203 | 14/700 #334155 |
| × | x 964–1003, y 178–217 | 40 circle |
| Number box | x 685–995, y 234–285 | radius 12, 1.5 px #D5DCEB, white |
| +60 | x 703–733, divider x 746 | 18/800 #334155; #E2E7F2 |
| Digits | from x 760 | 28/800 tabular, +0.02 em; placeholder 28/700 #A3AEC2 |
| Keys | x 685, 791, 897, 99 wide; y 301, 361, 421, 481 | 52 tall, 3 px lip; last row Clear, 0, backspace |
| Footer | line y 558 #EAEEF5, buttons y 575–622 | |
| Cancel / main | x 629–735 / 748–995 | tonal #ECEFF6 / primary keycap, 248 at least |

Status slot: bold line 16/700 on 1.25, second line 14/600 on 1.35; empty, it keeps its space.
- *error*: #FEF2F2, danger text, alert icon 20; the number box's edge goes red.
- *not found, can't look up*: #FEF3C7, #92400E, info icon 20 at x 301, text from x 333.
- *found*: white, 1 px #D5DCEB; 40 circle #E5EAF3 with initials 14/700; name, then "+60 12 318 4417, 2,480 pts" #334155; tier tag at the right (#EEF1F6, #334155, 14/700, padding 4×12).

A key press clears it. Opened on an order with a member, the slot shows them ("Linked to this order" for the number; a user icon if unknown or captured) and the footer's left has "Remove member" in danger text.

Main button: Find member (typing, error); Link member (found); Create and link member (not found) and Save number (can't look up), which open the step. "Try again" takes Cancel's place when it can't look up.

### Sign-up and save step (no reference)
Same card. Left: title, subtitle, First name, Email (label 14/700, 8 under it `PosTextField(large: true)`, 16 between). Right: label and ×, the number box (a tap returns to the keypad), the notice 14/600 #4B5565, three 48-tall rows with the tick box and 16/700 labels, scrolling if a translation is longer. Footer: Back, main button. The field in use stays above the keyboard (`KeyboardLift`).

### d03: the ticket's row (d04 is not built)
Today's box. Icon x 867–878; name from x 889, 16/700 ink, underline #CBD5E1 at y 171; 8 px; tier 14/600 #4B5565; points end at x 1226, 14/700 #261FA8; chevron x 1236–1241. The name shortens first, then the tier; points take at most half the row.

### b27: the sheet's head only
Head x 320–959, y 25–100, #F6F8FC, line #E2E7F2. Circle x 345–384, y 43–82. Name from x 397, 18/700. Tier tag x 473–522, y 39–66. Points 14/600 #4B5565, y 70–83. Switch x 808–881, y 43–82, #ECEFF6; × x 895–934. Tabs stay Discounts and Partner; with a member the footer's help is empty.

**Expected differences:** no scan card, demo links, vouchers or RM value; b27's head is drawn over Checkout.

## 5. Strings (keys `member…`; ms and zh marked `x-review`)

- **Find:** Find member · Enter the customer's mobile number · Mobile number · Finding… · Link member · Create and link member · Remove member · Switch · Try again · Save number
- **Status:** Enter the full mobile number · That isn't a Malaysian mobile number · No member found / Create one to earn points · Can't look up members now / Save the number to link it later · Too many searches. Wait a moment. · Linked to this order
- **Step:** New member / Name and email are optional · Save number / The member is added once the order is paid · Save to order · First name · Email · Enter a full email address · SMS · WhatsApp
- **Notice:** We use this number for offers and news. The customer can opt out at any time.
- **Row, Checkout:** Member · Member linked · Number saved · Added once paid · Change · {points} {name} · {order}, {name} ({tier})
- **Toasts:** {name} added ({tier}) · {name} added · Already a member, now linked (sign-up's 200) · Number saved on the order · Member removed · Members aren't available here

## 6. Tests

**`pos_rules`:** `members_test.dart` runs all 20 cases of `members.json`, none skipped. Drop `member_commands_test.dart`'s `deferredTo` checks.

**App** (`test/features/members/`):
- `my_phone_test`: prefixes, grouping, an 11th digit, a landline.
- `members_repository_test` (`ApiHarness`): call 8's rows; 201 and 200; the key kept and renewed; no phone in a failure's text.
- `find_member_test` (screen): found; signed up with a channel unticked; bad email; offline and 503; a sign-up unanswered, then saved; closed mid-search; changed; removed and undone; training; 403.
- `member_order_test` (`Till`, `FakeSyncServer`): a draft's member sent with the first item, both tickets; held; split and part paid; moved; merged both ways; another till's link; a restart; a capture's payload stripped once answered or refused; `members` false.
- In each language: a 100-letter name, none, no tier, a 20-letter points name, 0, 1, −20 and 1,234,567 points.
- `test/drift`: v6 to v7.

**New goldens** (`t11_golden_test.dart`): `d01_find_member`, `d02_member_not_found`, `d03_member_linked` ("Farah Z.", Gold, 2480, "pts"); `t11_` `member_found`, `sign_up`, `unavailable`, `on_order`, `number_saved`, `checkout_member`, `sheet_member` (b27). No existing golden may change. Three of T10's already fail and stay so: `t10c_six_guests_paying`, `t10d_four_checks`, `t10d_share_dialog` (notes-T10.md).

**Checks:** as slice-T10.md.

## 7. Parts

One. If it overruns, finish the ticket end to end first, then Checkout.

## 8. Questions for the user

**1. The privacy notice.** Its wording belongs to product and legal (ADR-023).
(a) the draft above; (b) their text. Recommended: (b) before a real outlet. **Default: (a)**, one string.

**2. Adding a member after paying.** The backend allows it until the day closes; the prototype lacks it.
(a) not now; (b) "Add member" in the order's details in Order history, that day only. Recommended: (b) as a follow-up. **Default: (a).**

**3. Tapping a linked member.**
(a) Find member, to change or remove; (b) the benefits sheet, as the prototype, with only Discounts and Partner. Recommended: (a) until the CDP serves vouchers. **Default: (a).**

**4. The words "Points and vouchers"** (empty row, sheet): the till can use neither yet.
(a) keep them; (b) "Earn points", remaking the ticket goldens and e09. Recommended: (b). **Default: (a)**: approved goldens would change.

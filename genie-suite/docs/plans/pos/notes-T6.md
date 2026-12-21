# T6 notes: checkout and payment (takeaway)

*The worker's notes for slice T6 ([slice-T6.md](./slice-T6.md)). After a compaction: read this and the map before any
code.*

pos_rules runs against the contracts at 15646705:
`POS_CONTRACTS=/private/tmp/claude-502/s/120749934390/scratchpad/contracts-t6/apps/pos/resources/contracts`
(B15 is changing `apps/pos` meanwhile). PHP reducer at that commit: `git show 15646705:apps/pos/app/Domain/Order/OrderReducer.php`.

## Progress

- [x] Part 1: pos_rules (commands, reducer, OutletTime, cases): 2125 pass ~8 skip, analyze clean
- [x] Part 2: app sync layer (watchOrder, redaction + stored reads, paymentReceiptTokens, T7 comment)
- [x] Part 3: domain (order_bill, ticket actions, checkout/domain/*), domain tests pass (test/features/checkout)
- [x] Part 4: screens (all written; analyze clean)
- [x] Part 5: router (`checkout/:orderId` under takeaway, `routesWithoutNav`), Pay → `goNamed('checkout')`, strings
- [x] Goldens: 16 in `test/goldens/t6_golden_test.dart`, measured (see "Golden measurements")
- [x] Controller tests (`test/features/checkout/checkout_flow_test.dart`, 17), screen tests
  (`test/features/checkout/checkout_screen_test.dart`, 16)
- [x] Full checks: app analyze clean, 361 tests pass; pos_rules analyze clean, 2125 pass ~8 skip; APK built; no `'T6'`

## Decisions

- **Stored reads (call 17).** `SyncCommand.parse(envelope, {stored})`, `recordsOf(..., stored:)`,
  `SyncReducers.apply(..., stored:)`: an envelope from the outbox passed the strict reading at submit; once answered
  its personal data is taken out, so `stored: true` reads a null address (`ReceiptRequested`) or phone
  (`MemberCaptured.phone` is now `String?`) without refusing. Passed from `OutboxStore._refsOf`,
  `RecordStore._foldOnto`'s refold, `sync_engine`'s rejected refs and `AppDatabase.clearAll`. `FakeSyncServer` and
  the submit path read strictly.
- **Redaction.** `OutboxStore._withoutPersonalData` runs `ReceiptRequested.redact(MemberCaptured.redact(e))` for
  either type (`_personal` set).
- **OutletTime** uses `timezone`'s `latest_all` data: `latest` and `latest_10y` lack link zones (`Asia/Kuala_Lumpur`,
  `UTC`). About 440 KB of tz data in the APK; the outlet's zone is any IANA name the backend accepts.
- **`OrderDocument.kitchenRound(id)`**, not `round(id)`: `no_floating_point_test` reads `.round(` as rounding a double.
- **Deferred records.** `sync_cases.dart` `deferredRecords`: a case on a drawer session or clock entry is T7's, whatever
  its command (drawer.json's "a card payment leaves the drawer as it is" is a PaymentTaken case on the drawer).
- `sync_domain_test`'s "unsupported, not refused" uses `OrderVoided` (T8) now that PaymentTaken is applied.
- RoundSent is applied here (a paid takeaway's batch sends its round, B12a); SplitSet/SplitCleared deferred to T10.
- **Ticket actions take the order ID**: `applyDiscount(orderId, discountId, {CommandApproval? approval})`,
  `removeDiscount(orderId, discountId)`, `pay(orderId, PaymentDraft)`. Checkout is a route by order ID (call 1; T9
  opens it for a table's order, which is never the ticket's), so the action names the order it changes; the ticket moves
  on only when it showed that order. `approval` is pos_rules' `CommandApproval` (the controller has no Flutter imports;
  the UI turns `Approval` into it with the discount's permission).
- **Chips for a round due follow the prototype's `smartCashChips`**: RM 50.00 gives Exact, RM 60, RM 100, RM 150
  (ceil(50/20)·20 = 60), not the map's "RM 100, RM 150, RM 200".
- **Cash keys**: a leading 0 is ignored as 00 is (no amount starts with a zero); a key past 7 digits is ignored;
  ⌫ after a chip clears.
- **Item discount with no free line** (a line of its category with no discount, not voided) is "locked, needs an
  item", including when the only such line is taken by another discount.
- `Catalog.reducerDiscount(id)` added (the terms as the reducer reads them, for `DiscountApplied`).
- `CheckoutState.slips` keeps each record form's slip by tab (and the Offline form's by kind), so switching tabs keeps
  what was typed in a slip; only the cash clears (call 10).
- Required slip fields (decision 1 default): Card's approval code, DuitNow QR's and E-wallet's reference; the card type
  / provider tile stays optional. Offline: the reason only.
- **Card types and e-wallet providers (decision 2, the user: option b, the Back Office owns them).** Until a backend
  slice serves them in the catalogue, the lists stay in `checkout/domain/tender_options.dart`, reachable only through
  `tenderOptionsProvider` (`TenderOptions{cardTypes, eWalletProviders, labelOf(code)}` of `TenderOption{code,
  label}`): the record forms and the Paid card read the provider, nothing imports the lists. Each option has a stable
  `code` (`visa`, `mastercard`, `mydebit`, `amex`; `tng_ewallet`, `grabpay`, `boost`, `shopeepay`, `maybank_qr`), sent
  as the payment's `provider`; the tile and the Paid card show the label (`labelOf`, the code when no list has it).
  Moving to the catalogue changes the provider only. The slip limits moved to `SlipLimits`.
- `line_flash.g.dart`'s hash changed on `build_runner` (it was stale at HEAD); left as generated.
- **Toasts in Checkout** sit over the console, their foot 101 above the screen's (e20), as the map says; the latest CSS
  layer would put them over the bill. `ToastPlacement` (a typedef on `ToastMessage.placement`, `show(..., placement)`)
  carries it; Checkout's `_toast` places from the console's rect (`bottom: screen - rect.bottom + 85`).
  `PosToast.maxWidth` 520.
- **Offline form gaps** 16/16/12 come from e18's pixels (the CSS layers disagree).
- **QR code**: the `qr` package (pure Dart) and a `CustomPainter` (`QrCodeView`, quiet zone 4, #0F172A on white); no
  plugin. The URL is `device.receiptBaseUrl + receiptToken`.
- **`CheckoutScope`** (an InheritedWidget) hands the page's toast placement down to the sheet and the Paid card.
- **The Paid card over a frozen order**: Checkout keeps drawing the order as it was when paid (the ticket has moved on
  to the next draft underneath); the card pops to the ticket.
- **`showPaidCard`** loops: Email and QR replace the card, and their Cancel brings it back; a choice records
  `ReceiptRequested` (none for No receipt) and finishes with `paidFinished(said, next)`. A refused receipt toasts and
  loops.
- `soldOptionText` is public in ticket_line.dart (the bill reuses it); `formatWholeRinggit` in money_format;
  `PosTextField.keyboardType`.
- **`CheckoutPanel` pads 1px inside its border** (CSS insets content by the border; the console was 1px high without).
  `SlipField` padding 14 (48 tall, text where e18 has it).
- **Discounts sheet**: no ScrollFade, and locked rows aren't faded (the latest layer has `.k64-row.locked{opacity:1}`);
  the sheet's top is 24 per the CSS (e09 is 1px lower, blended at 24.5). Find member toasts "not yet" (T11).
- `receiptEmailHelp` dropped: e16 has no hint under the field; Send stays disabled until the address is valid.
- order_screen_test's "Pay … not built yet" became "Pay on a ticket with lines opens Checkout for its order".
- The QR golden opens `ReceiptQrDialog` over Checkout with a fixed URL (the order's token is random);
  the screen test checks the real flow's URL.
- The cash keypad types whole ringgit (e20: "50" is RM 50.00); 00 appends two zeros.

## Golden measurements (ours vs the reference, at 1280×800)

- **e01**: console tabs 33 = 33; LCD 101..244 vs 101..245; chips 256 vs 257; keypad 308..699 vs 309..699; commit
  711..771 =; bill rows 107, Subtotal 582, discount 610, SST 638, Total rule 663, footer border 718, buttons 731..771
  all =. "Tax invoice" text 78 vs 75 wide (font rendering). Extra default option rows come from the fixture (as T5).
- **e20**: toast foot 101 above the screen = (651..699, x 668..1036 in the ref). Our tab badge shows 4 (rows ready).
- **e18**: seg 101..149 =; reason list 197..344 vs 197..345 (the shared ReasonList, 147 vs 148); tray tiles 445..493
  vs 444..492; inputs 533..581 vs 532..580; input text x 493 =.
- **e19 / t6_offline_mode**: banner to 47, console 65; within 1px (ReasonList).
- **e12, e17**: match; the reasons are the fixture's (call 8).
- **e09**: sheet 1px higher (ref top blended at 24.5); header border 101 vs 100; row pitch 76 =.
- **e32**: matches but the member items (Eligible tag, Vouchers, points chip: T11).
- **e11**: T3's approval dialog over the sheet, the ref's layout.
- **e15**: card 360..920; from its top, circle +30, rows +231 vs +232, footer +401 vs +403; the ref's points row is T11.
- **e16**: dialog 226..574 vs 227..573.
- t6_cash_change, t6_card_record, t6_duitnow_record, t6_ewallet_record, t6_offline_mode, t6_receipt_qr: no reference.
- Expected differences throughout: no member (T11), T5's demo ticket totals, T1-0421 for T-0421, record forms in
  place of e02–e05's terminal flow (call 6), the fixture's reasons (call 8), the ready badge, default option rows.

## For later slices

- **T7**: every cash payment flags `cash_without_drawer` until a drawer opens (expected in T6's tests).
- **T9** opens `checkout/:orderId` for a table's order: the actions take the order ID, and the ticket moves on only
  when it showed it. Add the route to the dine-in branch.
- **T10**: split bill / By amount (`routesWithoutNav` comment names it); SplitSet/SplitCleared are deferred.
- **T11**: the member strip's Find member, Eligible tags, vouchers, points row on the Paid card.
- **T12**: Print records `ReceiptRequested(print)` only; the printer is T12's.
- **B14**: the Tax invoice buttons (bill and Paid card) toast "not yet".
- **B15**: training mode is untouched here.
- **Backend slice for tender options**: move `tenderOptionsProvider` to read the catalogue; nothing else changes.

## State at handoff

Everything built and checked; nothing staged. New: `lib/features/checkout/**`, `test/features/checkout/**`,
`test/goldens/t6_golden_test.dart` and 16 PNGs. Changed: pos_rules (commands, reducer, OutletTime, cases), sync layer,
order domain/UI (ticket actions, Pay), router, toasts, pos_text_field, money_format, ARBs + gen, pubspec (`qr`,
`timezone`).

## Round 2 (verify-T6.md)

Settled from the prototype's code (script.js / proto.css):

- **F1, approval over the sheet.** The prototype holds one overlay at a time: `disc-apply` on a discount with `mgr`
  calls `needApproval(…, {back:{type:"disc"}})`, which replaces `S.ov`, so the sheet closes and one scrim shows.
  Approve: `if(n.back)S.ov=n.back` reopens the sheet (the k64 wrapper keeps the toast quiet). Cancel: `close` sets
  `S.ov=null`, so both are gone. Built: `showDiscountsSheet` (discounts_sheet.dart) loops: the sheet pops the offer that
  needs approval, `requestApproval` runs alone, then it applies and reopens the sheet; Cancel ends it. e11's reference is a
  staff-meal approval (needs a staff member, T11), so our e11 keeps Service Recovery over plain Checkout.
- **F2, the Discounts button badge.** The count is `tabs64(memb)`, which counts only member-usable benefits (eligible
  discounts while none is applied, vouchers, rewards, points); it is hidden at 0 and gives 0 with no member. So with no
  member there is no badge. Removed the badge and `DiscountOffers.readyCount`. T11 re-adds it with member eligibility
  (style: min 24 wide, padding 8, E5EAF3, xs bold).
- **F4, the Partner tab with no member.** The tabs are `[["disc","Discounts",0],["partner","Partner",0]]` with no member.
  `partner64` draws a partner select (Mid Valley Megamall), a serial-number field, Scan and a "Mid Valley Gift Voucher" row.
  No contract or catalogue has partner vouchers and plan.md doesn't mention them, so the tab is built with a placeholder
  body in `.k64-emp` style ("Partner vouchers are not available on this till yet", `discountPartnerNotYet`). Open item:
  partner vouchers need a contract and data before the tab can do anything.
- **F6, the "Eligible" chip.** Member-only (`m&&d.elig&&m.elig.includes(d.elig)`): T11. Not built.
- **F9, "Balance" and e16's state.** `stage60` labels the LCD `paid ? "Balance" : "…Cash due (rounded)"` while the Paid
  card is up. Built: `CheckoutScope.paid` (checkout_page.dart) and the cash LCD reads Balance behind the Paid card. e16's
  reference (nothing received, Cash tab open, Card paid) comes from the panel preset `A.paid({v:"Card"})` without opening
  the Card tab; no real flow reaches it (a real card payment leaves the Card tab open). e16 stays a cash payment, the
  nearest real state. Its address is typed in the golden (the reference's is the member's, prefilled: T11);
  `t6_email_receipt_empty` keeps the empty state with the hint.

Fixed:

- **F3, the sheet's outline.** `.k-mb-card` border 1px rgba(15,23,42,.12) and shadow 0 28 64 −16 rgba(15,23,42,.48). The
  Container pads by its own border, so no extra padding (e09/e32 sheet edges now at x 320 and y 24/703 as R).
- **F5, the sheet's footer and close button.** `.k-mb-foot` padding 16 24, border-top EAEEF5. Done's lip hangs outside
  in CSS, so the footer takes 4 of its bottom 16 and the savings text sits on Done's face (footer border 622, Done 639–687,
  as R). Close is `--k-tonal` ECEFF6 (the reference measures ECEFF6; the verifier's labels were swapped):
  `DialogCloseButton(background:)` gained the parameter (shared, default unchanged).
- **F7, the primary keycap glow.** `.k-commit-cta`'s `0 10px 20px -8px rgba(58,49,216,.44)` is now in `PosButton` for every
  primary keycap, painted under the lip. Shared: c02's Pay and c03's Add have the glow in their references too (below Pay R
  reads DCDBF8/E6E4FA/EEEDFC, ours E0DFF9/E8E7FA/F1F0FC, before it was white), so the moved earlier goldens got closer.
- **F8, the email dialog.** Buttons `k-btn lg` in `.sh-foot`: 48 tall, 24 in, md heavy; Cancel tonal flat, Send primary
  keycap. Reverses round 1: the prototype does have `k-dlg-help` "Enter an email to send" while the address isn't valid,
  so `receiptEmailHelp` is back. The QR dialog's Done is `btn pri big`: 48 tall and flat. Shared `PosDialog` footer: a
  keycap's lip now hangs into the 24 bottom padding as CSS's shadow does, and the flat buttons and the hint centre on its
  face (e16: card 228–573, buttons' faces 501–549, as R; before, the card was 4 taller and Cancel 2 lower than Send).
- **F10, the reason list.** `.k08-rad` border D5DDEA, rows min 48, `.k-rad-row+.k-rad-row` top line E4E9F2. Shared
  ReasonList: the first row takes 48.5 and the rest 47 (+1 line) so the lines land on whole pixels (e18: lines at 247 and
  295, E4E9F2, list 197–344, as R).
- **F11, the keypad digits.** `.k-co-key` centres with the page's line height: `.body` (1.45, even) instead of height 1.
  The same in the shared `PinPad` (approval and lock): digit "2" tops at 360 in e01/e20 (R 360) and the PIN keys' digits
  sit 1 lower in a01/g16–g18/e11 (R lock "2" 357, ours 355; R approval 371, ours 370).

Earlier goldens regenerated, all from the shared changes: c01–c12, j01, pairing, t5_* (glow; t5_order_note also the
dialog footer), e13, g16, g17, g18, h02, h03, h03_toast (ReasonList lines, glow), a01, a04, a06 (PinPad digits). Each was
checked where a reference exists (c02, c03, g16, e13, e18, a01, g18): each moved toward it.

Checks: `fvm flutter analyze` no issues; `fvm flutter test` 362 passed; pos_rules `fvm dart analyze` no issues and
`dart test` against the 15646705 contracts 2125 passed, 8 skipped.

Left for T11: the badge, the Eligible chip, the staff-meal approval (e11's reference), the member's email prefill.

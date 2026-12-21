# Slice T10c: split equally and by amount

*The map for T10c's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Read first, and only these:*
- *[slice-T10.md](./slice-T10.md) calls 1–9, 13–16 and decision 3; `notes-T10.md` "T10b" (the names it gave);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2 and §3;*
- *the screens `reference/screens/e07-*.png`, `e22-*`, `e23-*`, `e24-*`, `e25-*`, `e26-*` (crops only).*

*Don't open the prototype's HTML: its copy, sizes and rules are quoted here. Keep notes in `notes-T10.md`, section "T10c". After a compaction, read them and this map before any code.*

## Goal

At Checkout, for a takeaway or a table, a cashier can:
- tap Split bill and split equally, 2 to 6 guests (e07, e24), or by amount (e22);
- take each part on any tender, with the parts in a strip above the tabs (e25);
- see each part's paid card, give its receipt and continue to the next (e23, e26);
- change the split or go back to the full bill until the first payment;
- finish with the Paid card for the whole order, the last payer's change on it.

Owned elsewhere: By item and a check's bill (T10d); the paid chip's details, Refund payment, Pay rest as one, Copy per payer (T10e).

## Calls this part makes (record any you change, with why)

1. **By item's tab is drawn and says "Not available yet"** until T10d. On a one-item order it is dimmed and says "Only one item on this bill. Split it equally or by amount" (the prototype's rule: total units 1 or fewer), and T10d keeps that.
2. **A stored check split is payable here already** (another till's, or made after T10d): the strip and payment read "Check 1". Its bill panel shows the whole order until T10d.
3. **The part's paid card stays open on a receipt.** Print, Email and QR record a request for that payment and turn into "Printed", "Emailed", "QR shown" with a green check; only Continue closes it. The prototype does the same, so a payer can have two kinds.
4. **The last part shows T6's Paid card**, for the whole order.
5. **Each part starts fresh**: nothing typed and slips empty as soon as the last part is paid (`partPaid()`), so no part is paid with the last guest's approval code; the Cash tab when its card closes (`nextPart()`). Behind e23's card the Card tab still shows.
6. **The page is frozen on the order as it was while a payment is sent** (T6's `_paying`), then on the updated order under the part's card: e23 and e26 already show the next part behind it.

## Build

### 1. `features/checkout/ui/checkout_page.dart` (359 lines)

- `_Console` (264–359) becomes a switch on `CheckoutStage.of(order, state)`:
  - `WholeBill`: today's column, unchanged.
  - `SetUp`: `SplitHeader`, then `EqualSetup` or `AmountSetup`, then the commit.
  - `EnterAmount`: `PartStrip` in the header's place, then `AmountSetup`.
  - `PayPart`: `PartStrip` (44), 12 under it, then today's column with the part's amount in place of `PaymentDraft.leftOf(order)` (278). `RecordStage`'s key (340) gains the part ID, so a slip's fields never carry over.
  - `Settled`: `PartStrip`, "Everything is paid" (md heavy) and "Complete the order to finish." (sm, muted) centred, and the commit "Complete order".
- `_pay` (161–201): the refusal uses `ticketRefused` (slice-T10 call 14); `PartChanged` toasts `splitPartChanged` (failure) and resumes. When the order came back still open: follow it, `showPartPaidCard`, then `nextPart()`, and stay. When completed: today's Paid card and finish.
- The listener (71–78) also compares splits: a split stored before and null now, with no `leaveSplit` of ours running, toasts `splitRemoved`; and `pruneSetup(order)` on each order change.
- `_leave`'s and the finish's behaviour don't change.

### 2. `features/checkout/ui/checkout_bill.dart` (484 lines)

- `_Header` 132–146: with a set-up open or a split stored, the Split bill button gives way to the tag: "Split, {n} guests", "Split by amount", "Split by item" (setting up checks), "Split, {n} checks". Height 32, padding 0 12, radius 8, fill #EEF1F6, the split icon 16 in #64748B, gap 6, 14 bold in `CheckoutColors.ink2`. Not a button. e07's box: x 274–407, y 35–67. Otherwise the button calls `openSplit()`.
- `_Totals` 396: show the two rows when `order.holdsPayment`, not `order.payments.isNotEmpty`, so a payment paid back leaves no "Paid so far RM 0.00".
- Discounts & vouchers stays enabled before a payment (call 9).

### 3. `features/checkout/ui/split_header.dart` (new): `SplitHeader({mode, oneItem, onMode, onFullBill})`

- The segment is `TenderTabs`' look (track #EEF1F6, padding 4, gap 8, radius 14; a tab 48 tall, radius 10, navy with white when on). Take `_Tab` in `tender_tabs.dart` out as `ConsoleTab`, with an optional icon and sized to its words (padding 0 16); `TenderTabs` uses it and doesn't move. Track x 457–761, y 33–89; "Equally" on at x 461–545, y 37–85.
- "Back to full bill": tonal, small (40), right-aligned: x 1115–1247, y 41–81. It calls `leaveSplit`; T10d adds its question for checks.
- `Semantics`: each tab a button, `selected`; By item off has `enabled: false` but still takes the tap that says why.

### 4. `features/checkout/ui/equal_setup.dart` (new)

- Row of at least 48, 12 under the header: "Guests" md heavy, and `PosStepper(value, min: 2, max: 6, large: true, label: l10n.splitGuests)` at x 1112–1247, y 101–152.
- Guest cards in two columns, rows 56, gap 8: x 457–848 and 856–1247; y 164–220, then 228–284. White, border #E2E6F0, radius 14, padding 0 16, gap 12. A number circle 28 in `accentSoft` / accent ink, 14 bold; "Guest 1" 16 semibold in ink2; the amount md heavy at the right. Amounts from `SplitCalculator.equally(order.bill.total, guests)`.
- Commit: "Continue to pay ({n} guests)", y 711–771.

### 5. `features/checkout/ui/amount_setup.dart` (new): set-up and `EnterAmount`

- The card, 72 tall, padding 0 12 0 16, gap 16, border #DCE2EE, radius 14. Left: "Payment {n}" 14 bold #64748B over the amount, lg weight 900, line height 1.15 (#64748B at RM 0.00, ink once typed). Right: "Remaining" 14 bold #64748B over md heavy, right-aligned, then "Pay remaining" tonal small, x 1095–1234. e22's card: x 457–1247, y 101–173; with the strip (e26) y 89–161.
- "Remaining" is what is left after the typed amount: RM 30.00 typed of 191.34 reads RM 161.34.
- `CashKeypad` fills the rest (y 185–699 in e22), its keys through `amountKey`. Sen first (decision 3), at most what is left.
- A red line under the amount, 14 bold `danger`: "RM {x} is more than the RM {y} left" after a key that was not taken; "Enter an amount first" when the commit is tapped at RM 0.00. The next key clears it.
- Pay remaining chooses all that is left and goes straight to paying.
- Commit: "Continue to pay" off at RM 0.00; else "Continue to pay ({amount})".

### 6. `features/checkout/ui/part_strip.dart` (new): `PartStrip({view, target, onPick, onPaid, trailing})`

- Minimum height 44, chips gap 8, then `trailing` at the right. Chips 44 tall, padding 0 12, radius 12, gap 8, border #E2E6F0, 14 semibold, with a circle 24 and the amount.
  - Paid: border #B5E8D6, fill #F2FBF7, a 3 px inner bottom edge #A9DEC8, circle `positive` with a white check 14.
  - Paying now: border 1.5 accent, fill #F8F8FF, circle accent with white.
  - Due: ink #64748B, circle #EEF1F6 with ink2.
- By amount: paid chips, then while paying the current amount and, if anything is left after it, a last chip "The rest" and its amount, with no circle. In `EnterAmount`, the paid chips only.
- Due check chips take a tap (`onPick` → `pickCheck`); due guests don't. `onPaid(SplitPartView)` is null here, so paid chips are plain; T10e fills it.
- `trailing`: with nothing paid, "Change split" (tonal, 44 tall, padding 0 16; x 1121–1247 in e25) calls `changeSplit`. Once something is paid, nothing (T10e).
- More chips than fit: scroll sideways with a 40 px white fade on the side that has more; scroll the current one into view.
- Semantics labels (`splitPartPaid` …): "Guest 1 paid, RM 95.67"; "Guest 2, paying now, RM 63.78"; "Guest 3, RM 63.78"; "Pay Check 2 now, RM 95.73" (a button).

### 7. `features/checkout/ui/cash_stage.dart` and `record_stage.dart`

- `CashStage` and `CashDisplay` gain `String? part`: the label at 108–112 reads "{part}, cash due (rounded)" or "{part}, cash due" (e25: "Guest 1, cash due (rounded)", RM 63.80, Rounding +0.02).
- `RecordStage` gains the same: "{part}" in heavy md above its instruction, so a card is never recorded against the wrong guest.

### 8. `features/checkout/ui/part_paid_card.dart` (new)

`Future<void> showPartPaidCard(BuildContext, WidgetRef, OrderDocument order, {required Payment payment, required String name, required String? next})`

- `PaidCard`'s frame, head, tiles, rows and receipt buttons. Take them out of `paid_card.dart` into `checkout/ui/paid_parts.dart` (`PaidFrame`, `PaidHead`, `PaidTile`, `PaidRow`, `PaidReceiptButton(done:)`), with `_method` and `_changeOf` (365–388) as functions there; `PaidCard` uses them and its goldens don't move.
- Title "{Guest 1} paid"; subtitle as the Paid card's. Tile "Amount paid" (the collected amount, rounding in it), and "Change due" beside it for cash. Rows: Payment method; Received (cash); Left to pay.
- Receipts as call 3: `requestReceipt(…, paymentId: payment.id)`, the QR dialog on `payment.receiptToken`, Email's dialog back to this card.
- Footer: only the primary keycap button, at the right, "Continue to {Guest 2}". No Tax invoice, no "No receipt". e23's card: x 360–920, y 154–646; the button x 688–896, y 574–626. Not dismissible.

### 9. `features/checkout/ui/paid_card.dart`

- Rows and tiles use only payments that still hold money (`order.leftToRefund(payment).isPositive`); "Amount paid" is their sum. A row's name: the split part's ("Guest 1", "Check 1"), else "Payment {n}".
- "Change due" shows the last of those payments' change when it was cash (the prototype's rule), not only for a single payment.
- A check split's subtitle adds ", {n} checks".

### 10. `features/checkout/ui/split_words.dart` (new)

`partName(SplitMode, int number)`, `splitTag(OrderDocument, CheckoutState)`, `partSemantics(...)` on `AppLocalizations`.

## Strings (`split…`; ms and zh marked x-review)

| Key | en | ms | zh |
|---|---|---|---|
| `splitEqually` / `splitByItem` / `splitByAmount` | Equally / By item / By amount | Sama rata / Ikut item / Ikut amaun | 平分 / 按餐点 / 按金额 |
| `splitFullBill` | Back to full bill | Kembali ke bil penuh | 返回整单 |
| `splitOneItem` | Only one item on this bill. Split it equally or by amount | Hanya satu item pada bil ini. Pisahkan sama rata atau ikut amaun | 此账单只有一项，请平分或按金额分 |
| `splitGuests` | Guests | Tetamu | 客人 |
| `splitGuest` / `splitCheck` (`{n}`) | Guest {n} / Check {n} | Tetamu {n} / Bil {n} | 客人 {n} / 分单 {n} |
| `splitTagGuests` / `splitTagChecks` (`{n}`) | Split, {n} guests / Split, {n} checks | Dipisah, {n} tetamu / Dipisah, {n} bil | 已分，{n} 位客人 / 已分，{n} 张分单 |
| `splitTagAmount` / `splitTagItem` | Split by amount / Split by item | Dipisah ikut amaun / Dipisah ikut item | 按金额分单 / 按餐点分单 |
| `splitContinue` | Continue to pay | Teruskan ke bayaran | 继续付款 |
| `splitContinueGuests` / `splitContinueAmount` | Continue to pay ({n} guests) / Continue to pay ({amount}) | Teruskan ke bayaran ({n} tetamu) / Teruskan ke bayaran ({amount}) | 继续付款（{n} 位客人）/ 继续付款（{amount}） |
| `splitRemaining` / `splitPayRemaining` / `splitTheRest` | Remaining / Pay remaining / The rest | Baki / Bayar baki / Selebihnya | 剩余 / 付清余款 / 其余 |
| `splitEnterAmount` | Enter an amount first | Masukkan amaun dahulu | 请先输入金额 |
| `splitOverLeft` | {amount} is more than the {left} left | {amount} melebihi baki {left} | {amount} 超过剩余的 {left} |
| `splitChange` | Change split | Tukar pisahan | 更改分单 |
| `splitCashDueRounded` / `splitCashDue` | {part}, cash due (rounded) / {part}, cash due | {part}, tunai perlu dibayar (dibundarkan) / {part}, tunai perlu dibayar | {part}，应收现金（已凑整）/ {part}，应收现金 |
| `splitPartPaidTitle` | {part} paid | {part} sudah dibayar | {part}已付款 |
| `splitContinueTo` | Continue to {part} | Teruskan ke {part} | 继续：{part} |
| `splitPrinted` / `splitEmailed` / `splitQrShown` | Printed / Emailed / QR shown | Dicetak / Dihantar / QR ditunjukkan | 已打印 / 已发送 / 已显示二维码 |
| `splitPartPaid` / `splitPartNow` / `splitPartDue` / `splitPayPartNow` | {part} paid, {amount} / {part}, paying now, {amount} / {part}, {amount} / Pay {part} now, {amount} | {part} sudah dibayar, {amount} / {part}, sedang dibayar, {amount} / {part}, {amount} / Bayar {part} sekarang, {amount} | {part}已付，{amount} / {part}，正在付款，{amount} / {part}，{amount} / 现在付{part}，{amount} |
| `splitPartChanged` | That part changed. Check the amount and try again. | Bahagian itu berubah. Semak amaun dan cuba lagi. | 该部分已变更，请核对金额后重试。 |
| `splitRemoved` | The order changed, so the split was removed. Split again if needed. | Pesanan berubah, jadi pisahan dibuang. Pisah semula jika perlu. | 订单已变更，分单已取消，如有需要请重新分单。 |
| `splitSettled` / `splitSettledHint` / `splitComplete` | Everything is paid / Complete the order to finish. / Complete order | Semua sudah dibayar / Lengkapkan pesanan untuk selesai. / Lengkapkan pesanan | 已全部付清 / 请完成订单。/ 完成订单 |
| `paidSubtitleChecks` | {subtitle}, {n} checks | {subtitle}, {n} bil | {subtitle}，{n} 张分单 |

`paidPaymentNumber` ("Payment {n}") already exists: use it for By amount's names.

## Tests

**`test/helpers/split_orders.dart`** (new): `t3SplitJson(Catalog, {Json? split, List<Json> payments})`, T3's order at RM 191.34: `t3OrderJson(catalog, number: 421, note: 'Nut allergy, use clean prep tongs', unsent: […])` with `test/goldens/t9e_golden_test.dart`'s e21 lines (COM-002 with 2× Truffle Mayo and its note, BUR-001 with Add Cheese Slice) and no takeaway; assert the total is 19134. `equalSplit(List<int>)`, `partPayment(...)` on `paymentJson`.

**`test/features/checkout/split_screen_test.dart`** (new), with `pumpTable` (`floor_screen.dart` 76) and `pumpOrderScreen` with `fillDemoTicket` (107.27):
- Split bill → Equally, "Split, 2 guests", 53.63 and 53.64; the stepper stops at 2 and 6; By amount and back keeps the guests; Back to full bill with nothing stored records no command;
- Continue → `SplitSet`; guest 1 in cash: the card's change, Print twice (two requests with the payment's ID), Continue to Guest 2 on an empty Cash tab; guest 2 by card → the Paid card lists "Guest 1", "Guest 2", No receipt → the next order;
- DuitNow QR, e-wallet and Offline each pay a part;
- by amount: typing above what is left is refused with its line; "Enter an amount first"; Pay remaining; two amounts and the rest;
- Change split after Continue, 2 to 3 guests: a new split ID; no Change split or Back to full bill after a payment;
- a discount while split: the toast and the full bill; leaving and reopening part-paid lands on guest 2; `Settled` completes;
- offline: the network tabs dim on each part, cash pays it;
- semantics of the strip and the segment (`find.bySemanticsLabel`).

**`paid_card` rows** in `checkout_screen_test.dart`: a refunded payment is not listed.

## Goldens: `test/goldens/t10c_golden_test.dart`

1280×800, `golden()` / `matchesApp`, Aisyah signed in, 2:31 pm as T9e's.

| Golden | Reference | State |
|---|---|---|
| `e07_split_equally` | `e07-split-bill.png` | the demo takeaway 107.27, Split bill |
| `e24_split_4_guests` | `e24-split-bill-equally-4-guests.png` | T3 191.34, stepper to 4: 47.83 × 3, 47.85 |
| `e22_split_amount` | `e22-split-bill-amount.png` | T3, By amount, 3 0 0 0 typed |
| `e25_paying_guest_1` | `e25-split-bill-equally-paying-guest-1.png` | T3 in 3, Continue: RM 63.80 |
| `e23_guest_1_paid_card` | `e23-split-bill-guest-2-by-card.png` | T3 in 2, guest 1 by Card, no card type picked, a code typed: the card |
| `e26_amount_1_paid` | `e26-split-bill-amount-payment-1-paid.png` | T3, RM 50.00 by Card: the card |
| `t10c_six_guests_paying` | none | T3 in 6, guest 4 paying: the strip scrolled |
| `t10c_part_paid_cash` | none (e23 with two tiles) | guest 1 in cash, RM 100 |
| `t10c_settled` | none | both parts paid, the order open |

## Expected differences from the references

- No member ("Farah Z. (Gold)"), no count on Discounts & vouchers, order numbers "T1-0421" and "T1-0420"; the Card tab is T6's record form.
- A guest's amount stays as it was set; the prototype splits what is left again after each payment (contract C8).
- e23's and e26's card shows the method as T6 words it.
- "Pay rest as one" is missing until T10e.

## Checks before handing back

slice-T10.md "Checks for every part"; every T6 and T9e golden (`e15`, `e20`, `e21`, `e34`, `e35`, `t6_*`) unchanged. Screenshots of e07, e25 and e23 beside their references for the verifier.

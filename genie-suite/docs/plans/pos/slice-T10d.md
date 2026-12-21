# Slice T10d: split by item

*The map for T10d's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Read first, and only these:*
- *[slice-T10.md](./slice-T10.md) calls 2–7, 9, 16; `notes-T10.md` "T10b" (`CheckDraft`) and "T10c" (the header, strip, part card, strings);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2 and §3;*
- *the screens `reference/screens/e27-*.png` … `e31-*.png` (crops only).*

*Don't open the prototype's HTML. Keep notes in `notes-T10.md`, section "T10d". After a compaction, read them and this map before any code.*

## Goal

At Checkout a cashier can:
- open By item, tick items on the bill and move them to a check (e28), up to 6 checks;
- share an item between checks, or take it off one;
- see each check's amount with its service charge and SST as it fills;
- leave the split, asked first when checks hold items (e27);
- pay the checks in any order, each with its own bill (e29, e30), its paid card (e31) and receipt.

Owned elsewhere: the header, strip, tender stages and part card (T10c); refunding a check (T10e).

## Calls this part makes (record any you change, with why)

1. **The bill panel is the list of items not on a check**, one row per unit: a 2× line is two rows (e28's "7 items" for 6 lines).
2. **Every item goes on a check, on 2 checks or more.** Continue stays off until then, and a tap on it says what is missing. Only checks holding items are counted and sent; an empty one is dropped.
3. **Back to full bill asks only when a check holds something.** The question is the same for an unsent set-up and a stored split with nothing paid.
4. **The check paying now is the one picked in the strip**, else the first unpaid one. Picking another starts it fresh on Cash (`pickCheck`).
5. **A part's lines read as shares**: "2×", "1/2", or "1 1/2" when a check holds one unit and half of another. Quantity × weight ÷ the line's total weight, as a reduced fraction.

## Build

### 1. `features/checkout/ui/check_items.dart` (new): the bill panel while assigning

`CheckItems({order, setup, onPick, onShare})`, in place of the lines, totals and footer of `CheckoutBill` (18–56) when the stage is `SetUp` in item mode; the header and note stay.

- Band: "Not on a check" 12 bold in ink2, "{n} items" 12 bold #5B6476 at the right; padding 8 16, fill #F6F7FB, bottom hairline #EAEEF5. e27: y 125–162.
- Rows in a `ListView.builder` inside `ScrollFade`: the whole row ticks. Padding 12 16, gap 12, bottom #EDF0F6, fill #F4F5FF when ticked. Checkbox 20, radius 6, border 1.5 #C5CDDF; ticked accent with a white check 14. Name 14 bold, its options and note as `_Line` (192–289) draws them, the unit's price 68 wide at the right; "Free" in `positive` at RM 0.00. No quantity column.
- None left: a check icon and "Every item is on a check", centred.
- Foot: padding 12 16, top hairline #EAEEF5. "{n} selected" 14 bold in accent ink, or "None selected" 14 semibold #64748B; at the right "Share between checks", 40 tall, white, a 1 px inner accent line, accent ink bold, padding 0 16; off when nothing is ticked.
- Semantics: each row a checkbox with name, options and price; the band's count is a live region.

### 2. `features/checkout/ui/check_board.dart` (new): the console while assigning

Under T10c's `SplitHeader` (By item on), 12 apart:

- Bar, at least 40: "Tick items on the bill, then move them to a check" 14 semibold, muted; at the right "Bill" 14 semibold ink2 with "RM 191.34" heavy, and "+ Add check" tonal small (x 1112–1247, y 101–141 in e28), gone at 6 checks.
- Check columns, gap 12, equal widths, at least 200 wide: with 4 or more they scroll sideways with a 32 px white fade at the right. e28: x 457–846 and 858–1247, y 153–699.
- A column: border #DCE2EE, radius 14. Head padding 12 12 0, md heavy: "Check {n}" and its amount (#64748B at RM 0.00). Meta padding 4 12 12, 12 semibold #64748B: "{n} items, with SC & SST", or "{n} items, with SST" when its lines carry no service charge.
- While something is ticked, every column shows "Move {n} here" (40 tall, white with a hairline border, radius 12, margin 0 12 12; e28: x 470–833, y 204–244), which moves the ticked units there. An empty column has no meta line.
- A row: padding 12, gap 8, hairline above. "1×" or "1/2" at least 24 wide, accent ink bold; name, options, amount; × 16 in a 20 box, #64748B, tap target 44, label "Take {item} off Check {n}". Units of one line whole on the same check join as "2×"; their × takes one off.
- Empty: at least 120 high, the receipt icon in a 48 grey circle over "No items yet". A 3rd or later empty check has × in its head, "Remove Check {n}".
- Commit: "Continue to pay", or "Continue to pay ({n} checks)" once `whyNot` is null. A blocked tap toasts "Put every item on a check first ({n} left)" or "Use 2 checks or more". Continue toasts "Split into {n} checks" (success, as e29).

### 3. `features/checkout/ui/share_checks_dialog.dart` (new)

`PosDialog`, `PosDialogWidth.narrow` (440): title "Share between checks", subtitle "{n} items, {amount}" (what is ticked). A chip per check with the first two picked; under them "Each check pays" and the amount (the largest share when it doesn't divide), or "Pick 2 or more checks". Footer: "Cancel" (tonal), "Share" (primary, off under 2). It answers the picked checks; the caller calls `sharePicked`.

### 4. Leaving: `split_header.dart`'s `onFullBill`, from `checkout_page.dart`

In item mode with any unit on a check: `PosDialog` narrow, title "Discard these checks?", body "The bill goes back to one payment.", "Keep editing" (tonal) and "Discard" (danger). e27's box: x 420–860, y 308–491. Discard calls `leaveSplit`. Otherwise `leaveSplit` at once. The bill's back arrow doesn't ask: an unfinished set-up is lost, as the prototype.

### 5. The bill of the check being paid: `checkout_bill.dart`

With a `PayPart` in item mode, `CheckoutBill` draws the part, from `SplitPart.lines` and its `bill`:
- `_Line` (192–289) takes a quantity label ("1×", "1/2") and an amount (the share's `gross`) instead of reading the line.
- `_Totals` (293–414) takes a `BillTotals` and a total's label: Subtotal (gross), "Discounts share" in green when above zero, Service charge, SST, "Check {n} total". e29: 82.00, 8.20, 5.41, RM 95.61; check 2: 95.73. The "(dine-in items)" wording follows the check's own lines.
- Paid so far and Left to pay under it are the check's, shown only when the check holds money.
- In every other stage the panel is the whole order's, as T10c left it. Behind e31's card it is already check 2's.

### 6. `split_header.dart`

By item opens the board instead of "Not available yet". On a one-item order it keeps T10c's toast. Leaving for another tab keeps the checks.

## Strings (ms and zh marked x-review)

| Key | en | ms | zh |
|---|---|---|---|
| `splitNotOnCheck` | Not on a check | Belum dalam bil | 未分配 |
| `splitItems` | {n, plural, =1{1 item} other{{n} items}} | {n} item | {n} 项 |
| `splitAllOnChecks` | Every item is on a check | Semua item sudah dalam bil | 所有餐点已分配 |
| `splitSelected` / `splitNoneSelected` | {n} selected / None selected | {n} dipilih / Tiada dipilih | 已选 {n} 项 / 未选择 |
| `splitShare` | Share between checks | Kongsi antara bil | 多张分单共享 |
| `splitHint` | Tick items on the bill, then move them to a check | Tandakan item pada bil, kemudian pindahkan ke satu bil | 在账单上勾选餐点，再移到分单 |
| `splitBillAmount` | Bill | Bil | 账单 |
| `splitAddCheck` / `splitRemoveCheck` | Add check / Remove Check {n} | Tambah bil / Buang Bil {n} | 添加分单 / 移除分单 {n} |
| `splitCheckMeta` / `splitCheckMetaSst` | {items}, with SC & SST / {items}, with SST | {items}, termasuk caj & SST / {items}, termasuk SST | {items}，含服务费和 SST / {items}，含 SST |
| `splitMoveHere` | Move {n} here | Pindah {n} ke sini | 移 {n} 项到这里 |
| `splitTakeOff` | Take {item} off Check {n} | Keluarkan {item} dari Bil {n} | 从分单 {n} 移除 {item} |
| `splitNoItems` / `splitFree` | No items yet / Free | Belum ada item / Percuma | 暂无餐点 / 免费 |
| `splitItemsLeft` | Put every item on a check first ({n} left) | Letakkan semua item dalam bil dahulu ({n} lagi) | 请先分配所有餐点（还剩 {n} 项） |
| `splitTwoChecks` | Use 2 checks or more | Gunakan 2 bil atau lebih | 请使用至少 2 张分单 |
| `splitContinueChecks` / `splitDone` | Continue to pay ({n} checks) / Split into {n} checks | Teruskan ke bayaran ({n} bil) / Dipisah kepada {n} bil | 继续付款（{n} 张分单）/ 已分成 {n} 张 |
| `splitShareSubtitle` / `splitEachPays` / `splitPickChecks` / `splitShareDone` | {items}, {amount} / Each check pays / Pick 2 or more checks / Share | {items}, {amount} / Setiap bil bayar / Pilih 2 bil atau lebih / Kongsi | {items}，{amount} / 每张分单付 / 请选至少 2 张分单 / 共享 |
| `splitDiscardTitle` / `splitDiscardBody` / `splitKeepEditing` / `splitDiscard` | Discard these checks? / The bill goes back to one payment. / Keep editing / Discard | Buang bil ini? / Bil kembali kepada satu bayaran. / Terus mengedit / Buang | 放弃这些分单？/ 账单将恢复为一次付款。/ 继续编辑 / 放弃 |
| `splitCheckTotal` / `splitDiscountsShare` | Check {n} total / Discounts share | Jumlah Bil {n} / Bahagian diskaun | 分单 {n} 合计 / 折扣分摊 |

## Tests

**`test/features/checkout/split_by_item_test.dart`** (new), T3 at RM 191.34 from `test/helpers/split_orders.dart`:
- 7 rows for 6 lines; ticking one and "Move 1 here" puts RM 30.08 on check 1; × returns it;
- an item shared by 2 checks: "1/2" on both, the rest "Put every item on a check first (n left)"; sharing 3 ways adds up to the sen;
- Add check to 6, then no button; Remove Check 3 moves nothing else; an empty third check isn't sent;
- alternate units on checks 1 and 2 → Continue → "Split into 2 checks", 95.61 and 95.73; pay check 2 first from its chip, then check 1 in cash; the Paid card's subtitle ends "2 checks"; the server agrees with no `split_differs`;
- a check with a bill discount shows "Discounts share"; a takeaway line at a table carries no service charge on its check;
- Back to full bill: no question when nothing is assigned; the question, Keep editing keeps the checks, Discard clears a stored split;
- Change split on a stored split shows the same checks; switching to Equally and back keeps them;
- another till removes a line while assigning: its units leave the board;
- a one-item order: the dimmed tab's toast;
- semantics: the rows' checkboxes, the × labels, "Pay Check 2 now, RM 95.73".

## Goldens: `test/goldens/t10d_golden_test.dart`

| Golden | Reference | State |
|---|---|---|
| `e28_split_items` | `e28-split-bill-items-assign-items.png` | T3, By item, one row ticked (the one the reference ticks) |
| `e27_discard_checks` | `e27-split-bill-discard-these-checks.png` | the first Spicy Chicken Combo on check 1, Back to full bill |
| `e29_paying_check_1` | `e29-split-bill-items-checks.png` | units in turn: the 1st, 3rd, 5th and 7th rows on check 1, the rest on check 2; Continue, the toast up |
| `e30_check_1_cash_short` | `e30-split-bill-check-1-by-cash.png` | as e29, 50 typed: Short by RM 45.60 |
| `e31_check_1_paid` | `e31-split-bill-check-1-paid.png` | as e29, RM 100: change 4.40, left to pay RM 95.73 |
| `t10d_share_dialog` | none | one item ticked, Share between checks |
| `t10d_four_checks` | none | 4 checks, one item shared: the columns scroll |

e29's check 1 holds Spicy Chicken Combo, Classic Burger Combo, Cheesy Potato Wedges and Classic Beef Burger; check 2 the other three.

## Expected differences from the references

- No member, no Discounts & vouchers count, "T1-0421".
- e31's paid chip has no green bottom edge, because the prototype gives a check no details to open; ours has it, as e23's, since a check can be refunded (T10e).
- The SST of the last check can differ by a sen from the prototype's, which gives the last check whatever is left; ours shares by largest remainder (`byItem`). These references' figures agree: check any new one against `split.json`.

## Checks before handing back

slice-T10.md "Checks for every part"; T10c's goldens unchanged. Screenshots of e28, e29 and e31 beside their references for the verifier.

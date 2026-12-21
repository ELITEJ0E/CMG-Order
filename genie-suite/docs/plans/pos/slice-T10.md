# Slice T10: split bill

*The whole-slice map for T10's workers. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`, branch `feature/pos-plan`. Plan: [plan.md](./plan.md), the T10 row. Each part has its own map (`slice-T10a.md` … `slice-T10e.md`); a worker reads its part's map, this file's "Calls" and "Decisions", and only what those name.*

*The maps quote the prototype's copy, rules and CSS (v0.8, latest layer). Don't open the prototype's HTML: the coordinator and the verifier read it. Line numbers are as of commit 5c2187cd.*

## Goal

From Checkout, for a takeaway or a table, a cashier can:
- split the bill equally (2 to 6 guests), by item (2 to 6 checks, an item shared between checks), or by amount (each payment typed as it is paid);
- take each part on any tender T6 built (cash with change and 5-sen rounding, card, DuitNow QR, e-wallet, offline card or e-wallet), and give that payer a receipt;
- change or leave the split until the first payment; after it the parts stay as they are;
- leave a part-paid order and come back to it at the next unpaid part;
- pay a part back with a manager's PIN, pay the rest as one, and finish with one Paid card when the bill is settled.

`pos_rules` applies `SplitSet` and `SplitCleared` as the backend does, and runs `split.json` with nothing skipped.

Not in T10: members on a bill or a payer (T11); printing receipts (T12: Print records the request); the customer screen (T13); the card terminal (T14); tax invoices per payer (T17); a manager changing a part-paid order (decision 1); practice orders (T16).

## Calls (shared by every part; a worker records any it changes, with why)

1. **No new route.** Split lives in `CheckoutPage` (routes `checkout` and `table-checkout`, `app/router.dart`): the bill panel stays and the console changes. The prototype does the same (`S.screen` stays `checkout`).

2. **The stored split decides the screen.** `OrderDocument.split` and its payments say which part is paid and which is next; the controller's state holds only what is not recorded (a set-up in progress, a typed amount, the check picked to pay now, "pay rest as one"). So leaving, a restart, and another till's change all reopen the same view with no special code. One function, `CheckoutStage.of(order, state)` (T10b), answers it:

   | Stage | When |
   |---|---|
   | `SetUp` | a set-up is open and the order holds no payment; or the split is by amount, holds no payment and no amount is chosen |
   | `PayPart` | equal or item split with an unpaid part; or by amount with an amount chosen; or "pay rest as one" |
   | `EnterAmount` | by amount, some money held, no amount chosen (e26 behind its card) |
   | `Settled` | the order is open, holds money, and nothing is left to pay (call 8) |
   | `WholeBill` | none of these: T6's Checkout |

3. **`SplitSet` is sent at Continue to pay, not while editing.** The contract says so (`SplitSet`'s doc: "as the cashier set it at Continue to pay"), and a set-up dropped halfway leaves no record. Continue with parts equal to the stored split sends nothing. Change split, then Continue, sends a `SplitSet` with a new `split_id`. Back to full bill sends `SplitCleared` only if a split is stored. By amount sends `SplitSet(mode: amount, parts: [])` once; the amounts are payments, each with `part_id: null`.

4. **Parts are fixed when set** (plan C8; B10). The last equal part takes the leftover sen: 107.27 by 2 is 53.63 and 53.64; 191.34 by 4 is 47.83 × 3 and 47.85. The prototype re-splits what is left after each payment: expected difference. A check's amount comes from `SplitCalculator.byItem`, which shares the bill discount, service charge and SST by largest remainder, so the checks add up to the bill.

5. **One part, one payment.** `TicketController.payPart` (T10b) reads the order again inside the ticket's queue. If the split or what that part has left is no longer what the screen showed, it throws `PartChanged` and nothing is sent; the page toasts "That part changed. Check the amount and try again." Every split payment carries its own `receipt_token` (the contract's "Payment receipts").

6. **The last part completes the order in the same batch**: `PaymentTaken`, `RoundSent` of unsent lines, `OrderCompleted`, as T6's `pay`. It is the last when `settledNet + amount >= bill.total`. Earlier parts send `PaymentTaken` alone, so a takeaway's food goes to the kitchen with the last payment (the prototype's rule; the contract would allow sooner).

7. **What a part owes is `min(part.amount − partPaid, bill.total − settledNet)`**, never below zero. The second half covers a payment that named no part, or a part overpaid by another till.

8. **Settled but still open.** Two tills offline can each pay a different part, so neither sees the last one; after sync the order is open with nothing left. The console then shows "Everything is paid" and the commit "Complete order", which sends `RoundSent` (if needed) and `OrderCompleted` with no payment (`TicketController.completeOrder`). Without it the table could never be freed.

9. **A bill change drops the split** (the reducer). Discounts & vouchers stays open until the first payment; applying or removing one while a split is stored drops the split, Checkout goes back to `WholeBill`, and the toast says "The order changed, so the split was removed. Split again if needed." The same toast answers another till's change. A set-up not yet sent has no stored split: it recalculates, and by item drops items that left the order.

10. **What a payment locks.** With money held the reducer refuses every change to lines, discounts and the split (`order_has_payment`). T9's verifier was right: these controls stay enabled today and fail with "That change wasn't made". **T10b fixes them**: menu tiles, the unsent line's stepper, Takeaway toggle, options and trash, the dining menu's rows at a table, and Clear new items. Already off: Hold, Cancel, Void, Move and merge, the sent-line dialog, discounts. Still allowed: the note, Print bill, Send.

11. **Leaving and coming back.** A part-paid table stays seated on the floor; its ticket's button reads "Pay RM 95.67 left". A part-paid takeaway stays on the Takeaway tab (Hold and Cancel are off, decision 2), also after a restart (`_restore`, `ticket_controller.dart` ~919). Order history lists closed orders only (T8's default), so a part-paid order is not reopened from there.

12. **Refunding a part** works in all three modes: the paid chip opens its details with "Refund payment", then a refund reason and a manager's PIN (`Permission.refund`), then `PaymentRefunded` of all that payment has left. The part is unpaid again. Once no money is held, Change split and Cancel come back. The prototype hides it for checks and lists void reasons; the contract allows any part and refunds have their own reasons: expected differences.

13. **Offline** nothing changes: the split commands and payments go through the outbox, the network tabs dim as T6 has them, and each part's QR receipt uses its own token.

14. **Training mode**: the reducers refuse a real order's commands (`training_mode`). Every refusal in Checkout, including T6's `_pay` (`checkout_page.dart` 161–201, which says `orderRefused` today), goes through `ticketRefused(l10n, code)`: "End training first."

15. **The drawer** needs nothing new: each cash part is filed to the counter's open session by the reducer, with its own rounding and change.

16. **Names.** "Guest 2", "Check 2", "Payment 2" by position (`split_words.dart`, T10c). The domain carries no copy (T8's practice). New strings start with `split…`; each has a `description` in `app_en.arb` and `"x-review": "needs a native speaker's review"` in `app_ms.arb` and `app_zh.arb`.

## Parts, in build order

| Part | Scope | References |
|---|---|---|
| **T10a** ([map](./slice-T10a.md)) | `pos_rules`: `SplitSet`, `SplitCleared`; `split.json` runs in full. No app code. | none |
| **T10b** ([map](./slice-T10b.md)) | The app's domain: `SplitView`, `CheckDraft`, `CheckoutStage`, the controllers' split actions, a part's payment, receipt and refund; the missing payment locks; "Pay RM x left". | none |
| **T10c** ([map](./slice-T10c.md)) | Equally and By amount: the set-up, the strip of parts, paying a part, the part's paid card, the last part's Paid card, Settled. | e07, e22, e23, e24, e25, e26 |
| **T10d** ([map](./slice-T10d.md)) | By item: ticking items, checks, sharing, discarding, a check's bill. | e27, e28, e29, e30, e31 |
| **T10e** ([map](./slice-T10e.md)) | The paid chip's details and refund, Pay rest as one, Copy per payer; tests of the whole slice on two tills, offline and in training. | none (prototype behaviour) |

Every part leaves the app working. Until T10c the Split bill button still says "Not available yet". From T10c to T10d the By item tab says it, and a check split made elsewhere can still be paid. Until T10e a paid part can't be refunded at Checkout: ship T10c–T10e together.

## Decisions for the user

**1. A manager changing a part-paid order** (open since B10)
- **Decision:** whether a manager's PIN may change the items of an order that is partly paid. The prototype lets one unlock a line.
- **Options:** (a) not now: items stay fixed; to change them, refund the parts paid (T10e), then edit; (b) a later slice with its own rule for what happens to the parts, backend included; (c) never.
- **Recommendation:** (b), with (a) meanwhile: refunding first works today, and the rule needs care (what a guest who already paid owes).
- **If you don't answer:** (a); nothing closes off (b).

**2. Setting a part-paid takeaway aside**
- **Decision:** with one guest paid, whether the cashier can hold the order and serve the next customer.
- **Options:** (a) no, as the prototype: Hold is off until it is fully paid or the payment is refunded; (b) yes: Hold works, and Held orders shows "RM 53.64 left". The contract allows it.
- **Recommendation:** (b) as a small follow-up: otherwise one slow payer blocks the Takeaway tab. It needs a design for the held row first.
- **If you don't answer:** (a).

**3. How By amount is typed**
- **Decision:** the prototype types it sen first (3, 0, 0, 0 is RM 30.00). Checkout's Cash keypad still takes whole ringgit (3, 0 is RM 30.00), because T7's decision 5 is unanswered, so the same-looking keypad would work two ways on one screen.
- **Options:** (a) By amount sen first, Cash unchanged; (b) both sen first, Cash changed in a small fix (its tests and goldens change); (c) By amount in whole ringgit too, so no one can pay RM 12.50 as a part.
- **Recommendation:** (b): one rule on one till, the same answer as T7's decision 5.
- **If you don't answer:** (a).

## Risks

1. **Two ways of typing money on one console** (decision 3): a cashier may type 30 for RM 30.00 and get RM 0.30. The card shows the amount large, and Continue names it ("Continue to pay (RM 0.30)").
2. **T10c is the largest part.** If it overruns, commit the set-up and Equally first (e07, e24, e25, e23), then By amount (e22, e26), both within T10c.
3. **Existing Checkout goldens.** T10c changes `checkout_page.dart`, `checkout_bill.dart`, `cash_stage.dart` and `paid_card.dart`. Every T6 and T9e golden must not move.
4. **Two tills paying the same part offline**: both payments stand, flagged `split_part_overpaid` and `overpaid` by the server. The till shows nothing paid twice as due (call 7); the refund is Order history's (T8).
5. **A check's figures depend on the outlet's charges** at the moment it is set. If Back Office changed the service charge since the order was billed, the reducer refuses the split (`split_amounts_mismatch`): the toast is "That change wasn't made", and any change to the ticket bills it again. Rare; not handled further.

## Later

- T12 prints each part's receipt (`ReceiptRequested.payment_id` is recorded from T10c); T13 shows the part on the customer screen; T14 replaces the card record form per part.
- T11: the prototype puts a member on a bill or a payer.

## Seams between parts

| Piece | Made by | Then |
|---|---|---|
| `SplitSet` / `SplitCleared` applied | T10a | all (the fake sync server runs `pos_rules`) |
| `split_view.dart`, `check_draft.dart`, `checkout_stage.dart`, `SplitSetup`, the controllers' methods, `PartChanged`, `requestReceipt(paymentId:)`, `RefundActions.refundPayment` | T10b | T10c–T10e draw them |
| `split_words.dart`, `split_header.dart`, `part_strip.dart` (chip callbacks, right slot), `part_paid_card.dart`, the bill's tag, `test/helpers/split_orders.dart` | T10c | T10d adds checks; T10e the paid chip's tap and "Pay rest as one" |
| the By item tab (says "Not available yet") | T10c | T10d replaces it |

## Checks for every part

- `fvm flutter analyze` clean; `fvm flutter test 2>&1 | tail -n 40` passes. In `packages/pos_rules`: `fvm dart analyze`, `fvm dart test 2>&1 | tail -n 20`.
- After changing a Riverpod class: `fvm dart run build_runner build --delete-conflicting-outputs`, and commit the `.g.dart` files.
- Each golden measured against its reference as [pixel-rules.md](./pixel-rules.md) says (2 px, exact solid colours). Existing goldens unchanged; one that must change goes to the coordinator first.
- `git status` shows only `apps/pos-terminal/**` and `docs/plans/pos/notes-T10.md` from you. Other sessions' files are there too: leave them, and stage by path.
- Don't edit `plan.md`, `code-index.md`, the contracts, the PHP app or the prototype. A Dart / PHP disagreement goes to the notes.
- Notes in `notes-T10.md`, one section per part: names later parts call, departures from the map with why, measurements. Report to the coordinator in at most 15 lines.

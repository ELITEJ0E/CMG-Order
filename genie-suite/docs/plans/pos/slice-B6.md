# Slice B6: payments, discounts and receipts

*The map for B6's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md) (C5, C6, the B6 row, Money). Read first:*
- *`docs/adr/050-*.md`;*
- *`notes-B5.md`, above all "How a later slice adds a command": that is your recipe;*
- *`notes-B2.md` ("What each later slice calls": `CashRounding`, `BillCalculator`, `Discount`, `AppliedDiscount`, `CardPaymentStatus`);*
- *`notes-B4.md` (discounts, reasons, outlet settings).*

*Keep notes in `notes-B6.md`.*

## Goal

A takeaway order is paid and completed through commands, on any tender or a mix of them, offline included. Discounts go on before payment. The server produces the receipt a customer can get by email or by QR.

The prototype:
- inventory §4.8 (checkout and each tender), §4.15 (receipts), §3 `disc`, `approve`, `p60-offpay`, `email`, `done80`;
- screens `e01`–`e06`, `e10`, `e15`–`e20` in `reference/screens/` (look at them; they are 1280×800 PNGs).

## Commands (each the B5 recipe: class, `CommandTypes`, JSON Schema, reducer, cases, document)

- **`DiscountApplied`**, **`DiscountRemoved`**: a catalogue discount (B4) at bill level, or at item level on a line. Rules:
  - one bill discount per order (B2's `TooManyBillDiscounts`);
  - the discount's weekday schedule;
  - its `requires_permission` checked against the envelope's `approval`.
  
  Following ADR-050, eligibility and approval problems that happened at the till are **applied and flagged**. Only what can't apply (unknown discount, a line that doesn't exist, a paid order) is rejected.
- **`PaymentTaken`**: a tender applied to the order. It carries:
  - `payment_id` (device-made UUIDv7);
  - `tender`: `cash`, `card`, `duitnow`, `ewallet`;
  - `amount` (sen, what this payment settles of the bill).
  
  It also carries, per tender:
  - **cash:** `received` and `change`, with the rounding adjustment from B2's `CashRounding`. Bank Negara's rounding applies to what cash pays. With mixed tenders, record how the rounding falls on the cash part: decide, record it in ADR-050's consequences or notes, and put it in cases.
  - **card / duitnow / ewallet, integrated:** the terminal's or provider's reference fields, as nullable fields. The integration is T14 (C6), so B6 records what the device says.
  - **offline** (`offline: true`, the prototype's `ocard`): the reason (a `offline_payment` reason from B4), the card type or e-wallet provider, and the approval code, trace or reference number from the standalone slip.
  
  Once a payment exists, lines can't change. Use B5's order rule: no merging or line commands after a payment, rejected as an illegal change.
  
  **Card attempts** that were declined or cancelled are not recorded (no money moved). Record this call.
- **`OrderCompleted`**: the order is paid in full. Payments sum to the bill, or to the rounded cash amount. It carries the device's final bill, and the totals check from ADR-050 runs and flags. An order whose payments don't cover the bill is completed and flagged (`underpaid`), not refused: the customer left with the food.
- **`ReceiptRequested`**: `print` (recorded only, for reprint counts in B8), `email` (with the address), or `qr`. No receipt is the default and needs no command.

Extend `order.schema.json`, `OrderDocument` and `orders` / `payments` tables (a `payments` table, money in sen, the offline fields). The change feed carries the order with its payments and discounts.

## Receipts

- **A receipt document is a pure function** in `App\Domain\Receipt`, built from the order document and the outlet's settings (B4: company name, SST registration number, header, footer). It contains:
  - lines with options and prices;
  - discounts;
  - service charge and SST;
  - rounding, total and tenders;
  - change;
  - the order number, time, outlet and counter, and the cashier's name.
  
  Shared cases in `resources/contracts/receipts/cases/*.json`, because the device prints the same document offline (T12). Keep it data, not layout: the printer layout is T12's.
- **Email:** `ReceiptRequested` with `email` queues a mail (a Laravel Mailable, a plain, readable HTML receipt; the log mailer in dev and tests).
  - The address is personal data. Keep it only until the mail is sent, then clear it; record this as the PDPA call.
  - The address is never in the change feed or any document.
- **QR e-receipt:** the order gets an unguessable receipt token. `GET /r/{token}` (web route, no auth, no indexing header, throttled) shows the same receipt as a simple HTML page, from a Blade view with inline CSS, no Vite. The token's URL is in the order document, so the device can draw the QR offline: **make the token on the device**? Decide:
  - either the device makes it (random 128-bit, sent in `OrderCompleted`) so the QR works before sync;
  - or the server issues it.
  
  The prototype shows the QR at once, offline included, so prefer the device. Record the call and the security reasoning.

## Not in B6

- the drawer (B7): cash payments feed the drawer there;
- voids and refunds (B8);
- split bills (B10);
- points and vouchers (C3, B11);
- the CDP `OrderCompleted` event (B11's outbox);
- the tax invoice (B14);
- the card terminal integration (T14).

## Tests

- **Reducer cases for each command:**
  - cash with exact, round-up and change;
  - mixed tenders;
  - offline card and offline e-wallet;
  - a line change after payment rejected;
  - completing paid and underpaid;
  - discounts applied and removed, one bill discount, an item discount, the schedule flag, an approval flag.
- **The prototype's T3 example** (RM151.58 → cash RM151.60) as a case.
- **Receipt cases.**
- **Endpoint tests:**
  - a full takeaway sale through `POST /sync/commands`;
  - the change feed showing the completed order;
  - email queued, sent, and the address cleared;
  - `GET /r/{token}` showing the receipt, 404 for an unknown token, no other Tenant's data.

## Checks before handing back

- `composer test` in `apps/pos` passes; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed.
- `git status` lists only `apps/pos/**` and `docs/plans/pos/notes-B6.md`. If ADR-050 needs a line for the rounding or the receipt token, edit `docs/adr/050-*.md` too.
- Another worker is building the Flutter app in `apps/pos-terminal` at the same time: don't touch it, or `docs/plans/pos/plan.md`.

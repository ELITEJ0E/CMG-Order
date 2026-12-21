# ADR-050: POS devices sync by commands up and an outlet change feed down

**Status:** Accepted

**Date:** 2026-12-10

## Context

A Genie POS till must keep selling when the network does not (plan C1): it opens orders, adds lines, holds and cancels
them, and later takes payments and sends kitchen rounds, all offline. The server is the record for orders (ADR-018),
and an outlet's other tills must see each other's orders. Records cannot wait on the server to be named, two tills must
not hand out the same order number, and what a till did must never be undone by the server after the customer has left.

## Decision

1. **Catalogue down.** A device keeps the outlet's catalogue (`GET /api/terminal/v1/catalog`, B4: menu, modifiers,
   prices, availability, floor, settings, staff with PIN hashes, reasons, and from B4b tender options: the card types
   and e-wallets offered) with its `version` as an ETag, and sells from
   its copy. Each change feed answer carries the version now, so a device knows when to fetch it again.
2. **Commands up.** Every change on a device is a command with one envelope (`resources/contracts/sync/envelope.schema.json`):
   `command_id` (a UUIDv7 the device makes, the idempotency key), `sequence` (per device, from 1, no gaps), `type`
   (`OrderOpened`, `LinesAdded`, …), `occurred_at` (RFC 3339 with its offset; the server stores every time as that
   instant, to the millisecond: `timestamptz(3)`, the pgsql connection writing each time with its offset, B16),
   `staff_id`, `approval` (null, or a manager's `{staff_id, permission}`), and `payload` (one JSON Schema per type
   under `commands/`). A device keeps
   commands in an outbox and sends up to 100 at a time, in sequence order, to `POST /sync/commands`.
3. **One reducer, two copies.** A command is applied by a pure reducer of its record (no framework): an order's
   (`App\Domain\Order\OrderReducer`), and from B7 a business day's, a drawer session's and a clock entry's. The device
   applies it to its copy at once, and the server applies the same command with the same rules. The shared cases
   (`resources/contracts/sync/cases`: a starting record, commands, and the record after or the refusal) hold the PHP and
   the Android app's Dart copy (`pos_rules`) to the same answers. The server writes only after the reducer has
   answered. The tablet's copy also applies practice orders in training mode, which the server never sees (B15r);
   their rules and cases are the tablet's alone (`pos_rules/test/practice`).
4. **Each command is answered once and for all**, in its own transaction: `accepted`; `rejected` with a code (it still
   uses its sequence number); `duplicate` (the same `command_id` again, answered as the first time); `sequence_conflict`
   (its number was used by another command); or `sequence_gap`, which stops the batch and gives `next_sequence`. The
   device's last sequence is kept on its row, which is the lock that orders its commands.
5. **Refuse only what cannot be applied; flag the rest.** A command is refused when it is malformed, names an order
   that is not the outlet's, makes a move the order's state machine forbids, names a line or item that does not exist,
   or touches a closed order. Anything else a till did that the server's records disagree with (a price since changed,
   options the item's rules no longer allow, an item since taken off or made unavailable, a bill the server works out
   differently, a deactivated staff member, an approver whose role lacks the permission, a number the counter already
   used, a sale filed under a business day already closed, a card type or e-wallet the catalogue does not offer (B4b)) is
   applied and **flagged** on the record (`code`, `detail`,
   the command) for the Back Office.
6. **The device's figures stand.** Lines keep the prices and option names they were sold at. Every command that changes
   the bill carries the bill the device showed; the server keeps it as the order's figures, works out its own with the
   same rules (`server_bill`), and flags a difference, never rewriting the device's.
7. **Changes across, by an outlet change feed.** Every accepted command appends the record's whole document to its
   outlet's feed, numbered from 1 with no gaps from a per-outlet counter row locked in the command's transaction, so
   numbers commit in order. Each change names its record's `type`: `order`, and from B7 `business_day`,
   `drawer_session` and `clock_entry`, and from B15 `training_session` (a device's training session: who trained, when, on whose
   approval), and from B14a `tax_invoice`, the server's own record, which no device reduces. `GET /sync/changes?cursor=` answers the changes after an opaque cursor, a page
   at a time; with no cursor, a snapshot of the outlet's open records (its open business days and its latest, open
   drawer sessions and clock entries, and training sessions, open and held orders) and the head cursor. Entries are kept 14 days; an
   older cursor is `cursor_expired`, and the device sends its outbox, then starts again from a snapshot. Reverb (B9)
   only tells devices to read the feed sooner. `orders.last_change` (B13a) is the number of the change that last wrote
   the order; with the numbers committed in order it is the pipeline's exact per-outlet cursor, as `refunds.change_number`
   is for refunds.
8. **IDs and numbers.** Devices make UUIDv7s for orders, lines, commands, payments, drawer sessions and clock entries;
   a business day's ID is the UUIDv5 of its date in the outlet's ID, so every device names it alike. People read
   numbers made on the device per counter and business day, shown as `{prefix}{counter}-{number:04}` (`T1-0421`, the
   outlet's prefix and the counter's number), so two counters never show the same number offline. A counter has one
   active device at most: the Back Office revokes the old one before another pairs, and a paired device learns the
   current business day and the counter's last number on it. The server never refuses a duplicate number; it flags it.
   The one number the server makes is a tax invoice's (B14a): `INV-YYYY-nnnnn` per supplier, series and Malaysian
   calendar year, taken at issue from a counter locked in the order's transaction, so it has no gaps; the device makes
   the invoice's ID, so a request still goes up offline.
9. **The business day (B7).** Every sale, payment and drawer is filed under the outlet's business day, the date the
   device has open (`business_date` on `OrderOpened`, `OrderCompleted`, `OrderCancelled`, `PaymentTaken`,
   `DrawerOpened` and `StaffClockedIn`). A device opens the day offline (`BusinessDayOpened`); the server closes it, as only it has every
   counter's records (`POST /business-days/{date}/close`, a manager, a reason when end-of-day checks fail), and issues
   its Z-report, `Z-YYYYMMDD-01`. **An issued Z-report never changes.** A record that reaches a closed day (a till that
   was offline) is applied and flagged `after_day_close`, and goes in a supplementary Z-report of that day (`-02`, …),
   which the server issues once the batch that brought it is taken. Each Z-report counts the records that became final
   (an order completed or cancelled, a payment, a drawer counted) within its range of the outlet's feed, so each record
   is in exactly one. A command filed under a day share-locks the day's row and the close locks it for update, so a
   command either commits before the close counts the day or finds the day closed.

## Conflicts

- **Held orders are the outlet's:** any device may resume one; a second resume is refused (`illegal_transition`), and
  that device takes the order's state from the feed.
- **A payment is final once taken** (B6); a command that would change a paid amount is refused, not merged.
- **A payment is never refused for the order's state** (B6): one on an order another device has since completed or
  cancelled is kept and flagged, the order's state unchanged, for a refund (B8) or the drawer's reconciliation (B7).
- **A business day is opened once** (B7): a second device opening the same date changes nothing; a sale or drawer
  command naming a date the outlet never opened opens it, flagged. Sales after the close are flagged, never refused.
- **A drawer is its counter's** (B7): one open session per counter; a movement on a session already counted is refused
  (its count is final), as is a second open session at the counter. Drawer actions without the manager's approval
  they need are applied and flagged.
- **Kitchen rounds only append** (B9), so two devices adding to one table both keep their rounds.
- **A round's kitchen status moves forward only** (B12a): a stale move is accepted unchanged; the one way back is
  `RoundUncollected`, the Undo after Collected.
- **Training is a device's own session** (B15, B15r): opened by `TrainingStarted` with a manager's
  `start_training_mode` (applied and flagged without it), ended by `TrainingEnded`, and kept by the server as the
  record of who trained when. Practice orders never leave the tablet: it applies their commands with its own copy of
  the reducer, sends none, keeps them apart from the outlet's records and clears them (after 30 days, or by hand). The
  server refuses an `OrderOpened` naming a training session (`training_mode`). While a session is open the device
  touches no real order, drawer or business day.
- **Unsent lines belong to the device that holds the table** (B9): online, the server grants a short lease on an open
  table; offline, each device keeps to the tables it holds.
- **A table's state is derived, never stored** (B9): free, seated or billed, from the open orders that name it. Two
  devices seating one table offline both keep their orders; the later is flagged `table_occupied`.
- **A merge is one command on two orders** (B9): `OrdersMerged` locks both by ID, moves the source's lines, rounds,
  guests and note to the target and closes the source as `merged`; the command row names the target, and the source
  and its revision too, so each order's ledger lists it. Either order part-paid is refused, and so is a source holding
  a tax invoice request (B14a, `tax_invoice_exists`); the target's request stays.
- **Lines merge** into a like unsent line while no payment or split has started; after that, never.
- **A split is one record on the order** (B10), its parts fixed when set (C8). It changes until the order holds a
  payment, then it is locked as the lines are. A payment names its part and is never refused for it (flagged). A
  payment paid back at the checkout frees the lock once the order holds no money.
- **A member is one record on the order** (B11), linked by command, never personal data in the document. Linking
  after payment is allowed until the closing business day closes. Events to the CDP are built from the order after
  each command and queued in its transaction.

## Security

- **The device token is the credential.** 40 random bytes, shown once at pairing, kept by the server as SHA-256,
  revocable at once (revoking the device, or deactivating its counter or outlet), kept on the tablet in encrypted
  storage. The server trusts a signed-in device's account of which staff member did what; a command by a staff member
  the Tenant does not have is refused, by one since deactivated or of another outlet is flagged.
- **A PIN attributes actions and locks the screen; it is not a strong secret.** PIN hashes (bcrypt) are on every tablet
  of the outlet so staff sign in offline; whoever has a tablet's storage can recover a PIN offline, which is accepted
  because that storage is already the stronger credential. Approvals carry the approver, checked on the device by PIN
  and on the server by role.
- **Isolation.** A device reads and writes only its Tenant and outlet: an order of another outlet or Tenant is answered
  as not found; device-made IDs taken anywhere cannot be reused; the feed and its cursors are per outlet.
- **Pairing codes:** 8 characters (about 2⁴⁰), single use, 10 minutes, hashed at rest, throttled, and wrong, used and
  expired codes answer alike.
- **E-receipt tokens are made by the device** (B6): 128 random bits from the platform's secure generator, sent with
  `OrderCompleted`, and with a split's `PaymentTaken` for the part's receipt (B10), so the receipt's QR prints
  offline. The token is the only key to `GET /r/{token}` (no sign-in, not indexed, throttled per address); a device is
  already trusted with its Tenant's orders, and a token another order or payment has is flagged and dropped, never
  shared. An order's token shows only a paid order's receipt; a payment's shows that payment's.
- **An email receipt's address is kept only until the mail is sent** (B6, PDPA): never in the order's document, the
  feed or the stored command; encrypted at rest, and cleared once sent or failed for good.
- **A tax invoice's buyer is kept only in `tax_invoices`, encrypted** (B14a): name, TIN, registration, SST number,
  email, phone and address, for 7 years after the end of the year of issue (a withdrawn request's for 30 days); never
  in the order document, the feed, the stored command, CDP events, the pipeline or logs.
- **Each service reads the POS as its own Keycloak client** (audience `pos-api`), one for every Tenant, naming the
  Tenant in `Genie-Tenant-Id`, and each opens only its own API: `backoffice` `/api/admin/v1` (B3a), `data-pipeline`
  `/api/pipeline/v1` (B13a).

## Considered options

- **The server as the only writer (devices call it per change).** Rejected: a till must sell offline (C1).
- **Send whole order documents up and merge them (last write wins, or CRDTs).** Rejected: a document says what an order
  became, not what was done or by whom, so approvals, voids and payments could not be checked or audited, and two
  devices' edits to one order would silently overwrite each other.
- **Let the server correct the device (rewrite prices and totals).** Rejected: the customer has already seen and paid
  the device's figures; the server flags instead, and the Back Office decides.
- **Order numbers from the server.** Rejected: offline tills could not number orders. Per-counter sequences with one
  device per counter need nothing from the server.
- **A timestamp cursor for the feed.** Rejected: commits do not land in timestamp order, so a reader could miss a
  change; a gapless per-outlet number taken under a lock cannot.
- **Practice orders on the server, in their own ledger** (B15, reversed by B15r): an audit of what was rung in
  training, but the user decided practice stays on the tablet and can be cleared.

## Consequences

- Each later slice adds its commands the same way: a command class in `CommandTypes`, a payload schema, the reducer's
  handling, and shared cases (B6 payments and discounts, B7 business days and drawers, B8 refunds and voids, B9 tables,
  rounds and leases, B12 delivery).
- The server keeps every command it took, accepted or rejected, as sent (but for an email receipt's address): the audit
  log of what each device did.
- A sale rung in training mode never reaches the server: the session (who, when, approved by whom) is all it records
  of practice (B15r).
- Each cash payment is rounded to 5 sen on its own (B6): a payment's `amount` is the exact part of the bill it settles
  and its `rounding` is the device's, checked and flagged, so mixed tenders settle the bill to the sen and only the
  cash is rounded.
- Order numbers start at 1 each business day, per counter (B7); a duplicate on the same day is flagged.
- The close is the one action that needs the network: a till offline at the end of the day trades on and closes the
  day when it is back, or another device closes it; its late records go in a supplementary Z-report.
- A device away more than 14 days starts again from a snapshot, after sending its outbox.

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md): the POS is the record for orders.
- [ADR-041](041-discount-and-cash-vouchers.md): the order the bill's rules apply discounts in.
- [ADR-051](051-the-pos-is-built-in-genie-suite.md): Genie POS is built in genie-suite.
- [POS plan](../plans/pos/plan.md), Sync; the contracts in `apps/pos/resources/contracts/sync/`.

# Slice B5: sync and takeaway orders (ADR-050)

*The map for B5's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), "Sync: how a device works offline", C1, C7, the B5 row. Read first:*
- *`notes-B2.md` (the domain: `Line`, `LineMergeKey`, `OrderStatus`, `LineStatus`, `ModifierSelection`, `BillCalculator`, `RuleViolation`, and "What each later slice calls");*
- *`notes-B3b.md` (devices, `AuthenticateDevice`, `CurrentDevice`, `Role::can()`, staff, the security notes for ADR-050);*
- *`notes-B4.md` (the catalogue, `CatalogRevision`, `TerminalCatalog`, the catalogue's IDs and shapes).*

*Keep notes in `notes-B5.md`.*

## Goal

A device sells takeaway orders with or without a network, and every device of the outlet ends up seeing the same orders. Every change a device makes is a **command**. The device applies it locally at once and sends it later. The server applies the same commands with the same rules, and other devices catch up from a change feed.

B5 builds the protocol, which every later slice reuses (payments B6, the drawer B7, voids B8, tables B9, splits B10), and the takeaway order's commands:
- open an order;
- add lines, change a line (quantity, options, note, takeaway flag), remove an unsent line;
- the order note;
- hold, resume;
- cancel, with a reason (no manager PIN, inventory §4.3, §4.4, e13).

Read the inventory: §2 `order`, §3 `item`, `p08-type`, `p08-held`, `ordermenu4`, `cancel`, §4.3 Takeaway, §4.4 Held orders, §5 Status transitions and Identifiers.

## Decisions already made (record them in ADR-050; don't change them)

1. **The order logic is a pure reducer in `App\Domain`, tested by language-neutral cases.** Given an order state and a command, it returns the new state or a `RuleViolation`; there is no Illuminate (the arch test).
   - Its worked cases go in `resources/contracts/sync/cases/*.json`: a starting state, a list of commands, and the resulting order document or the error code. B2's runner pattern and README are the model.
   - The Android app's Dart copy (T4, `pos_rules`) runs the same cases, so a device and the server can't disagree on what a command does.
   - The server's database writes come after the reducer's answer.
2. **The command envelope, the same for every command:**
   - `command_id` (UUIDv7, made on the device);
   - `sequence` (per device, from 1, no gaps);
   - `type`;
   - `occurred_at` (the device's clock, RFC 3339 with an offset; `GET /time` exists for skew);
   - `staff_id` (who did it, signed in by PIN on the device);
   - `approval` (nullable `{staff_id, permission}`, for later slices' gated actions);
   - `payload`.
   
   Records are named by IDs the device makes (UUIDv7 for orders and lines).
3. **`POST /api/terminal/v1/sync/commands` takes a batch** (at most 100, in sequence order) and applies each command in its own transaction, in order. Its answer is per command:
   - `accepted`;
   - `duplicate`: a `command_id` already applied answers as it did the first time; the same sequence with a different `command_id` is a 409-style `sequence_conflict` for that command;
   - `rejected`, with a `code`.
   
   A gap in the sequence stops the batch at the gap (`sequence_gap`, with the server's `next_sequence`), and the device resends from there. **A rejected command still uses its sequence number**, so one bad command never blocks a device's outbox. The device then takes the server's state for that order from the feed.
   
   The device's last applied sequence lives on `devices`. No `Idempotency-Key` header: `command_id` is the key.
4. **Flag, don't refuse, what the till already did to a customer.** The server refuses only what it can't apply:
   - malformed;
   - an unknown or another outlet's order;
   - an illegal transition by B2's state machines;
   - a line or item that doesn't exist;
   - a command for a cancelled or completed order.
   
   Anything that happened at the till but disagrees with what the server knows is **applied and flagged** on the order. Each flag has a code, a detail and the command it came from. Examples:
   - a price that differs from the catalogue's (the device sold from an older catalogue);
   - the device's totals differing from `BillCalculator`'s;
   - an item since marked unavailable;
   - staff since deactivated;
   - a duplicate order number.
   
   Flags are for later reports, not errors.
5. **The device's figures are kept, and the server's are checked against them.** A line stores what the device charged: the unit price and each option's name and price, as sold. Commands that change the bill carry the device's resulting bill (subtotal, service charge, SST, rounding, total in sen). The server recomputes with `BillCalculator` from the stored lines and the outlet's settings, and flags any difference. It never rewrites the device's figures.
6. **The change feed has no gaps, in order, per outlet.** Every applied command writes change rows in its transaction: the full document of each record it touched (the order, with its lines), stamped with a per-outlet change number.
   - A reader must never skip a change that commits later with a lower number. Assign the number from a per-outlet counter row locked in the same transaction, so commits per outlet are in number order. An outlet's write volume makes that lock cheap.
   - `GET /api/terminal/v1/sync/changes?cursor=` answers changes after the cursor, at most N, with `next_cursor` and `has_more`. The cursor is opaque.
   - With no cursor, the answer is a snapshot of the outlet's open orders (held ones included) and a cursor at the head, so a newly paired device starts there.
   - Each answer also carries the outlet's catalogue `version` or revision, so the device knows when to fetch `GET /catalog` again.
   - Old change rows are pruned after a retention period (pick one, and record what a device that was away longer must do: start from a snapshot).
7. **Order numbers are made on the device, per counter, and the server never refuses a duplicate.**
   - A counter has at most one active device. Pairing a counter that has an active device is refused until the Back Office revokes the old one (this changes B3b's pairing: update its tests and notes).
   - The device numbers its orders from the counter's sequence. `GET device` and the pairing answer give the counter's last number the server knows, so a replaced tablet continues the sequence.
   - Display form: take it from the prototype (`T-0421`) and the outlet's `order_number_prefix` (B4). Record the format.
   - Whether numbers restart each business day is B7's call: leave a note.
8. **Not in B5:**
   - discounts on an order (B6, with checkout);
   - payments and completing (B6);
   - tables, rounds and leases (B9);
   - live broadcasting over Reverb (B9);
   - approvals beyond carrying the field: record the rule for B6–B8. The approver's role must hold the permission. If not, the command is applied and flagged, since the device's PIN check already happened.

## Build

- **Domain (`App\Domain\Order` and `App\Domain\Sync`):**
  - the order state;
  - the commands as typed objects parsed from the envelope's payload;
  - the reducer;
  - the command result.
  
  Use B2's `Line`, `LineMergeKey` and `canMergeWith` (merge unsent lines while the order has no payment or split), `ModifierSelection` for option validation, and the state machines.
- **Persistence:**
  - `orders` (device-made `id`, outlet, counter, device, number, type, status, note, held flag, the device's bill, the server's bill, timestamps from `occurred_at`);
  - `order_lines` (as sold: item ID and code, name, unit price, options with names and prices, quantity, note, takeaway flag, status);
  - `order_flags`;
  - `commands` (the envelope, status, code, received_at; unique `command_id` and `(device_id, sequence)`);
  - `changes` and the per-outlet counter.
  
  All `BelongsToTenant`; money in sen.
- **HTTP:** the two endpoints on the `device` middleware group, documented in OpenAPI. The command payloads also go in JSON Schemas under `resources/contracts/sync/` (one per command type, plus the envelope), so T4 can generate or check against them. `RuleViolation` is mapped in `Problems` where it surfaces outside a batch (notes-B2: 422 with `errorCode()`).
- **ADR-050**, `docs/adr/050-<slug>.md`, in the repo's ADR form (look at 047). It covers:
  - the catalogue down;
  - commands up;
  - the reducer shared with the device;
  - the change feed;
  - IDs and numbers;
  - flags;
  - conflicts (the plan's list, with leases named as B9's);
  - security (from notes-B3b).
  
  Link it from the plan's Sync section.

## Tests

- **Reducer:** each command's accepted and rejected cases, by fixtures (runner pattern from B2's `RuleFixturesTest`). Include:
  - merge on add;
  - no change after cancel;
  - hold then resume;
  - removing a line that doesn't exist;
  - option validation failing.
- **Sync endpoint:**
  - a batch applied in order;
  - a duplicate answered as the first time;
  - a sequence conflict;
  - a gap stopping the batch;
  - a rejected command using its sequence;
  - another device's outlet refused (404-style rejection);
  - Tenant isolation;
  - a 101-command batch refused.
- **Flags:** a stale price, a totals mismatch, a duplicate number. Each is applied and flagged.
- **Change feed:**
  - snapshot then incremental;
  - paging;
  - two devices of one outlet seeing each other's orders;
  - another outlet's never seen;
  - the catalogue version in the answer changing after a catalogue write.
- **Pairing:** refused for a counter with an active device; allowed after revoking it; the counter's last number in the answers.

## Checks before handing back

- `composer test` in `apps/pos` passes; `vendor/bin/pint --test` is clean.
- Both OpenAPI documents are exported again (the README says how; the export runs against the worktree's test database).
- `git status` lists only `apps/pos/**`, `docs/adr/050-*.md`, `docs/plans/pos/notes-B5.md`, and, if you link ADR-050, `docs/plans/pos/plan.md`'s Sync section.

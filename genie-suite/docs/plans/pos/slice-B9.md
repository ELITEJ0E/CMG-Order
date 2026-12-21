# Slice B9: tables and dine-in

*The map for B9's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), the B9 row, C1 and C4. Read first:*
- *`docs/adr/050-*.md`: "refuse only what cannot be applied", the device's figures stand, "Kitchen rounds only append", "Unsent lines belong to the device that holds the table", and Reverb only nudging devices;*
- *`notes-B5.md` ("How a later slice adds a command", the sync helpers in `tests/Pest.php`);*
- *`notes-B2.md` (`BillCalculator`, `LineStatus` and `TableStatus`, the e21 and e34 figures);*
- *`notes-B4.md` (the floor facts, `FloorBoard`, `CatalogRevision::batch()`, and the Table model raising the revision);*
- *`notes-B6.md` (a payment fixes the lines), `notes-B7.md` (lock order, `orders_cleared`), `notes-B8.md` ("For later slices": migration 000009's document update, `OrderVoided`, history).*

*Keep notes in `notes-B9.md`. After a compaction, read it and this map before any code.*

## Goal

A waiter seats a table, adds lines, and sends them to the kitchen in rounds. They flip a line to takeaway, print the bill (the table shows Bill), and a manager voids a sent line. They move or merge tables, and pay, which frees the table. Two devices on the same floor stay out of each other's unsent lines through a short table lease. A manager saves the floor layout from the till. Devices hear about changes at once through Reverb instead of waiting for their next poll.

The prototype (inventory, and screens in `reference/screens/`):
- **§2, rows 2, 2a, 2b, 3 and 4:**
  - the floor board: tiles show amount, guests, time seated, 1h+ in crimson, and the Bill badge; area tabs show counts;
  - the table ticket, with rounds and their times.
- **§3 dialogs:**
  - `p80-pick` (b29): free tables only; the unsent items go to the table picked;
  - `p08-type` (b33, c12): "all items to takeaway", `p80-alltk`;
  - `p08-sent` (b31): Serving option, Void item;
  - `ordermenu4` (b37): Print bill, Move table, Clear new items, Cancel order;
  - `approve` (b35): void reasons and the manager's PIN;
  - `p30-area` (b16).
- **§4.2** dine-in, **§4.5** move and merge, **§4.6** the floor editor, **§4.11** approvals, **§4.12** a sent line's void needs a reason and a PIN.
- **§5:** the table record `[no, state, guests, amt, since, cap, dur]`, the round key, and money rule 4 (service charge on dine-in lines only).
- **Screens:** b01–b17 and b21–b37, plus e21 (T3 with a takeaway line: RM188.72, cash 188.70).
  - b18–b20 (QR tables) are B12's.
  - b01: the floor board; b02: the T3 ticket with a "New, not sent" line, a "Sent to kitchen 2:05 pm" round and a "Served" round; b31: the sent-line dialog; b35: void approval; b37: the order menu.

This slice is the server side. The app side (the floor board, the ticket, rounds, move and merge, the floor editor) is **T9**.

## Calls already made (with why)

- **A table's state is derived, not stored.** The feed carries orders, never a `table` record:
  - free: no open dine-in order on it;
  - billed: every open order on it has `bill_printed_at`;
  - seated: otherwise.

  Why: one record per fact, no dual write for an offline device to get out of step with. The catalogue gives a table's place, the orders give its state, and the lease endpoint gives who holds it. `TableStatus` (B2) stays as the app's state machine.
- **Guests default to the table's seats.** The prototype has no guest prompt: `commit30` takes `t[5]`. `guests` is in the payload, so a later prompt needs no contract change. Editing guests is not in B9.
- **The service charge rule is settled by B2's `BillCalculator`, with no new code.** It already covers each edge (`OrderType::isTakeaway`, `app/Domain/Order/OrderType.php` 24–27; `BillCalculator::calculate` 36–40):
  - service charge on dine-in charged lines only;
  - a line flipped to takeaway pays none;
  - an order whose lines are all takeaway pays none;
  - voided lines are off the bill;
  - SST is charged on net plus service charge, takeaway lines included (C4);
  - the outlet's `Charges` settings rule.

  `rules/bill.json` has the cases already: e21, e24, "a voided line is not on the bill", and "a dine-in bill discount with a takeaway line". B9's reducer cases reuse those figures.
- **Voiding a line drops the item discount pinned to it.** Otherwise `BillCalculator::targetLine` (145–164) would move that discount to another line of its category. The discount was for that unit.
- **Print bill marks the table, it doesn't lock it.** B2's `TableStatus` is billed→seated, and the plan says "B9 sets the table's Bill state":
  - any command that changes the bill clears `bill_printed_at`, so the table is seated again;
  - a reprint is allowed;
  - printing with unsent lines is allowed (the prototype offers Print bill in ⋯ when unsent lines exist).

  The printout itself is T12's.
- **Seating a takeaway ticket (`p80-pickt`) converts that order in place.**
  - The order keeps its ID, its number and its lines; its type becomes `dine_in`.
  - The prototype instead blanks the ticket and keeps its number for the next order. Reusing a number would raise `number_duplicate`.
  - So the next takeaway takes the next number. T9 records this in its deviations.
- **Leases are online only and advisory:**
  - a command is never refused or flagged for a lease, since commands arrive late from offline devices;
  - a lease lasts **120 s**, `config('pos.table_lease_seconds')`;
  - a device renews it every 30 s while the ticket is open, and releases it on leaving.

  Why 120 s: "short" in ADR-050, and long enough to ride out a renewal lost on wifi. A crashed tablet frees the table within two minutes. Online, others hear of a change through Reverb at once. C1 already makes tables shared between devices wait for the network.
- **Merge is one command over two orders in one transaction.** Two commands (close the source, add to the target) could half-apply. The merged-away source gets a new final status, `merged`.
- **A cancel with sent lines is applied and flagged `sent_lines_cancelled`, not refused.** ADR-050: the till already did it. The app should send `OrderVoided` with a manager's approval instead.
  - `OrderVoided` stays as B8 made it, with no "something was sent" check. An approved void of a ticket with nothing sent harms nothing.
- **A dine-in order cannot be held.** The prototype offers Hold for walk-in orders only (§4.4). `OrderHeld` on a dine-in order is refused `order_at_table`. Nothing can seat a held order (`OrderSeated` needs it open), so no offline path reaches it.
- **Reverb's dev port is :8085.** It is free in the plan's port list, and Reverb's default 8080 is taken by staging compose. Tell the coordinator, who adds it to plan.md's ports.

## Commands (the B5 recipe; ADR-050's rule: refuse only what can't apply, flag what the till did)

Each new command follows `notes-B5.md`'s recipe:
1. A class in `app/Domain/Order/Commands/`.
2. An entry in `CommandTypes::COMMANDS` (`app/Domain/Sync/CommandTypes.php` 39–64).
3. `resources/contracts/sync/commands/<Type>.schema.json`.
4. A branch in `OrderReducer`.
5. Codes in `RejectionCode` and `FlagCode`, with their README rows.

None of B9's commands is dated: none closes a sale into a business day.

Where each goes in `OrderReducer` (`app/Domain/Order/OrderReducer.php`):
- **`change()` (112–125)** gets `OrderHeld`'s at-table check.
- **`changeTicket()` (173–196), before `assertNoPayment`:** `RoundSent`, `BillPrinted` and `OrderMoved`. These change no figures, so a part-paid table can still send, print and move.
- **`changeTicket()`, after `assertNoPayment`, then `billed()`:** `LineVoided`, `LinesTakeawaySet` and `OrderSeated`.
- **`OrdersMerged`:** a new public method (below), not `apply`.

| Command | Payload | Effect | Refused | Flagged |
|---|---|---|---|---|
| `OrderOpened` (widened) | `type` gains `dine_in`; `table_id` (uuid, required for dine-in, absent otherwise), `guests` (1–99, required for dine-in) | as today, plus `table_id`, `guests` and `seated_at` = `occurred_at` | `table_not_found` (not the outlet's table); `invalid_command` (dine-in with no table, or a takeaway with one) | `table_inactive`; `table_occupied {table_id, order_id}` (another open order is on it: two devices seated it offline) |
| `OrderSeated` | `order_id, table_id, guests, bill` | a takeaway order goes to a table: type `dine_in`, `table_id`, `guests`, `seated_at` = `occurred_at`; then `billed()` (the service charge now applies) | `order_at_table` (it has a table already); `order_has_payment`; `table_not_found` | `table_inactive`, `table_occupied`, `bill_differs` |
| `RoundSent` | `order_id, round_id` (uuid), `line_ids` (1+) | each line goes unsent→sent with `round_id`; the order's `rounds` gains `{id, sent_at, sent_by, device_id}`; clears nothing (the bill is unchanged) | `order_not_dine_in`; `round_exists`; `line_not_found`; `line_already_sent` (a line not unsent) | none |
| `LineVoided` | `order_id, line_id, reason` (1–200), `bill` | a sent or served line becomes `voided` with `void_reason`; the item discount pinned to it is removed; `billed()` | `line_not_found`; `line_not_sent` (an unsent line is removed with `LinesRemoved` instead); `illegal_transition` (voided already: `LineStatus`); `order_has_payment` | `approval_missing` (`void_sent_line`, through `StaffChecks::approvalMissing`), `bill_differs` |
| `LinesTakeawaySet` | `order_id, line_ids` (1+), `takeaway` (bool), `bill` | sets `takeaway` on unsent and sent lines (`p80-tk`, `p80-alltk`); never merges lines; `billed()` | `order_not_dine_in`; `line_not_found`; `line_voided`; `order_has_payment` | `bill_differs` |
| `BillPrinted` | `order_id` | `bill_printed_at` = `occurred_at`, `bill_printed_by` = staff; a reprint overwrites them | `order_not_dine_in` | none |
| `OrderMoved` | `order_id, table_id` | `table_id` changes; guests, `seated_at`, rounds and Bill state are kept (prototype `go30`); a move to its own table changes nothing but the revision | `order_not_dine_in`; `table_not_found` | `table_inactive`, `table_occupied` |
| `OrdersMerged` | `order_id` (the target: the second table picked), `source_order_id`, `bill` | see below | see below | `bill_differs` (on the target) |

Clearing the printed bill: every command that runs `billed()` sets `bill_printed_at` and `bill_printed_by` to null. That covers `LinesAdded`, `LineChanged`, `LinesRemoved`, `LineVoided`, `LinesTakeawaySet`, discounts, `OrderSeated` and the merge's target. Do it once, in `billed()` (308–331).

**`OrdersMerged`:**
- **Both orders** must be open and dine-in:
  - closed: `order_closed`;
  - held: `order_not_open`;
  - otherwise: `order_not_dine_in`;
  - the same order twice: `merge_same_order`;
  - either has a payment: `order_has_payment`.
- **The target gets the source's:**
  - lines, keeping their IDs, statuses and round IDs; a line ID the target has already is `line_exists`;
  - rounds, the two lists kept in `sent_at` order;
  - discounts. B2's `one_bill_discount_per_order` and `discount_applied_twice` refuse a clash; the app asks to remove one first.
- **On the target:** guests are summed; `seated_at` takes the earlier of the two; notes are joined with a newline (an allergy note must not be lost); `bill_printed_at` is cleared; then `billed()`.
- **The source** becomes status `merged`, with `merged_into` = the target and `lines` and `discounts` empty. Its bill is zero, and `closed_at` and `closed_by` are set; `closed_business_date` stays null, since it is no sale, so it is not in Z counts. The ledger keeps what it had.
- **`OrderStatus::Merged`** (`app/Domain/Order/OrderStatus.php`): open→merged only, and `isFinal()` includes it. Update `rules/transitions.json` ("every pair of states": add the merged rows), `order.schema.json`'s enum, and `OrderHistory::statuses`.
- **Reducer:** add `OrderReducer::merge(Order $into, Order $from, CommandEnvelope $envelope, OrdersMerged $command, OrderContext $context): array{0: Order, 1: Order}`.
- **Processor:**
  - `CommandProcessor::take` (119–172) routes `OrdersMerged` to a new `merged()` beside `order()` (182–215);
  - it locks both orders through `$this->orders->lockForUpdate` in ascending ID order. The lock order becomes device → orders by ID → day → drawer: update the class docblock (around line 55);
  - it appends two feed changes (`ChangeFeed::ORDER`, one per order) and saves both through `OrderStore::save`;
  - the command row's `order_id` is the target.

**`OrderCancelled`** (`cancel`, 128–140): when the order has sent or served lines that aren't voided, apply it and flag `sent_lines_cancelled {line_ids}`.

**`LinesAdded`** (`added`, 267–280): check that a new line merges only into an **unsent** line (`unsentLine`, 796–806). A sent line never takes a new unit, because rounds only append. Add a case even if it already holds.

**`OrderHeld`** on a dine-in order: refused `order_at_table`.

**New codes:**
- **`RejectionCode`** (`app/Domain/Sync/RejectionCode.php`), each with a `message()`:
  - `table_not_found`, `order_not_dine_in`, `order_at_table`, `round_exists`, `line_not_sent`, `line_voided`, `merge_same_order`.
  - Update `line_already_sent`'s docblock: a sent line is voided with `LineVoided`.
- **`FlagCode`** (`app/Domain/Sync/FlagCode.php`): `table_occupied`, `table_inactive`, `sent_lines_cancelled`. Give each a `detail` row in the README's flag table (151–180).

**Context:**
- **`OrderContext`** (`app/Domain/Order/OrderContext.php`, after line 41) gains:
  - `table(string $id): ?CatalogTable`, a new `App\Domain\Table\CatalogTable(id, name, seats, active)`, active or not, the outlet's only;
  - `tableTaken(string $tableId, string $exceptOrderId): ?string`, the ID of another open order on the table.
- **`app/Sync/DatabaseContext.php`** answers them from the `tables` model (the device's outlet) and the `orders` projection (`status = open`, `table_id`).
- **`tests/Unit/Domain/Sync/CaseContext.php`** answers them from the case context:
  - a new `tables: [{id, name, seats, active}]`;
  - each `orders` entry (used at 115–125 and 169–177) gains `table_id` and `status` (default `open`).

## The order document and storage

**`Order`** (`app/Domain/Order/Order.php`; add to the constructor and to `with(...)`, 187–199):
- `?string $tableId`, `?int $guests`, `?DateTimeImmutable $seatedAt`;
- `list<Round> $rounds`, with a new `App\Domain\Order\Round(id, sentAt, sentBy, deviceId)`;
- `?DateTimeImmutable $billPrintedAt`, `?string $billPrintedBy`, `?string $mergedInto`.

**`OrderLine`** (`app/Domain/Order/OrderLine.php`):
- gains `?string $roundId` and `?string $voidReason`;
- add `sent(string $roundId)`, `voided(string $reason)` and `withTakeaway(bool)`;
- `with()` (70–86) keeps both new fields.

**`OrderDocument`** (`app/Domain/Order/OrderDocument.php`):
- `toArray` (30–137): add `table_id`, `guests`, `seated_at`, `rounds [{id, sent_at, sent_by, device_id}]`, `bill_printed_at`, `bill_printed_by` and `merged_into`; on each line add `round_id` and `void_reason`;
- `fromArray` (140+) reads them, strictly as it does today;
- `order.schema.json`: the same keys, all required (null or `[]` when unused), plus `merged` in the status enum.

**Migration `2026_12_10_000010_create_table_service.php`:**
- `orders`: `table_id` uuid nullable, `guests` smallint nullable, `seated_at`, `bill_printed_at`, `merged_into` uuid nullable;
- a partial index on `(outlet_id, table_id) WHERE status = 'open'`, for `tableTaken`;
- `order_lines`: `round_id` uuid nullable, `void_reason` string(200) nullable;
- `table_leases`: `table_id` uuid primary key, `tenant_id`, `outlet_id`, `device_id`, `staff_id` nullable, `acquired_at`, `expires_at`; index `(outlet_id, expires_at)`;
- update every stored document, as 000009 does at lines 89 and 96: `document || jsonb_build_object(...)` with the order keys, and each line's two keys through `jsonb_agg` over `document->'lines'`. Give it a `down()` that strips them.

**`OrderStore::save`** (`app/Sync/OrderStore.php` 47–128) writes the new projection columns, and `lineRow` (131–158) writes the two new line columns.

**`OrderHistory`** (`app/Orders/OrderHistory.php`):
- `items()` (145+) gains `table_name`, from `tables` by `table_id`;
- `detail()`'s ledger query (108–112) also takes the `OrdersMerged` commands whose payload names the order as `source_order_id`, so a merged-away order's history shows the merge.

**The snapshot** (`ChangeFeed::snapshot`) already carries every open and held order. Table orders need nothing more.

## HTTP (routes in `routes/terminal.php`, the `device` group, 26–49)

**Controllers** read the device at call time (a `CurrentDevice $device` parameter), never through the constructor. Problems are `ApiProblem` with `#[RespondsWithProblem]`.

**Table leases**, in `app/Http/Terminal/TableLeaseController.php` with an `App\Tables\TableLeases` service:
- `PUT tables/{table}/lease`, body `{staff_id}`:
  - takes or renews the lease in one statement: `INSERT … ON CONFLICT (table_id) DO UPDATE … WHERE table_leases.device_id = :device OR table_leases.expires_at < now()`;
  - 200 `{table_id, device_id, counter_name, staff_id, staff_name, expires_at}`;
  - 409 `table_leased`, with the same fields for the holder;
  - 404 for a table not of the outlet.
  - PUT needs no `Idempotency-Key`.
- `DELETE tables/{table}/lease`: 204, the holder's only. Another device's lease is left, still 204.
- `GET tables/leases`: the outlet's live leases (`expires_at > now()`). Expired rows are ignored, and overwritten on the next take.
- Each change broadcasts `TableLeasesChanged` (below).

**The floor layout**, in `app/Http/Terminal/FloorController.php` with `App\Catalog\FloorLayout`: `PUT floor`. The editor's Save sends the whole floor (§4.6).
- **Body:**
  - `{staff_id, approval|null, floor_version, areas: [{id|null, name, tables: [{id|null, name, seats, shape, x, y, rotation}]}]}`;
  - order in the lists is the `sort`;
  - an area or table with an ID is the outlet's; one with none is new;
  - one the outlet has but the body leaves out is deactivated (`active = false`, as the admin `TableController::destroy` does).
- **The manager:** `staff_id` holds `edit_floor_plan`, or `approval` is a manager's PIN for it. Otherwise 403 `manager_approval_required`.
  - Move `ZReports::assertManager` (`app/Reports/ZReports.php` 150–172) into `App\Staff\ManagerApproval::assert(string $outletId, string $staffId, ?Approval $approval, Permission $permission, string $message)`, and call it from both.
  - Validate `approval` as `BusinessDayController::close` does (`app/Http/Terminal/BusinessDayController.php` 73–96).
- **`floor_version`:** a stale one is 409 `floor_changed`.
  - It is a new key in the catalogue document: the SHA-256 of its `areas` section. Not the catalogue's version, which moves on any menu edit.
  - Add it in `TerminalCatalog` (`app/Catalog/TerminalCatalog.php`) and `CatalogResource`, and raise `TerminalCatalog::SHAPE` (line 28) to 2.
- **422** for: a name used twice in the outlet (tables, or areas); seats outside 1–`Table::MAX_SEATS`; `FloorBoard::problems($shape, $x, $y, $rotation)` returning any; an ID not of the outlet.
- **409 `table_in_use`** when a table left out has an open order. Move the order first.
- **Writes** go through the `Area` and `Table` models inside `CatalogRevision::batch()`, so the revision rises once, in one transaction.
- **200:** `{floor_version, catalog_version, areas}`, as the catalogue gives them.

**Broadcasting auth:** `POST broadcasting/auth` (`->withoutMiddleware(RequireIdempotencyKey::class)`, as `sync/commands` at line 34).
- Body: `socket_id`, `channel_name`.
- It answers only for `private-outlet.{the device's outlet id}`, and 403 otherwise.
- It signs with the Reverb connection's Pusher client: `Broadcast::connection('reverb')->getPusher()->authorizeChannel($channel, $socketId)`. Check the exact call against the installed version.
- Laravel's session-based `Broadcast::routes()` is not used.

Refresh the OpenAPI exports (Scramble) for every new route.

## Reverb (the outlet channel)

**Setup:**
- `composer require laravel/reverb`; publish `config/reverb.php` and `config/broadcasting.php` (`php artisan reverb:install`, keeping only the server parts: no JS);
- `.env.example`: `BROADCAST_CONNECTION=reverb` (now `log`, line 44), `REVERB_PORT=8085`;
- `phpunit.xml` already has `BROADCAST_CONNECTION=null` (line 29);
- `composer.json`'s `dev` script (51–54) gains `php artisan reverb:start --port=8085` as a fourth `concurrently` process, with its name and colour;
- `apps/pos/README.md` lists the port.

**Channel:** private `outlet.{outletId}`. Devices subscribe with the Pusher protocol.

**Events** (`ShouldBroadcastNow`, so no queue worker is needed). Each says only "read again", as ADR-050 says:
- `FeedAdvanced`, `broadcastAs` `feed.advanced`: `{head, catalog_version}`;
- `TableLeasesChanged`, `tables.leases`: `{}`. The device GETs the leases.

**When `feed.advanced` goes:** a request-scoped `App\Sync\FeedNotifier` (registered `scoped`) collects outlet IDs.
- `ChangeFeed::append` (45–64) and `CatalogRevision::touchOutlet` (40+) mark the outlet.
- A terminating callback (`app()->terminating`) broadcasts once per outlet, after every transaction has committed. A batch of 100 commands is one broadcast.
- A failed broadcast (Reverb down) is caught and `report()`ed, never failing the request. Devices still poll.

Staging's Reverb process is not in B9: note it in `notes-B9.md` for the deploy slice.

## Contracts and shared cases

**`resources/contracts/sync/`:**
- `commands/`: `OrderSeated`, `RoundSent`, `LineVoided`, `LinesTakeawaySet`, `BillPrinted`, `OrderMoved` and `OrdersMerged` `.schema.json`; `OrderOpened.schema.json` widened (the `type` enum, `table_id`, `guests`, an `if`/`then` for dine-in).
- `PayloadReader` in `OrderOpened::fromPayload` (line 32): `oneOf('type', [OrderType::Takeaway->value, OrderType::DineIn->value])`, then the table fields.
- `order.schema.json`: the new keys and status.
- **README:**
  - the command table (50–75);
  - the refusal table (113–146) and the flag table (151–180);
  - the case format (184–208), which gains `record: "order_merge"`: `state` and `expected` are `{into, from}`, each an order document;
  - the file table (213–226).
- **New case files**, each added to `SyncCases::FILES` (`tests/Unit/Domain/Sync/SyncCases.php` line 38):
  - **`tables.json`** covers seating:
    - opening dine-in, with and without a table;
    - `table_not_found`, and the `table_inactive` and `table_occupied` flags;
    - `OrderSeated` from a takeaway, with e21-style figures;
    - `OrderMoved`, which keeps the Bill state;
    - `BillPrinted`, and the next `LinesAdded` clearing it;
    - `OrderHeld` refused at a table.
  - **`rounds.json`** covers rounds and voids:
    - `RoundSent`, and a second round;
    - `round_exists`, and `line_already_sent`;
    - `LinesAdded` not merging into a sent line;
    - `LineChanged` and `LinesRemoved` on a sent line refused;
    - `LineVoided` with and without approval, on an unsent line (`line_not_sent`), and on a line with a pinned item discount;
    - `LinesTakeawaySet` on sent and unsent lines, with e21's RM188.72;
    - a cancel with sent lines flagged.
  - **`merge.json`** has `record: "order_merge"`:
    - a plain merge (guests, `seated_at`, notes, rounds);
    - a payment on either side;
    - two bill discounts;
    - a held source; the same order twice;
    - a line-ID clash.
- **`SyncCases`:**
  - `SCHEMAS` (41–46) gains `order_merge`, validating `into` and `from` each against `order.schema.json`;
  - `run` (79–99) and `documents` (116+) handle the pair by calling `OrderReducer::merge`.
- **`rules/transitions.json`:** the `merged` rows.
- **`rules/permissions.json`:** check that `void_sent_line` and `edit_floor_plan` are in the roles the prototype gives them (B3b).

## Tests

- **Shared cases:** run through `ReducerCasesTest.php` (one dataset per file) and `SyncContractsTest.php` (the README lists exactly the files and command types: lines 78–85).
- **`tests/Feature/Terminal/TableTest.php`**, end to end through `sendCommands()` and `readChanges()`:
  - seat, round, void and pay; the table's order leaves the open list and `orders_cleared` passes;
  - move; merge, with both orders' changes on the feed and the source's history showing the merge;
  - a takeaway seated;
  - two devices seating one table offline (flagged, both kept).
- **Helpers in `tests/Pest.php`:**
  - `dineInWith(int $sequence, string $orderId, string $tableId, array $lines, int $guests = 4, ?array $bill = null)` beside `openWith` (297–306);
  - `dineInBill(int $gross, int $takeawayGross = 0)` beside `takeawayBill` (289–295): 10 % service charge on the dine-in part, then 6 % SST on all, half-up as `BillCalculator`;
  - `floorTable(Outlet $outlet, string $name = 'T3', int $seats = 4): Table`.
- **`tests/Feature/Terminal/LeaseTest.php`:**
  - take, renew, 409 for another device, takeover after expiry (`$this->travel(121)->seconds()`), release;
  - another outlet's table is 404;
  - the list shows live leases only;
  - `TableLeasesChanged` is dispatched (`Event::fake`).
- **`tests/Feature/Terminal/FloorTest.php`** (the admin one is `tests/Feature/Admin/FloorTest.php`; don't mix them):
  - save with and without a manager;
  - a stale `floor_version`;
  - a duplicate name; an off-board place;
  - a removed table that has an open order;
  - the catalogue revision rising once, and the new `floor_version` in `GET catalog`.
- **Broadcasting** (`tests/Feature/Terminal/BroadcastTest.php`):
  - the auth route signs its own outlet's channel and refuses another;
  - one `FeedAdvanced` per batch and outlet (`Event::fake([FeedAdvanced::class])`);
  - a failing broadcaster does not fail the sync.
- **`OrderHistoryTest`:** `table_name` on the list, and the `merged` status filter.
- **`SchemaTest`:** the new columns and the stored-document update (an order saved before 000010 reads back).

## Not in B9

- **The app** (T9): the floor board, the ticket, rounds, the move and merge flows, the editor, and the Reverb client.
- **Printing** the bill or the kitchen ticket, and telling the kitchen that a sent line went takeaway (T12; inventory Q4).
- **Served lines,** the Queue and Ready (B12); QR pay-later tables b18–b20 (B12, which needs the genie-backoffice feed contract).
- **Split bills** and changing a part-paid order with `change_part_paid_order` (B10).
- **A member on a table,** and what happens to two members on a merge (B11).
- **Editing the guest count**; taking over a lease another device holds; a lease on banquet groups.
- **Staging's Reverb deploy,** and nudging every outlet on a Tenant-wide catalogue change (`CatalogRevision::touchTenant`).

## For later slices (put in `notes-B9.md`)

- **T9's Dart `pos_rules`:**
  - mirror the seven commands, the new codes, `merged`, the order-merge case record, and the derived table state;
  - treat a missing document key as empty, as B8 said.
- **B10:** split works on a table's order; `OrderSeated` and `OrdersMerged` refuse a part-paid order.
- **B12:** Ready marks lines `served` (`LineStatus` sent→served) by round, and `LineVoided` already accepts a served line.
- **Reports:** voided lines are on the order with `void_reason`, for a voids report.
- **The lock order** is now device → orders by ID → day → drawer.

## Checks before handing back

- `composer test` passes; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed.
- `git status` lists only:
  - `apps/pos/**`;
  - `docs/plans/pos/notes-B9.md`;
  - `docs/adr/050-*.md`, if a protocol rule changes. The derived table state and the order-merge record are worth a line there.
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on `genie_pos_testing_pos`, message the coordinator before your **first** test run ("B9: ready to run tests") and wait for the go-ahead.
- **Running Reverb or the dev server touches shared ports.** Tell the coordinator before starting either; the tests need neither.
- Another worker may be building `apps/pos-terminal`: don't touch it, or `docs/plans/pos/plan.md`. Leave the untracked `apps/pos/CONTEXT.md` alone.
- Commit message for the coordinator: `feat(pos): B9, tables and dine-in`.

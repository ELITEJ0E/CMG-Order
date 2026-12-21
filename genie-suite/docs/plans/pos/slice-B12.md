# Slice B12: the orders hub and channels

*The map for B12's workers. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), the B12 row, "Who owns what", "Prototype facts the build settles" and C1, C7. Read first:*
- *`docs/adr/050-*.md` ("refuse only what cannot be applied", "Kitchen rounds only append", the outlet change feed and its snapshot), ADR-018 ("Refinements": the POS owns every order from every channel; order-side modules, KDS and delivery platforms among them, go to the POS), ADR-029 (the Mini Program Backend owns mini program orders; d5, each producer reports only its own), ADR-047 (the Back Office, the `backoffice` service client);*
- *`notes-B4.md` (availability per own channel, `ItemAvailability::set()`, `CatalogRevision`, the `online_reject` reasons, `station` on items), `notes-B5.md` ("How a later slice adds a command"), `notes-B9.md` (rounds, `LineStatus`, `FeedNotifier`, the lock order), `notes-B11.md` ("For later slices": the POS never sends `channel: mini_program`);*
- *`resources/contracts/sync/README.md` (the command table 49–88, Tables 97–105, the refusals 177–230, the flags 232–270, the cases 272–326);*
- *`prototype-inventory.md` rows 8 (`online`), 9 (`pickup`), `online-detail`, `avail86`, row 4 (`qrsession`), §4.7 and §4.14; the screenshots `reference/screens/f01`, `f03`, `f09`, `f10`, `f14`, `f15`, `b18`–`b20`;*
- *for B12b only: the draft contract this map wrote, [`channels-contract-draft.md`](./channels-contract-draft.md) (moves to `apps/pos/resources/contracts/channels/README.md` once genie-backoffice agrees it, in B12b).*

*Keep notes in `notes-B12a.md` (and `notes-B12b.md` for the second part). After a compaction, read them and this map before any code.*

## The split: B12a, then B12b

B12 is two slices of different kinds. Build them in this order:

| | What | Depends on | Inventory |
|---|---|---|---|
| **B12a** | **The Queue, the kitchen and 86.** Kitchen rounds for every order type, each with a kitchen status (New, Preparing, Ready, Collected) moved by commands; Ready marks the round's lines Served; the feed's snapshot and the end of day see the kitchen; 86 per channel from the till | Nothing outside this repo | f03 (the POS's own cards), f14, the lock's kitchen KPI, g01's "Kitchen & pickup orders cleared" |
| **B12b** | **Channel orders.** Orders the Mini Program Backend sends (Incoming: accept, reject with a reason), their cards in the Queue, the feed back to the channel, 86 reaching the channel, and QR pay-later tables as decision 1 settles | The contract agreed with genie-backoffice, decisions 1 and 2, full-suite HITL 2 (which ID the Mini Program sends as the outlet) | f01, f03 (channel cards), f09, f10, f15, b18–b20 |

**Why this order.** B12a needs nothing from genie-backoffice, and three app slices wait on it: T6's takeaway Pay sends the kitchen round, T12 prints kitchen tickets from rounds, and T15's Queue and 86 screen read what B12a records. B12b needs a contract both repos agree on and two decisions; drafting it now (the file above) lets genie-backoffice review it while B12a is built. B12b's design reuses B12a's kitchen status unchanged, so nothing in B12a is redone.

## Goal

**B12a.** Every order the kitchen makes reaches the Queue as a round: a table's rounds as today (B9), and now a takeaway's, sent when it is paid. A round moves New → Preparing → Ready → Collected from any device at the outlet, by a sync command; Ready marks its lines Served (the plan's "No action marks a line Served; B12's Ready does"); Collected takes it off the board, with an Undo. A device that starts from a snapshot sees every round still in the kitchen, including a paid takeaway's. The day does not close with food still in the kitchen, unless a manager closes with a reason. Staff switch an item off and on per channel (POS, Kiosk, Mini Program, Mobile App) from the till, and every device at the outlet sees it at once.

**B12b.** The Mini Program Backend sends the POS each mini program order the outlet must make. It lands in Incoming on every device; staff accept it (its card joins the Queue's New) or reject it with a reason; the POS tells the channel through a feed it pulls. The POS shows and prepares these orders but never owns, counts or reports them (ADR-029 d5; the plan's "Who owns what").

The app side is **T15** (the Queue, Incoming, 86), **T12** (kitchen tickets by station), T6 (the takeaway's round at Pay) and T9 (QR tables).

## Calls already made (with why)

- **The Queue's unit is the round, and the kitchen status lives on the round.** The prototype keeps the kitchen state per round (`QR30`'s rounds each carry `kst`; `A.send` sets it per round), a dine-in order sends several rounds that the kitchen makes apart, and a round is what one kitchen ticket prints. So a Queue card is one round of one order; the card shows the order's number (and the round's position when there are several).
- **Four statuses: `new`, `preparing`, `ready`, `collected`** (`App\Domain\Kitchen\KitchenStatus`). The prototype's three columns are New, Preparing, Ready, and its Ready card's button is Collected (f03, `advance`). A dine-in round's Collected is the runner taking it to the table. The table view (b18) shows `new` and `preparing` as "Preparing", `ready` and `collected` as "Served": the app's mapping.
- **Ready marks the round's sent lines `served`** (`LineStatus` already allows sent → served, and `LineVoided` already accepts a served line, notes-B9). A move straight from New to Collected does the same. A voided line stays voided.
- **Moves go forward only; a stale move is accepted and changes nothing.** Two devices at the pass both press Ready; or a device that was away sends Preparing for a round another device made Ready. Neither is a command that "cannot be applied" (ADR-050): the round is already past it. So a move to the round's status or behind it is accepted unchanged, and a skip forward (New → Ready) is applied. The only way back is the Undo after Collected, which is its own command (`RoundUncollected`), so a stale forward move can never undo anything.
- **Kitchen moves are allowed on a sold order.** A takeaway is paid before the kitchen makes it, so its round outlives its completion. `RoundStatusSet` and `RoundUncollected` are applied on an open, held, completed, partially refunded or refunded order; a cancelled, voided or merged one refuses them (`order_closed`): its cards are off the board.
- **A takeaway's round is sent with its payment, before `OrderCompleted`.** The prototype's takeaway card appears in Queue › New on payment (§4.3). The server allows `RoundSent` on any open order (the B9 rule "a table's command" is dropped for it); T6 sends `PaymentTaken`, `RoundSent`, `OrderCompleted` in one batch. An outlet that wants food started before payment can send the round earlier: the server does not care when.
- **No station on the order line; the tablet routes by its catalogue.** Kitchen stations are free strings on items (B4: Grill, Fryer, Beverage, …), served in `GET /catalog`. The device that sends a round prints its tickets at once, grouped by each line's item's `station`, from its own catalogue (T12); the printer for each station is a device setting (T12). The server records the round (what was sent, by whom, from which device, when) and its kitchen status, not print jobs: printing is the tablet's, offline included (C1). A reprint by another device looks the items up the same way; an item since deleted from the catalogue prints at the device's default station. Lines keep what was sold for money, not for routing, so the line schema and every case stay as they are.
- **86 from the till is an online HTTP call, not a sync command.** Availability is catalogue data (B4), not a record on the outlet's feed, and the prototype's 86 screen says "changes update right away". Offline the till cannot tell the other channels anyway. So `PUT /api/terminal/v1/availability/{item}` writes through `ItemAvailability::set()` (the outlet's catalogue revision rises and its devices are nudged, B4/B9), and the app disables the screen offline. Any staff member signed in may do it (the prototype asks no PIN); the server records who.
- **The day's close checks the kitchen.** g01 lists "Kitchen & pickup orders cleared" as blocking, apart from "All tables & bills paid". B7's `orders_cleared` is the second; B12a adds `kitchen_cleared`: the day's rounds not collected.
- **Channel orders the POS does not own are their own record, not POS orders** (B12b). A mini program order is the Mini Program Backend's (ADR-029), and the POS "may show them but never reports them" (plan). Put in `orders`, it would need a counter, a device and a counter's number it does not have, and every report, Z-report, the CDP outbox and the pipeline (B13) would have to learn to skip it. A `channel_orders` record on the outlet's feed (`type: channel_order`) keeps them out of all of these by construction.
- **Accept and reject are sync commands on that record** (B12b): `ChannelOrderAccepted`, `ChannelOrderRejected`, and the kitchen moves `ChannelOrderStatusSet` and `ChannelOrderUncollected`, with the same rules as a round's. One write path (staff, ledger, feed, idempotency by `command_id`), and ADR-050's "every change made on a device is a command". They need the network in practice, as the order came over it.
- **The channel pulls the POS's answers; the POS pushes nothing** (B12b). A cursor feed per Tenant and channel (`GET /api/channels/v1/changes`), as the outlet feed is (ADR-050): nothing is lost while either side is down, the POS needs no outbox to genie-backoffice, and genie-backoffice needs no way to verify a POS token (it verifies no Keycloak token today). The cost is latency: the channel polls (every 5–15 s suggested).
- **The channel's own service client** (B12b). The Mini Program Backend calls with Keycloak client `genie-mini-program` (it already has it for the CDP), given the `pos-api` audience; the channel is the client's, so a client sends only its own channel's orders, as the CDP holds each producer to its own (ADR-029 d5). The Tenant comes in `Genie-Tenant-Id`, checked as `SetAdminTenant` does.
- **No timeout at the POS** (B12b). The channel made the customer its promise, knows its own window, and cancels through the API when it gives up (and refunds). An order nobody answers stays in Incoming.
- **Auto-accept is an outlet setting per channel, off by default** (B12b). With it on, the server accepts at intake (kitchen New, accepted by nobody). The prototype accepts by hand.
- **Delivery platforms are not in B12** (the plan: "each delivery platform is its own slice later"). Which ones come first is settled when the first is planned; B12 builds no platform list. "Find delivery order" (f02) waits with them.
- **Mobile App and Kiosk orders are not in B12.** No Mobile App Backend or kiosk exists to send them. When one does, ADR-018 has the POS own them, so they arrive as POS orders through a remote ordering API (its own slice), not as channel orders.

---

# Part A: B12a, the Queue, the kitchen and 86

## Commands (the B5 recipe; ADR-050's rule: refuse only what can't apply, flag what the till did)

`notes-B5.md` "How a later slice adds a command": a class in `app/Domain/Order/Commands/`, an entry in `CommandTypes::COMMANDS` (`app/Domain/Sync/CommandTypes.php`, the list at 51–88), a schema in `resources/contracts/sync/commands/`, a reducer branch, codes with README rows, a cases file in `SyncCases`.

| Command | Payload | Effect | Refused |
|---|---|---|---|
| `RoundSent` (changed) | as today | Allowed on a takeaway too: drop `atTable()` from `sendRound()` | as today, less `order_not_dine_in` |
| `RoundStatusSet` (new) | `order_id`, `round_id`, `status` (`preparing`, `ready`, `collected`) | Moves the round forward to `status` and stamps `status_at` (the envelope's `occurred_at`). Reaching `ready` or `collected` from `new` or `preparing` marks the round's `sent` lines `served`. A status at or behind the round's: accepted, the round unchanged | `order_not_found`, `order_closed` (cancelled, voided, merged), `round_not_found` |
| `RoundUncollected` (new) | `order_id`, `round_id` | The Undo: `collected` → `ready`, `status_at` stamped; its lines stay served. A round at `ready`: accepted unchanged | `order_not_found`, `order_closed`, `round_not_found`, `illegal_transition` (a round at `new` or `preparing`) |

Refusal order: `staff_not_found` → `order_not_found` → `order_closed` → `round_not_found` → `illegal_transition`. Nothing is flagged: no money moves and no permission is needed. Neither changes the bill, the split, the Bill state or the order's `status`.

Where in `app/Domain/Order/OrderReducer.php`:
- `apply()` 98–146: add both to the `match` at 124–134, before `default`, as a `kitchen()` method that refuses `OrderStatus::Cancelled`, `Voided` and `Merged` with `order_closed`. They must not go through `change()` (148), which refuses every closed order.
- `sendRound()` 1168–1185: drop `$this->atTable($order)` (1170). `atTable()` 1249 stays for the other table commands. The round is built with `KitchenStatus::New` and `statusAt: $envelope->occurredAt`.
- `OrderLine` (`app/Domain/Order/OrderLine.php`): add `served(): self` beside `sent()` (90) and `voided()` (99).
- `RejectionCode` (`app/Domain/Sync/RejectionCode.php`): add `RoundNotFound = 'round_not_found'` with its message (beside `RoundExists`, 86–87 and 136). `illegal_transition` exists.
- New `App\Domain\Kitchen\KitchenStatus` (string enum `new`, `preparing`, `ready`, `collected`) with `rank(): int` and `isAfter(self)`. B12b's channel orders use it too, so it is not under `Order`.

`OrdersMerged` (`merge()` 1071) already moves the source's rounds; with the new fields they keep their status.

## The order document and storage

- `Round` (`app/Domain/Order/Round.php`): add `KitchenStatus $status` and `DateTimeImmutable $statusAt` (when it reached its status; `sent_at` while `new`), and `with(status, statusAt)`. The class docblock loses "of a table's order".
- `Order` (`app/Domain/Order/Order.php`): add `inKitchen(): bool`: true when the order is not cancelled, voided or merged and some round is not `collected`.
- `OrderDocument` (`app/Domain/Order/OrderDocument.php`): rounds at 140–145 and 279–284 gain `status` and `status_at`.
- `order.schema.json`: the round item (its `required` and `properties`) gains `status` (enum) and `status_at` (`utc`). `RoundStatusSet.schema.json` and `RoundUncollected.schema.json` as the existing ones (`RoundSent.schema.json` is the model).
- **Migration** `2026_12_10_000013_create_kitchen_status.php`:
  - `orders.in_kitchen` boolean, default false, with a partial index `ON orders (outlet_id) WHERE in_kitchen` (the snapshot and the end of day read it). `OrderStore::save()` (`app/Sync/OrderStore.php` 47–) writes it from `Order::inKitchen()`.
  - Stored documents widened in SQL, as `000010_create_table_service.php` does: each round gains `status: "collected"` and `status_at` = its `sent_at` (rounds from before B12 are history: left `new`, they would fill every Queue and block every close; dev data only), and each line still `sent` becomes `served` in the document and in `order_lines.status`. `down()` removes the two round keys and drops the column; served lines stay served (a status B9 already had).
- `ChangeFeed::snapshot()` (`app/Sync/ChangeFeed.php` 82–120): the orders are those `open` or `held` **or** `in_kitchen` (a paid takeaway still being made). Update its docblock and the terminal API's description of `GET /sync/changes`.

## The end of day

- `App\Domain\Report\EndOfDay::checks()` (`app/Domain/Report/EndOfDay.php` 39–56): a new blocking check `kitchen_cleared` (`KITCHEN_CLEARED`) right after `orders_cleared`, its items `{order_id, display_number, round_id, status}`, `total` null.
- `App\Reports\EndOfDayChecks::of()` (`app/Reports/EndOfDayChecks.php` 23–76): the day's orders with `in_kitchen`, each round not collected. `BusinessDayController` (`app/Http/Terminal/BusinessDayController.php` 45–46): the list of checks in its docblock. Closing with it failing needs a manager's reason, as the other blocking checks (B7).

## 86 from the till (terminal API)

`PUT /api/terminal/v1/availability/{item}` in `routes/terminal.php`, in the `device` group beside `PUT floor` (56); a PUT needs no `Idempotency-Key`. Controller `App\Http\Terminal\AvailabilityController::update(Request, CurrentDevice, Item)` (read the device at call time, B4's convention):

- Body: `staff_id` (required: an active staff member of the device's outlet, checked as B11's `MembersController::store` checks it; else 422 `staff_not_found`), and any of `pos`, `kiosk`, `mini_program`, `mobile_app` (booleans; at least one). The prototype's `avail-all` sends all four.
- Writes `ItemAvailability::set($outlet, $item, $channels)` for the device's outlet only; another Tenant's item is a 404 (route binding under the device's Tenant).
- Answers `{item_id, pos, kiosk, mini_program, mobile_app, catalog_version}`. The write raises the outlet's catalogue revision and marks the outlet for a `FeedAdvanced` nudge (`ItemAvailability` uses `ChangesCatalog` → `CatalogRevision::touchOutlet()`), so every device re-reads the catalogue.
- **Who:** migration 000013 adds `item_availability.changed_by` (uuid, nullable; the admin API's writes leave it null). `ItemAvailability::set()` takes an optional `?string $staffId`. Not served.
- Document it with Scramble attributes as `FloorController` does; refresh the terminal export.

The admin API's `PATCH outlets/{outlet}/availability/{item}` (`ItemAvailabilityController`) stays as it is. `GET /catalog` already serves each item's `availability` on the four channels: no `TerminalCatalog::SHAPE` bump.

## Contracts and shared cases

- `resources/contracts/sync/README.md`:
  - the command table (49–88): `RoundSent`'s row ("Sends an order's unsent lines…": a takeaway's at payment), two new rows;
  - a new section **The kitchen** after Tables (97–105): the four statuses, forward only, the stale move, the Undo, Ready serving lines, moves on a sold order, the snapshot's `in_kitchen` orders;
  - refusals (177–230): `round_not_found`; `order_not_dine_in` loses `RoundSent` from its list; `order_closed`'s exceptions gain the two kitchen commands on a sold order;
  - the cases table (in Shared cases, 272–326): `cases/kitchen.json`.
- `resources/contracts/sync/cases/kitchen.json` (new, `record` order; add it to `SyncCases`' file list): figures need no arithmetic (no bill changes); each `expected` written by hand.
  1. a takeaway's round sent with its payment, before completing;
  2. Start: new → preparing;
  3. Ready: the round's sent lines served, a voided line stays voided;
  4. Collected;
  5. the Undo: collected → ready, lines stay served;
  6. Undo of a round at ready: unchanged;
  7. Undo of a round still preparing: `illegal_transition`;
  8. a skip, new → collected: lines served;
  9. a stale move behind the round (preparing after ready): unchanged;
  10. the same move twice (two devices): unchanged;
  11. a move on a completed order;
  12. a move on a cancelled order: `order_closed`;
  13. an unknown round: `round_not_found`;
  14. two rounds of a table: moving one leaves the other;
  15. a round's status bad: `invalid_command` (`payload.status`).
- `cases/rounds.json`: "a takeaway order sends no round" becomes "a takeaway's round" (accepted). Widen every round in every case file (`rounds.json`, `merge.json`, and any other with rounds) with `status: "new"` and `status_at` = its `sent_at`, by a throwaway script in the scratchpad; the JSON is the source.
- `docs/adr/050-*.md`: under "Kitchen rounds only append" (81), one line: a round's kitchen status moves forward only, a stale move is accepted unchanged, the one way back is `RoundUncollected` (B12a).

## Tests

- `tests/Unit/Domain/Sync/ReducerCasesTest.php` runs `kitchen.json` once it is in `SyncCases`; `SyncContractsTest` checks the two schemas.
- `tests/Feature/Terminal/KitchenTest.php` (new), with `openWith`, `paymentTaken`, `dineInWith`, `floorTable`, `sendCommands`, `readChanges`, `envelope` from `tests/Pest.php`; add a helper `roundSent(int $sequence, string $orderId, array $lineIds, ?string $roundId = null): array` and `roundStatusSet(int $sequence, string $orderId, string $roundId, string $status): array`:
  - a takeaway paid and completed with its round: the snapshot still holds it until the round is collected, then not;
  - Ready over HTTP: the order's lines are `served` in `order_lines` and in the document;
  - a second device's stale move: accepted, the order's round unchanged;
  - a `cdp` Tenant: a kitchen move on a completed order queues nothing for the CDP (the `OrderCompleted` fingerprint is unchanged; `CdpOutboxRow` count);
  - a merge keeps the source's round statuses; a cancel takes the order out of the kitchen (`in_kitchen` false);
  - a batch of kitchen moves sends one `FeedAdvanced` (`Event::fake`, as `BroadcastTest`).
- `tests/Feature/Terminal/BusinessDayTest.php`: `kitchen_cleared` in the checks, blocking a close until the round is collected, closable by a manager with a reason; update the assertions that list the checks.
- `tests/Feature/Terminal/AvailabilityTest.php` (new): one channel off, all four off, back on; the catalogue's `version` changes and `GET /catalog` shows it; `FeedAdvanced` sent; `changed_by` stored; an unknown or another outlet's staff member 422; another Tenant's item 404; no channel in the body 422.
- `tests/Feature/SchemaTest.php`: migration 000013 down and up again, a stored order's rounds and lines widened and narrowed.

## Inventory items to match (B12a)

| Screen | What the server must give |
|---|---|
| f03 Queue (the POS's cards) | Each round not collected of the outlet's orders, from the feed: the order's `display_number`, `type` and table, the round's `sent_at` (the card's age; late ≥ 10 min and soon ≥ 5 are the app's), its lines with options and note, its `status` (the column). Start, Ready, Collected and its Undo are `RoundStatusSet` and `RoundUncollected`. "Customer notified" on Ready has no channel for a POS order: the app's toast only |
| T-0418 "Dine-in T7" on f03 | a dine-in round in the Queue, its table from the order |
| f14 Item availability | per item, the four channels from `GET /catalog`; the toggle and Mark sold out (`avail-all`) are the PUT; "changes update right away" is the nudge; Refresh menu is a catalogue read |
| a01 lock KPI "kitchen queue" | the count of rounds not collected, from the device's feed copy |
| g01 "Kitchen & pickup orders cleared" | `kitchen_cleared` |
| b18 "Preparing" / "Served" per QR round | the round's `status` (for B12b's QR rounds) |

---

# Part B: B12b, channel orders

*Starts once genie-backoffice has agreed the contract and decisions 1 and 2 are answered (or their defaults stand). Its worker reads the draft contract first and settles it into the built one.*

## Where they come from

| Source | In B12b | Who owns the order |
|---|---|---|
| Mini Program (genie-backoffice `apps/api`), paid online: pickup, takeaway, delivery, dine-in at a table | Yes | Mini Program Backend (ADR-029) |
| Mini Program, paid at the outlet: QR pay-later table rounds (b18–b20), pay-at-counter pickups | As decision 1 says | Decision 1 |
| Mobile App, Kiosk | No (no sender exists) | POS (ADR-018), later |
| GrabFood, Foodpanda, ShopeeFood | No (each its own slice) | POS (ADR-018), later |

genie-backoffice today (read 2026-12-14): `orders` with `status` placed, paid, cancelled, voided, refunded; `service_type` pick_up, dine_in, eat_in, takeaway, delivery; a `table_number` for dine-in; `payment_channel` (online ones, and `pay_at_counter`, off by default); `MarkOrderPaid` already plans "staff taking the money at the counter (slice C)"; a per-store item switch (`menu_item` store overrides) and a store `receive_order` switch it does not read. It has no kitchen or acceptance state, no session for a table (each QR order is its own order), no code shared with the POS's items, and no feed to the POS.

## The channel API (inbound, `/api/channels/v1`)

The draft is [`channels-contract-draft.md`](./channels-contract-draft.md). In short:

- A third route group in `bootstrap/app.php` (beside `terminal` and `admin`, 29–35), `routes/channels.php`, middleware group `channels`: `AuthenticateServiceClient::class.':genie-mini-program'`, the Tenant from `Genie-Tenant-Id` (reuse `SetAdminTenant`, renamed `SetServiceTenant` if it reads better), `throttle:channels`, `SubstituteBindings`, `RequireIdempotencyKey`. `config/genie-auth.php`'s `service_tokens.clients` gains `genie-mini-program`; a `config/channels.php` maps each client to its channel (`genie-mini-program` → `mini_program`).
- `POST orders` (create; the same `external_id` again answers 200 with the stored order, unchanged), `POST orders/{external_id}/cancel`, `GET orders/{external_id}`, `GET orders?open=1` (to restart), `GET changes?cursor=` (the feed back), `GET outlets/{outlet}/availability` (86, by item code).
- Its own OpenAPI document (Scramble, `--api=channels`) exported to `resources/contracts/channels/openapi.json`, pinned as the other two.
- Keycloak: the `genie-mini-program` client in `infra/keycloak/realm-genie.json` (191–) gains a `pos-api` audience mapper, as `backoffice`'s (265–293). Tell the coordinator: it changes the shared dev Keycloak (and staging by hand, as notes-B3a).

## The channel order record

`App\Domain\Channel\ChannelOrder` (readonly, plain PHP) with `ChannelOrderDocument`, `ChannelOrderReducer`, `ChannelOrderStatus` (`new`, `accepted`, `rejected`, `cancelled`) and `KitchenStatus` (from B12a; null until accepted):

- `id` (UUIDv7, the server's), `outlet_id`, `channel`, `external_id`, `display_number` (as the channel shows it, ≤ 20: `M-2291`), `type` (`pickup`, `delivery`, `dine_in`), `table_name` and `table_id` (when the name is one of the outlet's tables), `placed_at`, `due_at`, `call_name` (≤ 30, the name to call out: "Daniel L."; never a phone, an email or an address), `note`, `lines` [`line_id`, `item_code`, `item_id` and `station` (the server's, when the code is one of its items), `name`, `quantity`, `options` [`name`, `quantity`], `note`, `unit_price`, `net`], `totals` {`subtotal`, `discount`, `service_charge`, `tax`, `total`}, `payment` {`status` `paid`, `method`, `label`}, `status`, `kitchen_status`, `kitchen_status_at`, `reject_reason`, `accepted_at`, `accepted_by`, `rejected_at`, `rejected_by`, `cancelled_at`, `cancel_reason`, `changed_at`, `revision`.
- Table `channel_orders` (migration `create_channel_orders`, numbered after the last one committed when B12b is built; B13a took 000014): the columns the queries need (`tenant_id`, `outlet_id`, `channel`, `external_id`, `status`, `kitchen_status`, `in_kitchen`, `closed_at`) and `document` jsonb; unique `(tenant_id, channel, external_id)`. Pruned 14 days after it closes (rejected, cancelled, or collected), as the feed (`routes/console.php`'s `PruneCommand` list).
- On the outlet feed as `type: channel_order` (`ChangeFeed::CHANNEL_ORDER`), its intake and the channel's cancel appended by the server with `command_id` null; the snapshot adds channel orders `new`, or accepted and not collected.

Commands (a new `ChannelOrderCommand` interface; a `channelOrder()` branch in the `match` of `CommandProcessor::take()` 162–169, which locks the record, applies `ChannelOrderReducer`, appends the change and the channel change, and saves):

| Command | Payload | Effect | Refused |
|---|---|---|---|
| `ChannelOrderAccepted` | `channel_order_id` | `new` → `accepted`, kitchen `new`. Accepted twice: unchanged | `channel_order_not_found`, `channel_order_rejected`, `channel_order_cancelled` |
| `ChannelOrderRejected` | `channel_order_id`, `reason` (the text of an `online_reject` reason) | `new` → `rejected`. Rejected twice: unchanged | `channel_order_not_found`, `channel_order_accepted`, `channel_order_cancelled` |
| `ChannelOrderStatusSet` | `channel_order_id`, `status` | As `RoundStatusSet` | `channel_order_not_found`, `channel_order_not_accepted`, `channel_order_cancelled` |
| `ChannelOrderUncollected` | `channel_order_id` | As `RoundUncollected` | as above, and `illegal_transition` |

A channel's cancel after acceptance is applied whatever the kitchen status (the channel refunds), but not once collected (409 `order_collected`). No manager PIN on reject (§4.7). Shared cases `cases/channel-orders.json` with `record: channel_order` (`SyncCases::documents()` and its record map at 44–48 gain it; `ReducerCasesTest`'s `match` at 92–100 a branch). The end of day's `kitchen_cleared` adds the outlet's channel orders `new` or in the kitchen.

## The feed back to the channel

`channel_counters` (`tenant_id`, `channel`, `last_number`) and `channel_changes` (`number`, `type` `channel_order` | `availability`, the body), numbered gaplessly under the counter's row lock as `ChangeFeed::append()` (48–68) does, appended in the transaction of each POS-side change: a command on a channel order, and an availability write on that channel (`ItemAvailability::set()` for `mini_program` appends `{outlet_id, item_code, available}`). Retention 14 days; a cursor past it answers 410 `cursor_expired`, and the channel restarts from `GET orders?open=1` and each outlet's availability.

## QR pay-later tables (b18–b20)

As decision 1 says. Under its recommendation (the POS adopts them), a pay-later round arrives as a channel order `dine_in` with `payment.status: unpaid` and a `table_name`; a device's Accept adopts it into the table's POS order: `OrderOpened` at the table if it is free, `LinesAdded` with the lines matched to POS items by code (priced from the POS catalogue: the POS owns the sale), `RoundSent` naming the channel order (`RoundSent` gains an optional `channel_order_id`, and the round a `source`), then `ChannelOrderAccepted` with `order_id`. The table then bills, splits, links a member and pays exactly as B9–B11 built it, and the CDP hears of it from the POS. A line whose code the POS does not sell cannot be adopted: the device rejects with a reason. The Mini Program Backend marks the order handed over, never pays or reports it. Under option 2 or 3 this section changes; see the decision.

## What genie-backoffice must build

1. Call the POS with the `genie-mini-program` client for audience `pos-api`, the business's Tenant in `Genie-Tenant-Id`, and the store's POS outlet ID (full-suite HITL 2).
2. An outbox to the POS (as its `cdp_events`): send each order the outlet must make once it is paid (or placed, for pay-later rounds under decision 1), and its cancel; retry with backoff; treat 200 on a repeat as done.
3. Each menu item's POS item code (decision 2), so lines carry `item_code` and the POS routes them to a station.
4. A poller of `GET /changes` with a cursor per Tenant: on `accepted`, show the customer progress (the mini program's 3-step confirmation); on `rejected`, void and refund the order through its gateway and tell the customer the reason; on `ready`, notify the customer; on `collected`, close it. Kitchen state columns on its `orders`.
5. Its own acceptance window: cancel through the POS (and refund) an order not accepted in time.
6. Hide items the POS has 86'd for `mini_program`, by code (decision 2).
7. Under decision 1's recommendation: a handed-over state for pay-later orders, never paid, never reported to the CDP.

## Tests (B12b)

`tests/Feature/Channels/` (new): sign-in (wrong client 401, a client without the audience 401, a Tenant without `pos` 403), intake (201, the repeat 200 unchanged, an unknown outlet 422, lines matched by code with their station, a `call_name` too long 422), a Tenant's orders invisible to another, cancel (before and after acceptance, after collection 409), the feed back (an accept, a reject with its reason, Ready, an 86; the cursor; 410 after pruning), auto-accept; the terminal side in `tests/Feature/Terminal/ChannelOrderTest.php` (Incoming on the snapshot, accept and reject over `sync/commands`, two devices accepting, a reject after another device's accept refused, the nudge on intake). A test that no channel order reaches `orders`, the Z-report, the summary report or `cdp_outbox`. `SchemaTest`: 000014 down and up.

## Inventory items to match (B12b)

| Screen | What the server must give |
|---|---|
| f01 Incoming | channel orders `new` then accepted then rejected (the app sorts by `k10Sort` and soonest `due_at`): `display_number`, `channel`, `due_at` with `type` (Delivery "Rider in n min", Pickup "Pickup in n min"), items, `totals.total`, `payment.status` |
| f09 order detail | `type`, `payment`, lines with options, `call_name`, `due_at`; Accept and Reject |
| f10 reject | the `online_reject` reasons (seeded: Item sold out, Too busy to prepare, Closing soon, Other); "the channel refunds the paid order" is the channel's |
| f15 accepted toast | the accepted order in the Queue's New |
| f03 channel cards (M-…) | the accepted channel orders by `kitchen_status` |
| b18–b20 | per decision 1 |

---

## Not in B12

- **Delivery platforms** (GrabFood, Foodpanda, ShopeeFood), "Find delivery order" (f02), riders, platform refunds: each platform its own slice (ADR-018 gives them to the POS).
- **Mobile App and Kiosk orders**, and the remote ordering API ADR-018 proposes for them.
- **The app's screens** (T15: Queue, Incoming, 86; T9's QR table views), **printing** (T12), the customer screen's "order ready" (T13).
- **A kitchen display screen** (plan: "Not built here"; the Queue is v0.8's KDS-lite), kitchen times reports, a stations table or printer mapping on the server.
- **Channel orders in the order history** (f04 lists M- orders in the prototype): a later slice, read-only, if wanted.
- **Stock counts.** 86 is on/off per channel (B4); counted stock is inventory, not built (plan).

## For later slices (put in `notes-B12a.md` / `notes-B12b.md`)

- **The Dart side after B12a:** `pos_rules` reads rounds' `status` and `status_at`, applies `RoundStatusSet` and `RoundUncollected`, allows `RoundSent` on a takeaway, marks lines served; the code `round_not_found`; `cases/kitchen.json` and the widened rounds in every case file. T4: keep completed orders with `in_kitchen` rounds from the snapshot until collected. T6: a takeaway's Pay sends `PaymentTaken`, `RoundSent`, `OrderCompleted`. T15 builds the Queue from local orders' rounds; T12 prints each round by its items' catalogue `station`; the 86 screen calls the PUT and is disabled offline; T7 shows `kitchen_cleared`.
- **The Dart side after B12b:** the feed's `channel_order` record and its reducer and commands in `pos_rules`, `cases/channel-orders.json`; under decision 1, adoption into a table's order and `RoundSent.channel_order_id`.
- **B13:** channel orders are not POS sales: the pipeline's read API leaves them out.
- **B15:** a training order's rounds stay off the real outlet's Queue (training orders are apart already).
- **ADR-050 Conflicts line:** "a kitchen move is forward only; a stale move is accepted unchanged" (B12a); B12b writes **the next free ADR number (051 is taken)** "The POS owns a Mini Program order once a Device accepts it" (decision 1; it amends ADR-029 d5: the POS, not the Mini Program Backend, reports such an order to the CDP) (the record, the pull feed, the client per channel) or adds it to ADR-029's consequences, as the coordinator prefers.

## Mismatches and dependencies with genie-backoffice

1. **No acceptance or kitchen state** on its orders: it must add them to use the feed back (list item 4).
2. **No item identity shared with the POS.** Its `menu_items` have no code; the POS cannot route a line to a station or 86 an item for it without one (decision 2; the menu across POS and the Mini Program is still "Open, with the PM", merge proposal question 6).
3. **Which outlet ID it sends** is full-suite HITL 2 (recommended: the store's `store_id` set to the POS's outlet ID). B12b cannot take an order without it.
4. **Two switches for one thing:** its per-store item override and the POS's `mini_program` column. Decision 2 picks one.
5. **Paying at the outlet:** its `pay_at_counter` and `MarkOrderPaid`'s planned counter payment overlap the POS's checkout (decision 1).
6. **No table session:** each QR order is its own order with a `table_number`; the prototype's pay-later table is one bill over many rounds (decision 1).

## Decisions for the user

### 1. Who owns a mini program order paid at the outlet (QR pay-later tables b18–b20, pay-at-counter pickups)
- **Answered (the user, 2026-12-18): (1).** The POS takes the order on Accept, and it shows in the Orders queue under the channel Mini Program. It needs an ADR amending ADR-029.

- **Decision:** when a mini program customer pays at the outlet instead of online, whose order is it: the POS's, which takes the money, or the Mini Program Backend's, which took the order?
- **Options:**
  - **(1)** The POS's. On Accept the POS adopts it into a POS order (a table's rounds join the table's bill); the POS bills, takes the payment, links the member and reports it to the CDP; the Mini Program Backend marks it handed over and never reports it. Needs an ADR amending ADR-029 decision 1 for these orders.
  - **(2)** The Mini Program Backend's. The POS takes the money as its agent and tells the Mini Program Backend it is paid (`MarkOrderPaid`), which reports it; the POS keeps that cash in its drawer and Z-report as "collected for the Mini Program", outside its sales, and the cashier's own Add items on a QR table becomes a second order on the same table.
  - **(3)** Not now. Only orders paid online reach the POS; b18–b20 and pay-at-counter wait.
- **Recommendation:** (1). Whoever takes the money owns the sale: one order, one bill, one payment and one owner, and B9–B11's table, split, member and payment rules apply unchanged, which is what b18–b20 show (QR rounds and the cashier's rounds on one bill, Pay bill at the counter, a member added at the till). (2) keeps ADR-029 as written but puts two owners on one table and a second kind of money in the drawer.
- **If you don't answer:** B12a is unaffected. B12b takes only orders paid online (an unpaid one is refused, 422 `payment_required`), and b18–b20 wait.
- **Details:** this map, "QR pay-later tables" and "Mismatches" 5–6; the draft contract, "Paying".

### 2. How the till's 86 and kitchen stations reach mini program items
- **Answered (the user, 2026-12-18): one menu, and the Back Office's is the source of truth** (option 3, in the other direction from the line below). The Back Office sends its menu into the POS's catalogue import (`POST /api/admin/v1/catalog/import`, an upsert by `code`, B4), so a Mini Program item and its POS item share a `code`, and 86 and kitchen stations follow it. genie-backoffice's `menu_items` have no code yet ("genie-backoffice today", 2): adding one, and what the import carries beyond items (modifiers, stations), goes into the contract.

- **Decision:** the POS and the Mini Program keep separate menus with no shared item ID. How should a POS 86 (and a station) apply to a mini program item?
- **Options:**
  - **(1)** By the POS's item code: genie-backoffice stores each menu item's POS code, sends it on order lines, and hides items the POS's feed says are off for `mini_program`; its own per-store override goes.
  - **(2)** Not linked: the Mini Program keeps its own per-store switch; the till's Mini Program column has no effect until the menus are one (merge proposal question 6), and channel lines print at the default station.
  - **(3)** One menu first: the POS publishes its menu and the Mini Program reads it (question 6 answered that way), then 86 and stations follow by ID.
- **Recommendation:** (1): small on both sides, works with two menus, and becomes (3)'s mapping if the menus later merge.
- **If you don't answer:** B12a stores and serves all four channels either way. B12b matches lines and serves availability by code, which does nothing until genie-backoffice sends codes.
- **Details:** this map, "Mismatches" 2 and 4; the draft contract, "Items".

## Checks before handing back

- `composer test` passes in `apps/pos`; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed: terminal (the PUT, the snapshot's description, the end-of-day checks) for B12a; terminal and the new channels document for B12b. Admin is unchanged in B12a.
- `git status` lists only:
  - `apps/pos/**`;
  - `docs/plans/pos/notes-B12a.md` (or `notes-B12b.md`);
  - `docs/adr/050-*.md` (the line above); for B12b also the new ADR and `infra/keycloak/realm-genie.json` (the audience mapper).
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on the test database, message the coordinator before your **first** test run ("B12a: ready to run tests") and wait for the go-ahead.
- Don't touch `apps/pos-terminal`, `docs/plans/pos/plan.md` or the genie-backoffice repo. Leave the untracked `apps/pos/CONTEXT.md` alone.
- **Migrations 000013 and B12b's reach the dev `genie_pos` only through the coordinator,** after telling the user; the Keycloak change likewise.
- Commit messages for the coordinator: `feat(pos): B12a, the Queue, kitchen rounds and 86` and `feat(pos): B12b, channel orders`.

# Slice T4: the local store and sync

*The map for T4's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), "Sync" and the T4 row. Read first:*
- *[ADR-050](../../adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md), whole: it settles most of this slice;*
- *`apps/pos/resources/contracts/sync/README.md` (commands, refusals, flags, "Shared cases" and the context's keys), `envelope.schema.json`, `order.schema.json`, `business-day.schema.json`;*
- *`notes-B5.md` ("HTTP", "What each later slice does": the device's rules on `rejected`, `sequence_gap`, `cursor_expired`, numbering), `notes-B4.md` ("The catalogue document", "Cache and version"), `notes-B7.md` ("The day", "Endpoints");*
- *`notes-T2.md` ("The public API": `Line`, `LineMergeKey`, `BillCalculator`, the status machines, `byValue`/`tryByValue`; "Where PHP and Dart differ"), `notes-T3.md` ("The local store", "The API client", "For later slices"), `notes-T1.md` ("The online check", "What T2–T5 build on").*

*Keep notes in `notes-T4.md`. After a compaction, read them and this map before any code.*

## Goal

The tablet keeps the outlet's catalogue and its records (orders, business days, drawer sessions, clock entries) in SQLite, makes every change as a command that it applies to its own copy at once, keeps the command in an outbox, and pushes it when it can. It catches up with the other tills from the outlet's change feed. Offline, the banner says how many orders are waiting to sync. The first real command: **Open business day** (a08) stops being T3's in-memory stand-in and becomes `BusinessDayOpened`.

No screen that makes orders is built here (T5+). The order commands are built and tested so T5 only adds the screens.

The prototype: inventory §4.17 and the mode-banner row of §2; screens `h02`, `h03`, `a06`, `j06` (top bar "Offline (3)"), `g14` (the Menu sync row). The prototype's `banners()` and the `offline` tool (HTML lines ~5293–5297 and 4626) give the texts, including the toast "Back online, 3 orders synced".

## Calls this map makes (record any you change, with why)

1. **The Dart reducers: yes.** ADR-050 decision 3 has the device apply each command with "the Android app's Dart copy (`pos_rules`)", held to the server's answers by the shared cases. `pos_rules` has the parts (`Line`, `LineMergeKey`, `BillCalculator`, `ModifierSelection`, the status machines) but no envelope, documents or reducers. T4 ports them, **for the commands T4 and T5 send**, and each later slice ports its own with its screens:

   | Case file | Commands | Slice |
   |---|---|---|
   | `envelope.json`, `open.json`, `lines.json`, `flags.json` | OrderOpened, LinesAdded, LineChanged, LinesRemoved, OrderNoteSet | **T4** |
   | `status.json` | OrderHeld, OrderResumed, OrderCancelled (**T4**); OrderVoided (T8) | T4, the rest T8 |
   | `day.json` | BusinessDayOpened | **T4** |
   | `discounts.json`, `payments.json`, `complete.json` | DiscountApplied/Removed, PaymentTaken, OrderCompleted, ReceiptRequested | T6 |
   | `drawer.json`, `clock.json` | the drawer commands, StaffClockedIn/Out | T7 |
   | `refunds.json` | OrderRefunded, PaymentRefunded | T8 |

   The handlers are ported whole, with their checks on what later slices add (`order_has_payment`, `Order::mergesLines()` false once a payment starts): only the case files wait.
2. **Every document is modelled whole now**: the order (payments, discounts, refunds, receipts included), the business day, the drawer session and the clock entry, as the schemas stand at B8. The feed already sends all four, and a document the app can't round-trip would lose fields when it applies a command on top.
3. **Push before pull, and never pull over an unanswered push.** A feed document already holds this device's accepted commands. Folding pending commands onto it is right only if the device knows which it sent. So the engine pulls only after a push answered every command it sent. A push with no answer (a timeout) is retried with the same batch: `duplicate` answers it.
4. **Two documents per record.** `server_document`, the feed's last, and `document`, that plus the device's pending commands folded on in sequence order: what the screens show. A `rejected` answer refolds from `server_document` without the command (no feed change comes back for a refused command). A pending command that no longer folds locally is skipped in the fold, left in the outbox, and answered by the server.
5. **Sequences**: a `last_issued_sequence` kept in the store, taken in the same transaction that writes the command and the record. Renumbering touches only unsent commands, and only on `sequence_gap` (from `next_sequence`) or `sequence_conflict` (from `GET /device`'s `last_sequence` + 1, once; a second conflict blocks the outbox). `command_id` is the idempotency key, so a renumbered command can't be applied twice.
6. **Catalogue: the document as served, in one row**, with its `version` and `ETag`, parsed into the generated `CatalogResource` and a thin `Catalog` around it. No normalised tables: it is replaced whole on every change, it is small (65 items, 92 options), and a field B9 or B12 adds needs a parser change only, not a migration. It is fetched when a feed page's `catalog_version` differs from the stored one, and on Sync now. There is no timer: the feed says when it changed.
7. **Staff stay with `GET /staff`** (T3's `StaffSync`, its own ETag). The catalogue's `staff` section is not written to the store: one writer per table. A catalogue change also calls `StaffRepository.refresh()`, since staff changes raise the catalogue's version.
8. **"N orders waiting to sync" counts orders**: distinct order IDs among pending commands, as the banner's words say. Day, drawer and clock commands don't count. The top bar's "Offline (N)" uses the same N.
9. **Back online**: no banner (`h03`). A toast "Back online, N orders synced" (success tone, the prototype's) once the push after a reconnect has sent N > 0 orders. Nothing for N = 0, and no toast on going offline: the banner says it.
10. **A blocked outbox is shown.** A batch refused 422, or a second `sequence_conflict`, stops pushing. Leaving sales unsent with nothing shown is worse than an extra state. While blocked, the mode banner (navy) reads "Orders aren't syncing. A manager can check Devices." (ours; the prototype has no such state), and the cause goes in the sync status and the log.
11. **T4 sends `BusinessDayOpened`** (a08's Open business day, with the manager's approval `{staff_id, permission: open_business_day}`). **End of day** stays T7's, since it is an online `POST` with its own screens. **Clock in/out** goes to T7 too, with the clock reducer (`clock.json`) and `a05`. Both stay disabled ("Not available yet"), as T3 left them.
12. **Times**: `occurred_at` is sent in UTC with milliseconds and `Z` (the envelope allows `Z`). Documents are UTC with milliseconds `Z`. Dart's `toIso8601String` adds microseconds when they're not zero, so write a formatter, as PHP's `Domain/Sync/Time.php`.
13. **Lenient on the wire, strict in the cases.** A feed document with members the app doesn't know is stored as sent (`server_document`) and parsed ignoring them. Unknown enum values read through `tryByValue`. A feed change of an unknown `type` is skipped, with the cursor moved on. A `feedShape` constant in the app, stored with the cursor, forces a fresh snapshot when an app update learns new record types. A document that fails to parse is stored raw and not folded, and the loop goes on: a backend deploy must never stop a till.
14. **Pruning**: final records (order completed, cancelled, voided or refunded; day closed; drawer counted; clocked out) with no pending command and `changed_at` older than 48 hours are deleted after each pull. Rejected outbox rows are kept 14 days (the feed's own window), then deleted.
15. **Cadence**: sync runs on each submit, on Offline→Online, on resume, on Sync now, and every 15 s while the app is in front, paired and not offline. That's 4 pulls a minute, plus T1's 6 `GET /time`. A 5xx or a lost answer backs off at 2, 5, 15, 30 and 60 s. When the connection monitor says offline, only a reconnect or Sync now starts it. A push or pull that can't reach the server calls `ConnectionMonitor.check()` at once, so the banner doesn't wait for the next poll.
16. **A debug-only "Test sale" row** on Cash & Setup, beside T3's debug training row. It submits `OrderOpened` + `LinesAdded` (the catalogue's first item, its default options, the bill from `BillCalculator`), then `OrderHeld`, for the emulator check, since no screen makes orders before T5. T5 removes it.
17. **The Menu sync row** (`g14`: "Menu sync", "Synced 2:10 pm", Sync now) goes on today's Cash & Setup card. T7 rebuilds the page around it.

## Build

### Part 1: `pos_rules`, the sync domain (pure Dart)

Port from `apps/pos/app/Domain/Sync/*` (`CommandEnvelope`, `PayloadReader` 354 lines, `CommandTypes`, `RejectionCode`, `FlagCode`, `Flag`, `StaffChecks`, `Time`, `Terminal`, `Approval`), `Domain/Order/{Order, OrderLine, SoldOption, OrderDocument (253), OrderReducer (873; lines 73–330 and 771–873 for T4's commands), OrderNumber, BillTotals, CatalogItem, OrderContext}` and `Domain/BusinessDay/{BusinessDay, BusinessDayDocument, BusinessDayReducer (107)}`. Read `tests/Unit/Domain/Sync/{SyncCases, CaseContext}.php` for how a case's `context` becomes the reducers' context.

New under `packages/pos_rules/lib/src/sync/`:
- `envelope.dart`: `CommandEnvelope.fromJson(Object?)`, strict, throwing `CommandRejected(invalid_command, problems)` with every problem by JSON path, as `PayloadReader` does, plus `toJson()`. `payload_reader.dart`.
- `commands.dart`: a sealed `SyncCommand` (`type`, `toPayload()`, `fromPayload`) for T4's types. `CommandTypes.known` lists every contract type, so an unported one reads as not yet supported, distinct from `unknown_command_type`.
- `rejection.dart` (`RejectionCode` as a `ValueEnum`, `CommandRejected`), `flags.dart` (`FlagCode`, `Flag`), `CommandApproval(staffId, Permission)` (the envelope's `approval`).
- `documents/`: `OrderDocument`, `BusinessDayDocument`, `DrawerSessionDocument`, `ClockEntryDocument`, each with `fromJson` and a `toJson` that gives the same JSON back (call 2).
- `context.dart`: `ReducerContext` with the README's keys (`terminal`, `settings`, `items`, `modifierGroups`, `discounts`, `staff`, `orders`, `businessDays`, `drawers`, `clockEntries`). It is plain data and synchronous: the app loads it before applying.
- `order_reducer.dart`, `business_day_reducer.dart`. The day's ID is UUIDv5 of the date in the outlet's ID (add `uuid` to the package).
- `records.dart`: `RecordType` (`order`, `business_day`, `drawer_session`, `clock_entry`), `RecordRef(type, id)`, and `recordsOf(CommandEnvelope) → List<RecordRef>`. It is a list because T6's `PaymentTaken` touches the order and the drawer session.
- `sync_reducers.dart`: `SyncReducers.apply(RecordDocument? state, CommandEnvelope, ReducerContext) → RecordDocument`. It throws `CommandRejected`, or `UnsupportedCommand` for a type still to come.
- `time.dart`: parse RFC 3339 with an offset; format UTC with milliseconds and `Z`.

Export them from `lib/pos_rules.dart` with explicit `show` lists, as T2 does.

### Part 2: the store (drift schema v2)

In `lib/core/database/tables.dart` (or a `sync_tables.dart` beside it), with `@DriftDatabase(tables: …)` at `app_database.dart:19` and `schemaVersion` at :27:

| Table (data class) | Columns |
|---|---|
| `sync_state` (`SyncStateRow`) | `device_id` pk, `last_issued_sequence`, `cursor`?, `feed_shape`, `pulled_at`?, `pushed_at`?, `blocked_code`?, `blocked_at`? |
| `outbox` (`OutboxCommand`) | `command_id` pk, `sequence` unique, `type`, `envelope` (JSON as sent), `outlet_id`, `status` (`pending`, `rejected`), `created_at`, `attempts`, `last_attempt_at`?, `code`?, `message`?, `problems`? (JSON), `answered_at`? |
| `orders` (`StoredOrder`) | `id` pk, `status`, `type`, `counter_id`, `business_date`, `number`, `display_number`, `opened_at`, `closed_at`?, `changed_at`, `document`, `server_document`?, `server_revision`?; index (`counter_id`, `business_date`, `number`), index `status` |
| `business_days` (`StoredBusinessDay`) | `id` pk, `business_date` unique, `status`, `changed_at`, `document`, `server_document`?, `server_revision`? |
| `drawer_sessions` (`StoredDrawerSession`) | `id` pk, `counter_id`, `business_date`, `status`, `changed_at`, `document`, `server_document`?, `server_revision`? |
| `clock_entries` (`StoredClockEntry`) | `id` pk, `staff_id`, `business_date`, `clocked_out_at`?, `changed_at`, `document`, `server_document`?, `server_revision`? |
| `catalog` (`StoredCatalog`) | `outlet_id` pk, `version`, `etag`, `document` (JSON), `fetched_at`, `checked_at` |

The projections are written with the document, never alone, as the backend's `OrderStore` does. The outbox needs no record columns: `recordsOf` reads the envelope, and pending commands are few.

- **Migration**: bump to 2, run `fvm dart run drift_dev make-migrations`, then `onUpgrade: stepByStep(from1To2: …)` (now an empty `onUpgrade` at `app_database.dart:32`): create the seven tables, and insert `sync_state` from the `devices` row (`last_issued_sequence = last_sequence`). The README's "The local store" gives the steps.
- `clearAll()` (`app_database.dart:39`): see "For the user" for what a revoked device keeps.
- `DeviceRepository.pair` (`device_repository.dart:53–114`, `clearAll` at :108–111) writes the `sync_state` row (`last_issued_sequence = device.last_sequence`, no cursor). `refresh` (:118–143) also raises `last_issued_sequence` to the server's `last_sequence` when that is higher.

### Part 3: the sync engine (`lib/features/sync/`)

- `data/outbox_store.dart`, `OutboxStore`: `pending({int limit = 100})` in sequence order; `watchPending()`; `answer(results)`; `renumberFrom(int next)`; `pendingFor(RecordRef)`; `pruneRejected(now)`.
- `data/record_store.dart`, `RecordStore`: `read(RecordRef)`; `saveLocal(RecordRef, document)`; `applyServer(type, id, document)`, which refolds the pending commands; `replaceSnapshot(changes)`; `refold(RecordRef)`; `prune(now)`; `watchOpenOrders()`; `watchBusinessDays()`.
- `domain/local_context.dart`: `Future<ReducerContext> loadReducerContext(...)`. Terminal from the device row; settings from the catalogue plus the outlet's timezone; items, groups and discounts from the catalogue (all active; `available` = `availability.pos`); staff from the store (active, at the outlet); orders, days, drawers and clock entries from the records.
- `domain/sync_outbox.dart`, `SyncOutbox.submit(List<SyncCommand> commands, {required String staffId, CommandApproval? approval}) → Future<List<RecordDocument>>` (`CommandApproval(staffId, Permission)` is the envelope's `approval`, in `pos_rules`; T3's `Approval{approverId, reasonId}` is the dialog's answer). In one transaction: load the context; for each command make a `command_id` (UUIDv7, lowercase), take the next sequence and `occurred_at`; apply with `SyncReducers`; write the records' `document` and the outbox rows; save `last_issued_sequence`. Then nudge the engine. A local refusal throws `CommandRejected` and stores nothing. A list, because T5 sends `OrderOpened` with the first `LinesAdded` (notes-B5).
- `domain/sync_engine.dart`, `SyncEngine` (keepAlive Notifier; state `SyncStatus`). `syncNow()` is single-flight: a call during a run queues one more run. One run:
  1. **Push** in batches of ≤100 in sequence order through `api.sync2.terminalSyncCommands`. Each command is a `TerminalSyncCommandsRequestCommandsItem(commandId:, sequence:, additionalProperties: rest of the envelope)`. The answers:
     - `accepted`, or `duplicate` of an accepted one: delete the row.
     - `rejected`, `duplicate` of a rejected one, or `command_id_conflict`: mark the row rejected with its code, message and problems, and refold its records (a record with no `server_document` and nothing pending is deleted).
     - `sequence_gap`: `renumberFrom(next_sequence)`, then push again.
     - `sequence_conflict`: read `GET /device`, renumber from `last_sequence + 1` once. A second one blocks.
     - Batch 422: blocked.
     - Unreachable, timeout or 5xx: back off, and stop this run before pulling.
     - 401: T3's revocation path.

     After each answer, `devices.last_sequence = next_sequence - 1`.
  2. **Pull** from the stored cursor through `terminalSyncChanges(cursor:, limit: 500)`, until `has_more` is false, one transaction per page, cursor saved with the page.
     - No cursor, or `feed_shape` changed: a snapshot. `replaceSnapshot` sets the server documents; it deletes the records not in it, except those the outbox holds a command for, which are left as they are.
     - 410 `cursor_expired`: push all, then snapshot. 422 `invalid_cursor`: snapshot.
     - `catalog_version` ≠ the stored version: `CatalogRepository.refresh()`.
     - Then prune (call 14).
- `domain/order_numbers.dart`: `Future<int> nextOrderNumber(String businessDate)`. One more than the larger of `devices.last_order_number` (when the device's business date is that date) and this counter's highest local number on the date. T3's `refresh()` overwrites `last_order_number` from the server, which doesn't know offline numbers yet.
- `domain/ids.dart`: `String newId()`, a lowercase UUIDv7, for T5's orders and lines.
- `data/sync_api.dart` (optional): a thin layer over the generated client that turns 410 and 422 into typed results.

### Part 4: the catalogue (`lib/features/catalog/`)

- `data/catalog_repository.dart`, `CatalogRepository`:
  - `refresh() → Future<bool>` (changed) sends `If-None-Match` with the stored `etag`. A 304 is `ApiBadResponse(status: 304)`, as staff's (`staff_repository.dart:30–38`): it updates `checked_at`. A 200 replaces the row in one transaction (the device still the same, as `StaffRepository._replace` checks), then refreshes staff.
  - `watch()`.
- `domain/catalog.dart`, `Catalog`: wraps `CatalogResource` with `version`, `fetchedAt`, `settings`, `charges` (pos_rules `Charges`), `item(id)`, `modifierGroups(item) → List<ModifierGroup>`, `discount(id)`, `reasons(ReasonKind)`. Only what the reducers' context and T5 need now. `catalogProvider` is a `Stream<Catalog?>`, null until the first fetch.

### Part 5: the app's wiring and screens

- `features/shell/domain/pending_sync.dart:7–8`: `pendingSyncCount` comes from `OutboxStore.watchPending()`, as distinct order IDs (call 8). The banner (`mode_banner.dart:26–50`) and the top bar (`top_bar.dart:229–240`) already read it.
- `features/shell/ui/connection_poller.dart`: watch `syncEngineProvider` so it runs while the app does; `onResume` calls `syncNow()` too. The engine listens to `connectionMonitorProvider` for Offline→Online, as `StaffSync` does (`staff_sync.dart:37–41`).
- **The banner's states**:

  | State | Banner (`ModeBanner`) | Top bar |
  |---|---|---|
  | Online, nothing pending | none (`h03`) | Online |
  | Online, sending | none | Online |
  | Offline, N orders pending | navy: "Offline since {time}. Cash and kitchen printing still work, and N orders are waiting to sync." (N = 0 drops the clause: `bannerOffline` exists) | Offline (N), or Offline at 0 |
  | Training and offline | amber, one line: "Training mode, offline since {time}. N orders waiting to sync." (`h02`) | Offline (N) |
  | Blocked (call 10) | navy: the blocked text (new string), in place of the offline one when both apply | as the connection |
  | Back online, N > 0 sent | none; toast "Back online, N orders synced" | Online |

  The toast comes from a listener on the engine's status, placed with the poller above every screen so the lock screen gets it too.
- **The business day** (`features/lock/domain/business_day.dart:61–112`): build the state from the local `business_days` records once the first pull is done (`sync_state.cursor` set), else from the device row as now:
  - the latest open day: `PreviousDayOpen` if before today, else `BusinessDayOpen`;
  - else the latest closed day: `BusinessDayClosed(closed:, next: max(day after, today))`.

  `openNext` becomes `Future<void> open(Approval approval)`: `SyncOutbox.submit([BusinessDayOpened(next)], staffId: signed-in staff, approval: CommandApproval(approval.approverId, Permission.openBusinessDay))`. `_openedHere` goes. The call site is `day_closed_view.dart:38–53` (:48); its toast stays.
- **Cash & Setup** (`cash_setup_page.dart:37–80`, `_SettingRow` at :124): the Menu sync row ("Synced {time}" from `fetched_at` or `checked_at`, whichever is later; Sync now runs `syncNow()` then `CatalogRepository.refresh()`; offline, a toast that it needs a connection), and the debug Test sale row (call 16).
- **Strings** in EN, MS and ZH (MS and ZH marked for review, as T1 did): the back-online toast, the blocked banner, the Menu sync row, the Test sale row, the Sync now failure.
- **README**: "The local store" for v2, and a new "Sync" section: the outbox, the engine's run, the two documents, how a later slice adds a command (pos_rules: the command, the reducer's handling, the case file moved off the deferred list; the app: `recordsOf`, the screen calls `submit`).

## Tests

**`pos_rules`** (`fvm dart test`):
- `test/sync/support/sync_cases.dart` reads `apps/pos/resources/contracts/sync/cases/*.json` in place, as T2's `rule_cases.dart` does. It builds the `ReducerContext` from each case's `context` (file keys replaced by the case's), applies the commands, and compares canonical JSON: key order ignored, times UTC ms.
- One test file per T4 case file (`open`, `lines`, `flags`, `envelope`, `day`), and `status_test.dart` for its T4 cases.
- `sync_case_files_test.dart` fails when a case file is neither run nor listed as deferred with its slice (table in call 1), or when a skipped case holds a command type not on the deferred list.
- `documents_round_trip_test.dart`: every `state` and `expected` document in **all twelve** case files survives `fromJson` → `toJson` unchanged.
- JSON Schema checks with the `json_schema` package, if it reads draft 2020-12 with `$ref` across files (check, record which): every envelope the Dart commands build, and every document the Dart reducers give, against the schemas. If it can't, say why in the notes.
- The no-floating-point scan already covers `lib/`.

**The app** (`fvm flutter test`):
- **Migration**: v1 → v2 through the generated helpers, and v1 with a device row gives the `sync_state` row (drift's data-integrity check).
- **`SyncOutbox`**:
  - consecutive sequences from `last_issued_sequence + 1`, across a reopened database;
  - a two-command submit is atomic;
  - a local refusal stores nothing;
  - the record's document is updated.
- **The engine against a fake server.** `test/helpers/fake_sync_server.dart` is a protocol fake over `FakeAdapter` that runs the Dart reducers as the server, with its own feed and cursor. It can lose an answer after applying, refuse, answer 410, 422 or 401, report a gap or a conflict, and fail with a 5xx. Cases:
  - offline submits, then reconnect: pushed, pulled, `document == server_document`;
  - a lost answer is retried as `duplicate`, and lines don't merge twice;
  - no pull while a push is unanswered;
  - rejected: the local effect is undone, and a rejected `OrderOpened` removes the order;
  - a gap renumbers;
  - a conflict renumbers from `GET /device`; a second one blocks;
  - `cursor_expired`: push, then snapshot;
  - a snapshot keeps records with pending commands and drops the others;
  - another device's change is refolded under a pending local command;
  - 150 pending commands go in two batches;
  - pruning;
  - a feed change of an unknown type is skipped, with the cursor moved on;
  - a revoked token keeps or clears unsent commands as "For the user" decides.
- **Catalogue**: refreshed when `catalog_version` changes; `If-None-Match` sent; a 304 keeps the row; a 200 replaces it and refreshes staff.
- **Business day**: the state from records (open, previous open, closed, before the first pull); Open business day submits `BusinessDayOpened` with the approval and opens the day at once, offline.
- **Shell**: the pending count from a real outbox (orders only, distinct); the back-online toast (N > 0, none at 0); the blocked banner; the Menu sync row.
- **`nextOrderNumber`**.

**Goldens at 1280×800**, each compared with its screen and measured as T3's were:
- `a06` redrawn with 3 orders pending (the banner's whole sentence);
- `h02`: training and offline, 3 pending, over Cash & Setup (its banner and top bar against `h02`'s top 110 px);
- `h03`: back online, with no banner.

The existing banner goldens stay as they are.

## On the emulator, against the real backend

- **Server.** Run this worktree's backend as T3 did (notes-T3.md, "Backend step": PHP's built-in server on :8799; `php artisan serve` drops `DB_*`). Use a database of its own, so B9's test runs can't wipe it:
  - create `genie_pos_t4` in the shared Postgres container (`docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres createdb -U postgres genie_pos_t4`);
  - `migrate:fresh --force` and `pos:demo` on it;
  - drop it when done.

  Tell the coordinator before you start it. If pairing needs Keycloak and it is stopped (T3 saw a 503), stop and ask: starting the shared stack is the user's call.
- **Online.** Pair (`pos:pairing-code MVM 1`), sign in as Faizal (`098098`), and open the business day. Check that the server took `BusinessDayOpened`: a row in `commands` and the day in `business_days`. Then Test sale twice: the orders on the server, with no flags.
- **Offline.** Stop the server: the banner shows. Test sale three times: "3 orders are waiting to sync", "Offline (3)".
- **Back.** Start the server: the toast "Back online, 3 orders synced", the banner gone, the server's orders and the app's documents alike.
- **Catalogue.** Change an item's price through the admin API or tinker; the app fetches the catalogue (Menu sync's time moves).
- **Screenshots** in `docs/plans/pos/screens-T4/` (1280×800, downscaled as T3's): `h02-offline.png` (training on, with the debug entry), `offline-lock.png` (`a06`), `h03-back-online.png` (with the toast), `menu-sync.png`.
- **Clean up.** Stop the server and the emulator you started, by their PIDs.

## For the user (the build's default meanwhile)

- **Unsent commands on a revoked tablet.** T3 clears the whole store when the token is refused. With an outbox, that throws away sales the server never got (a tablet swapped while it was offline). The decision is put to the user in chat. Until they answer, build the recommended option: keep the outbox rows and the records they touch through a revocation and through the next pairing. Send them after pairing at the **same outlet**, renumbered from the new device's `last_sequence + 1`. Pairing at another outlet first asks to discard them, showing the count. Keep it in `DeviceRepository.forget`/`pair` and `clearAll({bool keepUnsent})`, so it is easy to drop.

## Checks before handing back

- `fvm flutter analyze` is clean, and `fvm flutter test` passes: the app, `pos_rules` (`fvm dart test` in the package) and `terminal_api`. The dev debug APK builds.
- Each golden has been opened next to its screen, and the differences are listed in the notes.
- `git status` lists only `apps/pos-terminal/**`, `docs/plans/pos/notes-T4.md` and `docs/plans/pos/screens-T4/`.
- B9 is being built in `apps/pos` at the same time. Don't edit `apps/pos/**` (its contracts included) or `docs/plans/pos/plan.md`. If B9 commits contract changes while T4 builds (new cases, `dine_in`, new document fields or feed types), don't chase them: put what they need on the deferred list as T9's, keep the round-trip test to the files as committed, and note it for the coordinator. `tool/client.sh check` noting a newer `openapi.json` is expected: leave the pin at B8.

## What later slices need from T4 (write them in the notes' "For later slices")

- **T5:**
  - `SyncOutbox.submit([...])`, with `OrderOpened` and the first `LinesAdded` together;
  - `nextOrderNumber(date)`, `newId()`;
  - `catalogProvider` and `Catalog`;
  - `RecordStore.watchOpenOrders()`;
  - the bill from `BillCalculator` with `Catalog.charges`;
  - remove the debug Test sale row.
- **T6:**
  - port the discount, payment and completion handlers' cases (`discounts.json`, `payments.json`, `complete.json`);
  - `recordsOf(PaymentTaken)` names the drawer session too.
- **T7:**
  - the drawer and clock reducers (`drawer.json`, `clock.json`), and clock in/out (`a05`, the lock footer, the staff menu);
  - End of day (`POST business-days/{date}/close`, online);
  - the Menu sync row and an "Offline mode test" in g14's Counter & modes;
  - staff on shift from the stored clock entries.
- **T8:**
  - `refunds.json` and `status.json`'s `OrderVoided`;
  - a refund on an order pruned from the store first stores `GET /orders/{order}` as its `server_document`.
- **T9:**
  - `dine_in`, tables, rounds and leases;
  - B9's feed types (raise `feedShape`);
  - Reverb nudges `syncNow()`.

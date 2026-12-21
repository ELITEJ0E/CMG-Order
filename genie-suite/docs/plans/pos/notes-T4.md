# T4 notes: the local store and sync

*The workers' notes for slice T4 ([slice-T4.md](./slice-T4.md)). After a compaction: read this and the map before any
code.*

## Part 1: `pos_rules`, the sync domain (done)

All under `apps/pos-terminal/packages/pos_rules/lib/src/sync/`, exported from `lib/pos_rules.dart` with `show` lists.
Ported from the backend **as committed at `8a3c5893`** (see "B9 in the same checkout" below).

| File | What |
|---|---|
| `time.dart` | `Time.format(DateTime)` → `2026-12-10T06:31:05.120Z` (UTC, ms, `Z`; sub-ms dropped), `formatNullable`, `toMillis(DateTime)` (UTC, sub-ms dropped), `parse(String)` (RFC 3339 with offset → UTC; `FormatException`), `tryParse`, `isDate(y, m, d)`. |
| `rejection.dart` | `enum RejectionCode` (all 32 codes of the README's table, each with `value` and `message`); `CommandRejected` (`code` String, `message`, `problems` Map path→message, `violation` RuleViolation?, `reason` → `RejectionCode?`); constructors `CommandRejected(RejectionCode, {message, problems})`, `.malformed(problems)`, `.violation(RuleViolation)`. `UnsupportedCommand(type)`. |
| `flags.dart` | `enum FlagCode` (28, as PHP); `Flag(FlagCode, Map detail, commandId)`, `Flag.raw({code, detail, commandId})` (any code string), `knownCode`, `toJson()`. |
| `payload_reader.dart` | `PayloadReader.of(Object? json, [String path = ''])`, a port of PHP's `PayloadReader` (`uuid`, `uuid7`, `integer`, `sen`, `string`, `boolean`, `oneOf`, `date`, `timestamp`, `object`, `fields`, `objects`, `uuid7s`, `problem`, `finish`). |
| `envelope.dart` | `CommandApproval(staffId, Permission)`; `CommandEnvelope({commandId, sequence, type, occurredAt, staffId, approval, payload})`, `CommandEnvelope.of(SyncCommand, {commandId, sequence, occurredAt, staffId, approval})`, `CommandEnvelope.fromJson(Object?)` (strict, as the server), `withSequence(int)`, `toJson()`. `occurredAt` is normalised with `Time.toMillis`. |
| `commands.dart` | `CommandTypes.known` (all 24 contract types); sealed `SyncCommand` (`type`, `toPayload()`, `static parse(CommandEnvelope)`); sealed `OrderCommand` (`orderId`); `OrderOpened`, `LinesAdded` (+ `NewLine`), `LineChanged`, `LinesRemoved`, `OrderNoteSet`, `OrderHeld`, `OrderResumed`, `OrderCancelled`, `BusinessDayOpened`; `OrderLimits`. A known type not ported throws `UnsupportedCommand`; an unknown one `CommandRejected(unknown_command_type)`. |
| `documents/` | One library (`documents.dart` + parts) so `RecordDocument` is sealed: `OrderDocument` (29 fields, PHP's key order; `copyWith`, `line`, `discount`, `payment`, `refund`, `hasPayments`, `mergesLines`, `settled`, `rounding`, `collected`, `refundedUnits`, `leftToRefund`…), `OrderLine`, `SoldOption`, `OrderDiscount`, `DiscountTerms`, `Payment`, `Tender`, `ReceiptRequest`, `ReceiptKind`, `Refund`, `RefundedLine`, `RefundPart`, `RefundKind`, `BillTotals`; `BusinessDayDocument` (`copyWith`); `DrawerSessionDocument` (+ `Movement`, `MovementKind`, `DrawerStatus`; `expected` computed); `ClockEntryDocument`. `RecordDocument.fromJson(RecordType, Object?)`, `.toJson()`, `recordType`, `id`, `ref`, `changedAt`, `revision`, `flags`. |
| `context.dart` | `ReducerContext({terminal, settings?, items, discounts, staff, orders, businessDays, drawers, clockEntries})` with lookups (`staffMember`, `item`, `discount`, `orderNumbered`, `receiptTokenTaken`, `dayClosed`, `openDayBefore`, `openDrawer`, `openClockEntry`, `outletSettings`); `Terminal`, `OutletSettings(charges, orderNumberPrefix, cashRounding, timezone)`, `CatalogItem(id, price, modifierGroups: List<ModifierGroup>, active, available)` with `optionPrice`, `CatalogDiscount(id, terms, requiresPermission, days, active)`, `SyncStaffMember(id, role, active, worksAtOutlet)`, `OutletOrder`, `OutletBusinessDay`, `OutletDrawer`, `OutletClockEntry`. |
| `records.dart` | `RecordType` (ValueEnum), `RecordRef(type, id)`, `businessDayId(outletId, date)` (UUIDv5), `recordsOf(CommandEnvelope, {required String outletId})`. |
| `staff_checks.dart` | `StaffChecks.actor`, `.flags`, `.approvalMissing`, `.dayClosed`, as PHP. |
| `order_reducer.dart` | `OrderReducer.apply(OrderDocument?, CommandEnvelope, OrderCommand, ReducerContext)`, `OrderReducer.displayNumber(prefix, counter, number)`. Every check PHP makes for these commands, including `order_has_payment` and no merging once paid. |
| `business_day_reducer.dart` | `BusinessDayReducer.open(...)`, `.openedByRecord(date, envelope, context)` (the server's; ported for completeness). |
| `sync_reducers.dart` | `SyncReducers.apply(RecordDocument? state, CommandEnvelope, ReducerContext) → RecordDocument`. |

Package: `uuid: ^4.7.0` added; dev `json_schema: ^5.2.2`. README: a "Sync" row and the sync-cases rules.

### Decisions

- **`CommandRejected` is not a `RuleViolation`** (that class is sealed in its own library). `SyncReducers.apply` turns
  any `RuleViolation` a reducer throws (`illegal_transition` today) into `CommandRejected.violation(v)`: `code` is the
  rule's code and `violation` the original. So the engine catches one type, and its `code` is what the server answers
  (the backend's `CommandProcessor` answers any `RuleViolation` with its `errorCode()`).
- **`RejectionCode` has all 32 codes of the README's table**: PHP's 28 plus the four B2 rule codes
  (`illegal_transition`, `one_bill_discount_per_order`, `discount_applied_twice`, `discount_not_eligible`), so the app
  can word every refusal. `CommandRejected.code` is a String, so a rule code outside the table would still pass through.
- **Unknown values on the wire** (call 13): documents ignore unknown members; a flag's code is kept as a String
  (`Flag.code`, `knownCode` for the enum); any other unknown enum value (status, tender, kind…) is a `FormatException`,
  so the app keeps the document as sent and folds nothing onto it. Commands are read strictly, as the server reads them.
- **A flag's `detail` that is `[]`** (PHP writes an empty array so) reads as `{}`. None in the cases today.
- **`ReducerContext.settings` is nullable**: `day.json` and `clock.json` contexts have none. The order reducer reads
  `outletSettings`, a `StateError` without them.
- **`StaffMember` is `SyncStaffMember`** in Dart: the app's drift table `StaffMembers` generates a `StaffMember` data
  class, and both are visible through `package:pos_rules/pos_rules.dart`.
- **Times**: documents keep `DateTime`s in UTC; `toJson` writes them with `Time.format`. The envelope keeps
  `occurredAt` at millisecond precision, so the device applies a command at exactly the time the server will read.

### Deviations from the map (record of calls changed)

- **`recordsOf(CommandEnvelope, {required String outletId})`**, not `recordsOf(CommandEnvelope)`: a business day's ID
  is the UUIDv5 of its date in the outlet's ID, which the envelope does not carry. The engine has the outlet from the
  device row.
- **`ReducerContext` has no `modifierGroups` list**: each `CatalogItem` holds its `ModifierGroup`s (with `isRequired`
  from the item's link), as PHP's `CatalogItem` does. The loader resolves the links once; the reducer never meets a
  missing group. Test support resolves them the same way (`contextOf`), a `StateError` for a missing group, as PHP's
  `CaseContext` throws `LogicException`.
- **`CatalogDiscount` has no `code`/`name`**: PHP's has none either (the order keeps the device's). T6 adds them if a
  flag needs them.

### Where PHP and Dart differ, and what this package does

Checked by a differential run (5,718 malformed and valid envelopes, every T4 type, through PHP 8.5's
`CommandEnvelope::fromArray` + `CommandTypes::parse` at `8a3c5893` and through Dart's): identical codes and problem
paths, except lone surrogates (below). And 400 random sequences (2,992 order commands: merges, flags, holds, cancels,
missing items, duplicate lines, unknown staff, closed day, duplicate numbers) through PHP's `OrderReducer` and Dart's
`SyncReducers.apply`: identical documents and refusals at every step. (Scripts not kept: they lived in the scratchpad.)

- **PHP reads `[]` and `{}` alike, and an object keyed `"0"`, `"1"`, … in order as a list.** `PayloadReader` mirrors
  it: an empty list is an empty object, and such an object is a list, not an object. So `"options": {}` is accepted as
  no options on both sides, though the schema says array. A backend nit, not fixed here (no `apps/pos` edits).
- **String lengths are code points** (`mb_strlen`): Dart counts runes. A lone surrogate (`"\ud800"`) is refused by
  PHP's `json_decode` before the reader (a malformed request); Dart's `jsonDecode` accepts it, so the reader refuses
  it as an invalid string (`invalid_command`). Never sent by the app.
- **Times**: PHP's `createFromFormat` takes an offset up to ±99:99 (as hours and minutes, so `+99:99` is 100 h 39 m),
  a fraction of 1–6 digits (`.1` is 100 ms), and rolls 30 February and hour 24 over, which its format-back check then
  refuses. `Time.tryParse` gives the same answers.
- **The case context**: PHP's `CaseContext` reads each `settings` key only when a reducer asks. `open.json`'s prefix
  case leaves out `cash_rounding` and `timezone`; the Dart test support defaults them (`false`, `UTC`). A case that
  leaves out a key its commands read would pass in Dart and fail in PHP: none does today (T6: `PaymentTaken` reads
  `cash_rounding`, `DiscountApplied` reads `timezone`).

### Tests (`fvm dart test` in `packages/pos_rules`)

- `test/sync/support/sync_cases.dart`: reads `contracts/sync/cases/*.json` in place; `contextOf(Json)` builds the
  `ReducerContext`; `checkCase` runs a case through `CommandEnvelope.fromJson` and `SyncReducers.apply` as PHP's
  `ReducerCasesTest` does (an error case's earlier commands apply; the last is refused with the code, and the problems'
  paths as a set). Lists: `caseFileNames`, `runFiles`, `deferredFiles` (file → slice), `deferredCommands` (type →
  slice). `POS_CONTRACTS=<contracts folder>` reads another copy (also honoured by T2's `rule_cases.dart`).
- `test/sync/cases/{open,lines,status,flags,envelope,day}_test.dart`: status.json's 8 OrderVoided cases skip as T8's.
- `sync_case_files_test.dart`: every case file run or deferred (never both), one test per run file, the README lists
  each, `CommandTypes.known` = `commands/*.schema.json`, every type parsed or deferred, and only status.json skips.
- `documents_round_trip_test.dart`: every `state` and `expected` in all 12 files: `fromJson` → `toJson` unchanged (and
  through `jsonEncode`).
- `schemas_test.dart`: `json_schema` 5.2.2 **does read draft 2020-12 with `$ref` across files** (a `RefProvider.sync`
  maps `https://pos.genie.test/contracts/sync/…` to the folder; a negative check proves refs resolve). Every document
  and applied command in the 12 files matches its schema; every command of the run files rebuilt through the Dart
  command classes gives the same payload back and matches; every document the Dart reducers answer matches.
- `sync_domain_test.dart`: `Time`, PHP's JSON reading, `recordsOf`, `SyncReducers.apply`'s wrapping and wrong-state
  `ArgumentError`.

Counts, against the contracts as committed (`git archive 8a3c5893 apps/pos/resources/contracts`, then
`POS_CONTRACTS=…`): **1,128 passed, 8 skipped** (was 380 before T4). `fvm dart analyze`: clean. The app's
`fvm flutter analyze`: clean; `fvm flutter test`: 122 passed.

### B9 in the same checkout

B9 is editing `apps/pos` in this worktree, uncommitted (order fields `table_id`, `guests`, `seated_at`, `rounds`,
`bill_printed_at`, `bill_printed_by`, `merged_into`; order status `merged`; types `OrderSeated`, `OrderMoved`,
`OrdersMerged`, `RoundSent`, `LineVoided`, `LinesTakeawaySet`, `BillPrinted`; case files `merge`, `tables`, `rounds`;
changes to open/lines/flags/status/envelope cases and to `rules/transitions.json`). Run in place against that working
tree, `fvm dart test` fails (~360 tests: T2's `transitions` `merged` cases, the round trip of every order document,
the new files and types in the coverage test). As the map says, not chased: once B9 commits, T9 (or the coordinator)
adds the new fields to `OrderDocument`, `merged` to `OrderStatus`, the new types to `CommandTypes.known` and
`deferredCommands` as T9's, and the new files to `deferredFiles`.

### For Part 2 (what the engine calls)

- **Build a command**: the typed classes (`OrderOpened(orderId:, orderType:, number:, businessDate:)`,
  `LinesAdded(orderId:, lines: [NewLine(...)], bill: BillTotals)`, …), then
  `CommandEnvelope.of(command, commandId: <UUIDv7 lowercase>, sequence: n, occurredAt: DateTime.now(), staffId: …,
  approval: CommandApproval(staffId, Permission)?)`. `toJson()` is the wire form; `Time.format` writes every time.
- **Store a command**: `envelope.toJson()` as the outbox row; read back with `CommandEnvelope.fromJson`.
  `withSequence(n)` re-numbers one (on `sequence_gap` resubmission, if the engine ever needs it).
- **Which records**: `recordsOf(envelope, outletId: device.outletId)` → `List<RecordRef>` (one today). Throws as
  `SyncCommand.parse` does.
- **Apply locally**: `SyncReducers.apply(stateOrNull, envelope, context)` → `RecordDocument`; store `toJson()` and the
  projections (`OrderDocument` fields, `BusinessDayDocument.status`/`businessDate`). Refusal: `CommandRejected`
  (`code`, `message`, `problems`) — store nothing. `UnsupportedCommand`: a type a later slice adds.
- **Read feed documents**: `RecordDocument.fromJson(RecordType.values.byValue(change.type), change.document)`;
  `FormatException` for a document the app cannot read (keep the JSON, fold nothing onto it).
- **Context**: build `ReducerContext` from the store: `Terminal(deviceId, outletId, counterId, counterNumber)`,
  `OutletSettings(charges: Charges(...), orderNumberPrefix, cashRounding, timezone)`, `CatalogItem`s with their
  `ModifierGroup`s (`isRequired` from the item's link; options active only), `SyncStaffMember`s, and the records'
  `OutletOrder`/`OutletBusinessDay`/`OutletDrawer`/`OutletClockEntry`.
- **Times**: `Time.format`/`Time.parse`; never `toIso8601String`.

### For T6 and later

- `PaymentTaken`'s drawer session is not in the envelope: PHP's reducer takes `context.openDrawer(counterId)` and
  files it on the payment (`drawer_session_id`). `recordsOf` must name it from the context (or the payment after the
  reducer), so it will need the context, or the engine reads it off the applied order.
- `DiscountApplied`'s day check uses the outlet's time zone (`OutletSettings.timezone`, IANA): pure Dart has no tz
  database; T6 needs one (e.g. the `timezone` package's data) or the offset from the catalogue.
- To add a command: its class in `commands.dart` (and `SyncCommand.parse`), the reducer's branch, the type off
  `deferredCommands`, the file off `deferredFiles` with a `test/sync/cases/<file>_test.dart`, and its exports.

## Parts 2–5 (worker 2)

Contracts for tests: `git archive 7867345c apps/pos/resources/contracts | tar -x -C <scratchpad>/contracts`, then
`POS_CONTRACTS=<scratchpad>/contracts/apps/pos/resources/contracts` (coordinator: 7867345c, not HEAD, as B9 commits).

### Progress log

- Part 2 store: `lib/core/database/sync_tables.dart` (7 tables), schema v2, `from1To2` step, migration test (4 pass).
- Part 3 engine written (no tests yet): `features/sync/{data/{outbox_store,record_store,sync_state_store,sync_api}.dart, domain/{sync_engine,sync_outbox,local_context,order_numbers,ids,test_sale}.dart}`.
- Part 4 catalogue: `features/catalog/{domain/catalog.dart, data/catalog_repository.dart}`.
- Part 5 wiring written: pending count from outbox; DeviceRepository (sync_state on pair, raiseIssued on refresh, option B keep/renumber, `unsentCount()`); pairing confirm dialog; business day from records + `open(Approval)`; banner blocked state; poller resumes engine + back-online toast; Cash & Setup Menu sync + debug Test sale; strings EN/MS/ZH. pumpPosApp overrides `syncEngineProvider` with `FakeSyncEngine(sync)`, `catalogProvider` (`catalog:`), stored days and sync row. g15/g16/g18 redrawn (Cash & Setup behind has the two new rows). Analyze clean, 125 tests pass.
- Tests: `test/helpers/{fake_sync_server,till,catalog_fixtures}.dart`; `test/features/sync/sync_engine_test.dart` (21),
  `sync_outbox_test.dart` (5), `catalog/catalog_test.dart` (5), `lock/business_day_test.dart` (7),
  `shell/shell_sync_test.dart` (8), pairing page +1 (unsent confirm), device repository +2 (sync count). Goldens a06
  (redrawn with 3 pending), new `t4_golden_test.dart` (h02, h03, h03 toast, blocked banner); g15–g18 redrawn.
- After review of my own diff: the push loop sets aside an envelope it can't read (`unreadable_command`) rather than
  send `null`s; an answer that leaves a sent command unanswered (no gap, no conflict) blocks as `unknown_outcome`, so
  nothing is resent for ever (test); a third `sequence_gap` in one run blocks (`sequence_gap`). `BusinessDay.open`
  falls back to the approver as actor when no one is signed in (it can't happen from the shell; it no longer throws).
- README: "The local store" for v2, new "Sync" section.
- Checks: `fvm flutter analyze` clean; `fvm flutter test` 178 pass; pos_rules 1,128 pass / 8 skipped (with
  `POS_CONTRACTS` at 7867345c); terminal_api 1 pass; `fvm flutter build apk --flavor dev --debug
  --dart-define-from-file=config/dev.json` builds.

### Calls changed from the map, and why

- **Accepted rows stay until the next pull** (status `accepted`), not deleted on the answer: between the push and the
  pull the record's `server_document` is still the old one, so a refold (after a rejection in the same batch) must
  fold the accepted commands too, or their effects vanish until the pull. `applyServer` folds pending only; `refold`
  folds pending + accepted; the pull ends with `clearAccepted`.
- **`outbox.sequence` is unique among non-rejected rows only** (a partial unique index): `command_id_conflict` gives its
  number back, so a rejected row can share a number with the command sent after it.
- **`nextOrderNumber(AppDatabase db, String businessDate)`** takes the database (it runs inside `submit`'s transaction
  in T5).
- **`submit` uses `recordsOf(envelope).first`**: every command T4 and T5 send touches one record. T6's `PaymentTaken`
  (order + drawer) needs the loop over all of them.
- **A business day row for a date replaces another ID's row for that date** (`business_date` is unique; a day opened
  offline under the tablet's ID and the server's under its own would collide). Both use UUIDv5 of the date, so it only
  happens with a different outlet ID.
- **The answer is read whole before acting**: all results are applied (accepted, rejected) first, then a conflict or
  gap renumbers. `devices.last_sequence = next_sequence - 1` after each answer, as the map says.
- **A blocked outbox still pulls**; an outcome the app can't read, or a missing answer, blocks as `unknown_outcome`.
- **The back-online toast lives in `ConnectionPoller`** (above every screen), from `SyncStatus.backOnline` (a serial,
  so the same count twice still shows). It shows only when a run after an Offline→Online push sent N > 0 orders.
- **Sync now** compares the catalogue's version before and after `syncNow()` + `CatalogRepository.refresh()`, since
  the pull may have fetched the new catalogue itself.
- **`pumpPosApp` fakes sync** (`FakeSyncEngine`, catalogue, stored days and sync row as values), so widget tests need no
  database.
- **Option B's pairing prompt comes before the code is used**: the outlet isn't known until the server answers, so the
  pairing page asks whenever unsent commands exist ("Pair this tablet? N orders not sent"), and `pair` keeps them only
  if the new device is at the same outlet. To drop B for A: `forget` calls `clearAll()`, `pair` drops `_keptCommands`,
  the pairing page drops `_confirmUnsent`.
- **Edge (option B)**: commands accepted under the old device but not yet pulled are deleted with the device on
  revocation, so they are never resent; commands sent but unanswered when the token was refused are kept and resent
  under the new device, where the server answers `command_id_conflict` (the server has them already): they are marked
  rejected and refolded, and the next pull brings the server's documents. Harmless, but the rejected list shows them.
- **The Test sale is debug-only** (`kDebugMode`), as the map says; it fails with a toast naming the code (`no_catalog`,
  `day_not_open`, `nothing_to_sell`, or the reducers').
- **Strings**: MS and ZH carry `x-review` ("needs a native speaker's review"), as T3's.

### Golden comparisons (1280×800)

- **a06** (lock, offline, 3 pending) against `a06`: the banner ("Offline. 3 orders waiting to sync.") and its 48 px
  height match; the rest are T3's known differences.
- **h02** (training + offline, 3 pending, over Cash & Setup) against `h02-offline.png`'s top 110 px: banner text spans
  x 17–484 in both, y 79–95 here against 79–94 (1 px, font rasterising); End training x 1174–1259 against 1174–1258;
  the status cluster ("Offline (3)", time, name) within 2 px. The tabs differ because h02's screen has its own tab
  (Tables), ours Cash & Setup, as the map asks. Below the banner, ours is today's Cash & Setup card with Menu sync
  ("Synced 2:10 pm") and the debug Test sale row; h02 has a sales screen (T5's).
- **h03** (back online, no banner): top bar "Online", no banner, the white page starts at y 79 against h03's 80 (1 px). h03's body is
  T5's order screen; ours is the Takeaway placeholder.
- **h03 toast** and the **blocked banner** are our own (no screen draws them): the toast is T3's success toast ("Back
  online, 3 orders synced", green dot, bottom centre); the blocked banner is the ink banner with `cloud-alert`
  ("Orders aren't syncing. A manager can check Devices.").

### For later slices

- **T5**: `SyncOutbox.submit([OrderOpened, LinesAdded], staffId:)` returns the documents; `nextOrderNumber(db, date)`
  inside the same flow; `newId()`; `catalogProvider` / `Catalog` (`reducerItems()`, `modifierGroups`, `charges`,
  `outletSettings(tz)`); `RecordStore.watchOpenOrders()`; the bill from `BillCalculator(catalog.charges)` as
  `test_sale.dart` does. Remove `test_sale.dart` and the debug Test sale row (Cash & Setup) and its strings
  (`settingsTestSale*`, `testSale*`).
- **T6**: `submit` takes `recordsOf(...).first`: loop over all refs for `PaymentTaken`. Port `discounts.json`,
  `payments.json`, `complete.json`.
- **T7**: the blocked outbox has no screen yet: the banner says "A manager can check Devices"; T7's Devices needs the
  rejected rows (`outbox` with `status = rejected`) and `SyncEngine.unblock()`. The Menu sync row moves into the
  rebuilt Cash & Setup. Drawer and clock reducers.
- **T8**: refunds on pruned orders (records final > 48 h are pruned).
- **T9**: B9's contract changes (dine_in, new feed types): raise `SyncEngine`'s `feedShape`, adapt the Dart reducers
  and documents. The fake sync server only knows T4's types.

### What the emulator check needs (not done: waits on the user)

- A database for it on the shared Postgres: `docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres
  createdb -U postgres genie_pos_t4`; `apps/pos` with `DB_DATABASE=genie_pos_t4`: `php artisan migrate:fresh --force`
  and `php artisan pos:demo`.
- Keycloak up (the dev realm); the backend served on :8799 (`php -S 0.0.0.0:8799 -t public` from `apps/pos`, as
  notes-T3), the APK built with `{"FLAVOR": "dev", "API_BASE_URL": "http://10.0.2.2:8799"}`.
- A pairing code (`php artisan pos:pairing-code MVM 1`), Faizal's PIN 098098; then the map's steps (pair, sync, Test
  sale ×3 offline with training on, back online, catalogue change), screenshots into `docs/plans/pos/screens-T4/`.
- The backend at HEAD has B9's contracts; the app speaks 7867345c's. Run it at 7867345c, or expect B9's new feed
  types to be skipped (they are unknown types, so skipped, not an error) and `dine_in` orders to be T9's.

## State at handoff

Parts 2–5 built and checked (see "Progress log"). The emulator check is not done (it waits on the user's database
and Keycloak). Nothing staged or committed. `pin_checker.g.dart` changes only its hash (a build_runner side effect).

## Catch-up to B9 and B10

`pos_rules` was built against the contracts at `7867345c`; B9 (`c1ee51f6`) and B10 (`d8bfc38c`) changed them. Now, in
place (no `POS_CONTRACTS`): `fvm dart analyze` clean, `fvm dart test` in `pos_rules` **1,839 passed, 8 skipped**;
the app's `fvm flutter analyze` clean, `fvm flutter test` 178 passed.

- **Documents** (`order_document.dart`): the order gains `split`, `table_id`, `guests`, `seated_at`, `rounds`,
  `bill_printed_at`, `bill_printed_by`, `merged_into`; each line `round_id`, `void_reason`; each payment `part_id`,
  `receipt_token`; each receipt request `payment_id`. New `Round`, `OrderSplit`, `SplitPart`, `SplitPartLine`,
  `SplitMode`. `hasPayments` is now `holdsPayment` (a payment with something left after its refunds), plus
  `settledNet` and `partPaid(partId)`; `mergesLines` is `!holdsPayment && split == null`. All 12 files' documents
  (the four new ones too, `order_merge`'s `{into, from}` read side by side) round-trip unchanged.
- **Status**: `OrderStatus.merged` (open to merged only; final), as `rules/transitions.json`. The record store's prune
  list gains it.
- **Codes**: `RejectionCode` drops `order_not_closed`, adds `line_not_sent`, `line_voided`, `table_not_found`,
  `order_not_dine_in`, `order_at_table`, `round_exists`, `merge_same_order`, `split_not_found` and the five split
  codes (`split_parts_out_of_range`, `split_amount_not_positive`, `split_amounts_mismatch`, `line_not_on_a_check`,
  `empty_check`): 44 codes. `FlagCode` gains `table_occupied`, `table_inactive`, `sent_lines_cancelled`,
  `split_differs`, `split_part_unknown`, `split_part_overpaid`: 34. A test now compares both enums with the README's
  two tables, so they cannot drift.
- **Commands read** (payload classes with PHP's strictness, `toPayload` writes the same JSON back): `OrderOpened`
  widened (`dine_in`, `table_id`, `guests`, "for a dine-in order only" problems), `OrderSeated`, `RoundSent`,
  `LineVoided`, `LinesTakeawaySet`, `BillPrinted`, `OrderMoved`, `OrdersMerged`, `SplitSet` (with PHP's beyond-schema
  checks), `SplitCleared`. `OrderCommand.deferredTo` is `T9` (B9's seven) or `T6` (split): the reducer and `recordsOf`
  answer `UnsupportedCommand` for them, so the engine behaves as before. **`PaymentTaken` and `ReceiptRequested` have
  no Dart class yet** (they stay T6's, in `deferredCommands`); their widened documents are modelled, their payloads
  are not read.
- **Reducer, ported from PHP**: `OrderOpened` dine-in (`table_not_found` refused; `table_inactive` and
  `table_occupied` flags; `table_id`, `guests`, `seated_at` set); `OrderHeld` of a table's order is `order_at_table`;
  `OrderCancelled` flags `sent_lines_cancelled`; `LinesAdded`, `LineChanged`, `LinesRemoved` drop the split and clear
  the Bill state (`bill_printed_*`); the payment lock is `holdsPayment`; no merging of like lines while a split is
  set. `ReducerContext` gains `tables` (`FloorTable`), `table`, `tableTaken`; `OutletOrder` gains `tableId`, `status`,
  `paymentReceiptTokens`, and `receiptTokenTaken` reads those too.
- **Deferred**: case files `tables`, `rounds`, `merge` to T9 and `split` to T6 (`deferredFiles`); the nine command types
  above in `deferredCommands`. Their reducers (seat, rounds, void a line, takeaway, bill, move, merge, split set and
  clear, and B10's payment, receipt, completing and refund changes: `split_part_*` flags, `settledNet` in
  under/overpaid, `PaymentRefunded` on an open order) are not ported.
- **Extra coverage**: `test/sync/applied_in_deferred_files_test.dart` runs the 21 cases of the deferred files whose
  commands are all applied here (dine-in open, a table's order not held, cancel with sent lines, a bill change
  dropping the split and the Bill state, no like-line merge with a split set). `schemas_test.dart` also reads every
  applied command of every file through the Dart classes and expects the same payload back.
- **PHP and contract**: no disagreement in behaviour. The sync README still says an equal split is "2 to 6 parts" and
  `split_parts_out_of_range` is "other than 2 to 6", while `SplitSet.schema.json` takes 1 to 99 parts and B10's notes
  say 1 or 7 reach `SplitCalculator::equally` and are refused there; the cases follow the notes. T6 reads the code,
  not the README line.

## Catch-up to B11 and B12a

`pos_rules` matched the contracts at `c879f5e1`; B11 (`254fc662`) and B12a (`33973b4e`) changed them. Now, in place
(no `POS_CONTRACTS`): `fvm dart analyze` clean, `fvm dart test` in `pos_rules` **1,984 passed, 8 skipped**; the app's
`fvm flutter analyze` clean, `fvm flutter test` 282 passed (goldens unchanged).

- **Documents** (`order_document.dart`): the order gains `member` (`OrderMember`: `member_id` or null, `captured`,
  `command_id`, `linked_at`, `linked_by`; never personal data); each round gains `status` and `status_at` (`Round`,
  `RoundStatus` with `newRound`, `preparing`, `ready`, `collected`; `Round.inKitchen`). `OrderLine.served()` is added
  (for the T15 reducer; nothing calls it yet). Every case file's documents, `members.json`'s and `kitchen.json`'s
  included, round-trip unchanged.
- **Codes**: `RejectionCode` gains `round_not_found`, `members_not_offered`, `member_window_closed`,
  `member_not_linked`: 48 codes, compared with the README's table by the existing test. No new flag code.
- **Context**: `ReducerContext.membersOffered` (the cases' `cdp`, false when absent); the test runner's `contextOf`
  reads it. Nothing in the reducers reads it yet (T11).
- **Commands read** (PHP's strictness, `toPayload` writes the same JSON back): `MemberLinked`, `MemberCaptured`,
  `MemberUnlinked` (`deferredTo` T11), `RoundStatusSet`, `RoundUncollected` (`deferredTo` T15). `RoundSent`'s reader is
  unchanged: a takeaway may send a round, and the Dart reader never had a dine-in check (its reducer is T9's, and must
  drop the `order_not_dine_in` check B12a dropped).
- **Deferred**: `members.json` to T11, `kitchen.json` to T15 (`deferredFiles`); the five commands in
  `deferredCommands`; `merge.json` was T9's already, so its two new cases come with it. No case file T4/T5 runs needs
  a kitchen reducer, so none was ported: `RoundStatusSet` (forward by rank, a stale move unchanged, Ready or Collected
  serves the round's sent lines, kitchen moves allowed on open, held and sold orders, `order_closed` on cancelled,
  voided and merged, revision bumped even when unchanged), `RoundUncollected` (collected to ready, ready unchanged,
  new or preparing `illegal_transition`) and the three member reducers (open, held or sold order, else
  `order_closed`; `member_window_closed` on a sold order whose closing day is closed; `member_not_linked`; replaces
  any member; merge rule `into.member ?? from.member`) are for T15, T11 and T9.
- **Z-report**: `pos_rules` does not read z-reports, so `kitchen_cleared` needs nothing here (T7's end-of-day screen).
- **A captured member's personal data**:
  - `MemberCaptured` is the only place the phone, name and email exist. Its `toString` names the order only, and the
    payload problems never repeat a value (tested).
  - The order document, and so the record store, holds only `OrderMember`.
  - The command waits in the outbox with its data until sent. `MemberCaptured.redact(envelope)` strips them as the
    server keeps the command (consent stays); `OutboxStore.accept` and `reject` apply it, so neither an accepted row
    (until the pull clears it) nor a refused one (kept 14 days) holds them. Tested in
    `test/features/sync/outbox_store_test.dart`.
  - **For T11**: a redacted `MemberCaptured` no longer parses (`phone` null), so a refold with accepted commands
    (`commandsFor(withAccepted: true)`) skips it. T11's reducer must apply the capture from the envelope alone
    (`command_id`, `staff_id`, `occurred_at`), as the server's reducer does, not by re-parsing a stored payload.
- **App**: `RecordStore.prune` keeps a final order while any of its rounds is not collected (`Round.inKitchen`); its
  48 hours then run from the change that collected the last one. Tests in `test/features/sync/record_store_test.dart`.
  A document the app cannot read is pruned as before. Cancelled, voided and merged orders have no kitchen moves, so
  they are unaffected in practice.
- **PHP and contract**: no disagreement found.

## Catch-up to B14a and B15r

`pos_rules` matched the contracts at `15646705` (after T6); B14a (`517bc46b`) and B15r (`1187c728`) changed them. Built
from notes-B15r.md "For later slices" (not notes-B15.md's, superseded) and notes-B14a.md's T17 list, against a
snapshot of the contracts at `1187c728` (`POS_CONTRACTS=…/contracts-1187c728/apps/pos/resources/contracts`; the live
case files were changing for B4b). Checks: `fvm dart analyze` clean, `fvm dart test` in `pos_rules` **2,330 passed, 8
skipped** (status.json's T8 cases, as before); the app's `fvm flutter analyze` clean, `fvm flutter test` **374 passed**
(goldens unchanged); the dev debug APK builds.

- **Order document** (`order_document.dart`): `tax_invoice` (`OrderTaxInvoice`: `id`, `requested_at`, `requested_by`,
  `approved_by`; never the buyer) and `training_session_id` (null on every order the server keeps), after `member`.
  Both are required members, as `member` is: an order document without them is one the app cannot read.
  `copyWith(taxInvoice:)`. Every case file's documents round-trip unchanged.
- **Training session** (`documents/training_session_document.dart`): `TrainingSessionDocument` (`RecordType.trainingSession`,
  `training_session`; `isOpen`, `copyWith(endedAt, endedBy, flags, changedAt, revision)`), checked against
  `training-session.schema.json` in `schemas_test.dart`.
- **Tax invoice record** (`documents/tax_invoice_document.dart`): `TaxInvoiceDocument` (`fromJson`, `toJson`,
  `feedType = 'tax_invoice'`; `TaxInvoiceKind`, `TaxInvoiceStatus`, `TaxInvoiceProblem`, `TaxInvoiceError`). The
  server's record alone, with no revision, `changed_at` or flags, so it is **not** a `RecordType` or `RecordDocument`.
  No case holds one: `schemas_test.dart` checks what the model writes against `tax-invoice.schema.json`.
- **Commands** (`commands.dart`):
  - `OrderOpened.trainingSessionId`: absent or null reads as null; `toPayload` writes it only when set (the case
    payloads omit it).
  - `TaxInvoiceRequested(orderId, taxInvoiceId, buyer)` with `TaxInvoiceBuyer` (`read(PayloadReader)`, `tinPattern`,
    `phonePattern`), `BuyerIdType` (BRN, NRIC, PASSPORT, ARMY) and `TaxInvoiceAddress` (`countryCode` defaults to
    `MYS`). The limits and messages are PHP's `Einvoice\Buyer::read`; problems are at `payload.buyer.<field>` and
    `payload.buyer.address.<field>` and never repeat a value. `TaxInvoiceRequested.redact(envelope)` sets `buyer` to
    null, as the server's `withoutBuyer` does. `fromPayload(stored: true)` (`SyncCommand.parse(…, stored: true)`)
    reads a null buyer; a fresh one refuses it. `toString` names the order only, and `TaxInvoiceBuyer.toString` gives
    the id type alone.
  - The sealed `TrainingCommand` (`trainingSessionId`): `TrainingStarted` and `TrainingEnded`, each
    `{training_session_id}` and strict.
  - `CommandTypes.known` gains all three.
- **Reducers**:
  - `OrderReducer.apply`:
    1. `OrderOpened` checks, after `order_exists`: `trainingSessionId != null` gives `training_mode` (T16 later
       accepts the terminal's own); a terminal in training gives `training_mode`.
    2. `TaxInvoiceRequested` without `taxInvoicesOffered` gives `tax_invoices_not_offered`, before `order_not_found`.
    3. `_assertMode` (the order's `trainingSessionId` against the terminal's, else `training_mode`), after
       `order_not_found`.
    4. `_taxInvoiceRequested`, ahead of the status switch like `ReceiptRequested`: open, held, completed or
       partially refunded, else `order_closed`; a request already there gives `tax_invoice_exists`; flags
       `approvalMissing(issue_tax_invoice)`; `approved_by` only from an `issue_tax_invoice` approval; no
       `after_day_close`.
  - `BusinessDayReducer.open`: `training_mode` after `actor`.
  - `TrainingReducer.apply` (`training_reducer.dart`): PHP's checks in order (actor, flags; start:
    `training_session_exists`, then `training_in_progress`, flags plus `approvalMissing(start_training_mode)`,
    `approved_by` only from that approval; end: `training_session_not_found` for none or another device's, an ended
    session unchanged, else ended with the envelope's staff and revision + 1).
  - `SyncReducers.apply` and `recordsOf` gain the `TrainingCommand` arm.
- **Codes**: `RejectionCode` gains `tax_invoices_not_offered`, `tax_invoice_exists`, `training_session_exists`,
  `training_in_progress`, `training_session_not_found` and `training_mode`, with PHP's messages. No new flag code.
- **Context**: `Terminal.trainingSessionId` (`inTraining`, `inSession(id)`); `ReducerContext.taxInvoicesOffered` (the
  cases' `tax_invoices`, false when absent). The runner's `contextOf` reads both.
- **Cases**: `caseFileNames` gains `training`, `tax-invoices` and `training-mode`, all three in `runFiles`.
  - `test/sync/cases/` gains `training_test.dart` (11), `training_mode_test.dart` (4) and `tax_invoices_test.dart`.
    The last runs 21 cases: the file has 21, not the 22 notes-B14a.md says.
  - A Dart file name can't hold a hyphen, so `sync_case_files_test.dart` maps underscores back to hyphens, and the
    README says so.
  - `day.json`'s training case runs.
  - Still deferred, with their files:
    - `merge.json` (T9): its two `training_mode` cases and two tax invoice cases. T9's merge must call `assertMode`
      on both orders after the not-found checks, then refuse a source with `taxInvoice` (`tax_invoice_exists`) after
      the open, table and payment checks.
    - `drawer.json` and `clock.json` (T7): their training cases. T7's `DrawerReducer` refuses every drawer command in
      training (`training_mode`); a clock-in is real.
  - The practice cases in `test/practice/` are not run (T16).
- **Tests added**: `test/sync/tax_invoice_and_training_test.dart` covers:
  - the buyer: PHP's strictness, every problem by path, no value in a problem or in `toString`;
  - `redact`, and the stored reading of a redacted buyer;
  - the training commands, and the records they name;
  - `OrderOpened`'s optional session;
  - `Terminal`;
  - `TaxInvoiceDocument` reading.

### The app

- **Store (drift schema 3)**, `make-migrations` run, `from2To3` written, and a v2-to-v3 test added in
  `test/drift/app_database/migration_test.dart`:
  - `training_sessions` (`StoredTrainingSessions`: `RecordColumns` + `device_id`, `counter_id`, `ended_at`);
  - `tax_invoices` (`StoredTaxInvoices`: `id`, `order_id` (indexed), `kind`, `status`, `number`, `document`,
    `received_at`);
  - `devices.tax_invoices` (bool, default false).
  - `feedShape` is 2, so a device's next pull after the upgrade is a snapshot, which holds the open sessions and the
    recent invoices.
  - `clearAll(keepUnsent:)` keeps a session a pending command changes, and clears the invoices.
- **`RecordStore`**:
  - Its switches gain `trainingSession`.
  - `prune` drops ended sessions 48 hours after their last change.
  - `watchOpenTrainingSession(deviceId)` is for T16's banner.
- **`TaxInvoiceStore`** (`lib/features/sync/data/tax_invoice_store.dart`) keeps the feed's records whole, with no fold.
  It has `save`, `replaceSnapshot`, `read`, `watchForOrder`, `prune(now, keep:)`, `taxInvoiceStoreProvider` and
  `orderTaxInvoicesProvider(orderId)`. `prune` drops an invoice whose order is no longer stored once
  `RecordStore.keepFinal` has passed since it arrived. A snapshot's invoice of an order the device doesn't keep (a
  paid order, changed in the last day) stays its 48 hours.
- **`SyncEngine._apply`**: `tax_invoice` changes go to `TaxInvoiceStore` (a snapshot replaces the table); the other
  known types go to `RecordStore` as before. The pinned client's `FeedPageResourceChangesItemType` already passes an
  unknown type through as `Unknown(rawValue)`, so no regeneration was needed.
- **The device's mode**: `loadReducerContext` sets `terminal.trainingSessionId` from the stored open session whose
  `device_id` is the device's. `contextWith` moves the terminal in or out of training when the record is the
  device's own session, so one `submit` can start, end and start again. It now also carries `membersOffered` and
  `taxInvoicesOffered`: the old version dropped `membersOffered`, harmless while the app never set it.
- **`tax_invoices` from the device**:
  - `DeviceRepository.pair` and `refresh` store `devices.tax_invoices` from `PairedDeviceResource` and
    `DeviceIdentityResource`'s `additionalProperties['tax_invoices']` (`offersTaxInvoices`, false when absent).
    `loadReducerContext` reads it into `taxInvoicesOffered`.
  - **For T17**: the pinned `openapi.json` predates B11, so `tax_invoices` (and `members`) aren't modelled.
  - **The `members` bug**: the backend's openapi at `1187c728` types `members` as `string`, while
    `DeviceIdentityResource` sends a boolean (`hasCdp`). A client generated from it would throw on `GET /device`
    and pairing (`json["members"] as String`).
  - **Before regenerating**, fix the backend's annotation. After it, `tax_invoices` becomes a field and
    `additionalProperties` loses it. The test "pairing and GET /device keep whether the outlet issues them" in
    `device_repository_test.dart` then fails until `offersTaxInvoices` reads the field.
- **The outbox**: `TaxInvoiceRequested` is in `_personal`, and `_withoutPersonalData` chains
  `TaxInvoiceRequested.redact`. An accepted or refused request keeps no buyer, so only a pending one holds it.
  Tested in `test/features/sync/outbox_store_test.dart`.
- **`FakeSyncServer`**:
  - It gains `taxInvoices`, `putTaxInvoice` and `taxInvoicesOffered` (also sent as `GET /device`'s
    `tax_invoices`, with `members: false`).
  - An accepted `TaxInvoiceRequested` puts a `requested` record on the feed.
  - The server context reads the device's open session.
  - The snapshot carries open sessions and every invoice.
  - Top-level `taxInvoiceJson(…)`.
- **Tests**: `test/features/sync/tax_invoice_and_training_sync_test.dart` (7) covers:
  - for invoices: request to feed to issue; refused locally when not offered; snapshot replacement and prune;
  - for sessions: training refuses a real order and ending it sells again; start, end and start in one `submit`;
    another device's session leaves this one selling and is in the snapshot; an ended session is pruned.
- **Fixtures**: the order fixtures in `test/features/checkout/support/orders.dart` and `record_store_test.dart` gain
  `tax_invoice` and `training_session_id`. `testDevice` gains `taxInvoices: false`.
- **Not built (other slices')**:
  - No UI: the tax invoice dialog is T17's; the training button, banner and practice store are T16's. T1's stub
    `trainingModeProvider` stays.
  - `training: false` on the receipt document: the Dart side builds none (T12).
  - The pinned client's `GET /orders/{order}` has no `tax_invoices` (T17 and T8, with the regeneration).
- **For T7**:
  - `DrawerReducer` refuses in training.
  - `drawer.json`'s and `clock.json`'s training cases run with their files.
  - The server refuses `POST /business-days/close` in training (`RefuseInTraining`, 409 `training_mode`). So do the
    floor, 86, table lease and member lookup and sign-up. The app hides them in training (T16).
- **For T16**:
  - `OrderReducer`'s `OrderOpened` session check becomes "equal to the terminal's" for practice orders, on the
    practice store only.
  - `_assertMode` already compares against the terminal's session, so a practice order works once its store exists.
  - `TrainingStarted` and `TrainingEnded` go through the outbox as they are.
  - `watchOpenTrainingSession` is the mode's source.
  - A refused `TrainingStarted` refolds the session away (`refold` deletes a record with neither a server document
    nor a foldable command), which turns the mode off.
- **For T17**:
  - The request rules, the outbox redaction, `TaxInvoiceStore`, `orderTaxInvoicesProvider` and `taxInvoicesOffered`
    are in place. The screen sends `TaxInvoiceRequested` with an `issue_tax_invoice` approval for a cashier.
  - Keep the buyer out of logs and state that outlives the dialog.
  - Show the number, status and links from `TaxInvoiceStore`, and "requested" from the order's `tax_invoice` until
    the record arrives.
- **PHP and contract**: one disagreement, the openapi's `members` type, above. The README and the PHP agree with the
  cases.

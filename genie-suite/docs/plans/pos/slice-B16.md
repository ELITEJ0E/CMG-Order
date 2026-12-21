# Slice B16: every stored time is the instant, to the millisecond

*The map for B16's worker, a fix found by B8 and B14c. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos` only (another worker is in `apps/pos-terminal`: leave it alone). Built on 91215bf7 (B14c committed). Read first, and only these:*
- *[code-index.md](./code-index.md) §1 "App, outside the domain", "Database and config", "Tests", and §3;*
- *`notes-B8.md` lines 29–35 (the `commands.occurred_at` fix and the open milliseconds line), `notes-B14c.md` lines 82–87 (the `orders.closed_at` finding);*
- *ADR-050 Decision 2 (`docs/adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md` lines 20–24).*

*Keep notes in `notes-B16.md`. After a compaction, read them and this map before any code. Never migrate the shared dev DB `genie_pos`; tests run on this worktree's own test databases. Bound every command's output (grep `-l`/`-c`/`| head -n 40`, `sed -n` ≤ 60 lines, tests `| tail -n 40`).*

## Goal

- A time a device sends with its offset (`2026-12-10T12:31:05.120+08:00`) is stored in every timestamp column as the same instant (`04:31:05.120Z`), whichever store, model or query writes it.
- Every timestamp column keeps milliseconds, like the documents (`Time::format`) and the APIs (`Timestamp::format`) already do.
- One convention, held in one place (the pgsql connection), so a later slice can't bring the bug back by forgetting a conversion.
- Rows already stored are corrected from their own documents and command envelopes (migration 000020).
- The CDP gets each event's `occurred_at` as the true instant (today it is 8 hours late).
- Out of scope: the Dart app (it sends correct RFC 3339 with offset); re-sending events the CDP already has (dev only; the CDP dedupes by `event_id`).

## Confirmed by failing tests (at 91215bf7)

Written by the map writer, failing now, to pass after B16. Don't weaken them:
- `tests/Feature/TimestampsTest.php` (new, 3 tests; the clock frozen at `2026-12-10T04:31:05.120Z`, so envelopes say `12:31:05.120+08:00`):
  - *an order synced with a +08:00 time is stored as the same instant*: `orders.closed_at`, `orders.changed_at`, `payments.taken_at` hold `12:31:05Z` (8 h late). `orders.opened_at` is right, by luck (see root cause).
  - *a clock entry synced with a +08:00 time is stored as the same instant*: `clock_entries.clocked_in_at` is `12:31:05Z`.
  - *a millisecond timestamp keeps its milliseconds*: `commands.occurred_at` (in UTC since B8) and `commands.received_at` (`now()`) both hold `.000`, not `.120`. **Both suspicions confirmed.**
- `tests/Feature/Terminal/CdpOutboxTest.php`, last test (new): *an event's occurred_at is the instant the device completed the order, whatever its offset (B16)*: the CDP gets `2026-12-10T09:00:00.000Z` for a sale completed at 09:00 in Kuala Lumpur (`01:00:00.000Z`).
- Probe (run by the map writer, then deleted): the three TimestampsTest tests pass with nothing changed but the query grammar's date format set to `Y-m-d H:i:s.vP`. Call 1 is enough for the write paths.

## Root cause

Laravel formats every `DateTimeInterface` it sends to the database with the query grammar's date format, `Y-m-d H:i:s` (`vendor/laravel/framework/src/Illuminate/Database/Grammar.php:280`):
- Eloquent: `HasAttributes::fromDateTime()` (line 1643) uses `getDateFormat()`, which falls back to the grammar's (line 1691). Every model cast `datetime` goes this way.
- The query builder: `Connection::prepareBindings()` (lines 772–785) formats every bound `DateTimeInterface` the same way: `DB::table()->insert()`, `Model::query()->insert()`, `where()`, raw bindings.

That format writes the wall clock with **no offset and no fraction**. Postgres reads it in the session zone (UTC). So a time in the device's offset lands 8 hours late, and every time loses its milliseconds.

The domain keeps the device's offset: `PayloadReader::timestamp()` parses `occurred_at` with `P`, and the reducers copy `$envelope->occurredAt` into `openedAt`, `closedAt`, `changedAt`, `takenAt`, `clockedInAt`, … A record loaded back from its document has UTC times (`Time::format` writes `Z`). Each store writes the whole record on every command, so **a column is wrong only if the command being saved set it**, and a later command on the same record re-saves it right. That is why `opened_at` passed: `LinesAdded` re-saved the order with `openedAt` loaded from the document. So stored data is a mix, and the migration must copy from the documents rather than shift every row by 8 hours.

## Calls this map makes

1. **Fix it at the connection: the pgsql query grammar's date format becomes `Y-m-d H:i:s.vP`.** One place covers Eloquent and the query builder (the `insert()`s in `OrderStore` and `DrawerStore` included). It fixes both bugs at once, the stores don't change, and new code can't bring the bug back. Rejected: converting to UTC in each store, B8's way. That is about 15 sites, it leaves the milliseconds lost, and every new write has to remember it. Rejected: `$dateFormat` on the models. It misses query-builder inserts and bindings. `.v`, not `.u`: `Time` and `Timestamp` truncate to the millisecond, but Postgres would *round* microseconds into a `(3)` column, so a column could end up 1 ms past its document.
   - How: `App\Database\PosPostgresGrammar` extends `Illuminate\Database\Query\Grammars\PostgresGrammar` and overrides `getDateFormat()`. `App\Database\PosPostgresConnection` extends `PostgresConnection` and overrides `getDefaultQueryGrammar()`. Register the connection with `Connection::resolverFor('pgsql', …)` in `AppServiceProvider::register()`. Use `resolverFor`, not `setQueryGrammar()` in `boot()`, because a purged or reconnected connection keeps it (each `--parallel` worker makes its own connection). Nothing else in the repo registers a pgsql resolver (checked).
   - Reading back needs no change. `asDateTime()` tries `createFromFormat('Y-m-d H:i:s.vP', …)`, and when Postgres trims the fraction (`…05+00`) it falls back to `Date::parse()`. Both keep the instant (checked with Carbon).
2. **The pgsql session's time zone is UTC** (`'timezone' => 'UTC'` in `config/database.php`). Postgres's output and its casts (`::date`, `to_char`) then don't depend on the server's default, and they match `app.timezone`. Every bound value carries its offset anyway.
3. **Every `timestamptz` column has precision 3.** 73 columns are `timestamptz(0)` (list under the migration). Once writes carry milliseconds, Postgres would round half of them up to the next second in a `(0)` column. A row written with `next_attempt_at => now()` would then not be due at `now()`, and `cdp_outbox.occurred_at` and `member_captures.captured_at` go to the CDP with milliseconds. So there is one precision, matching `Time` and `Timestamp`. Migration 000020 widens the 73 columns. Postgres doesn't rewrite a table to raise a timestamp's precision, and its indexes stay. Set `Builder::defaultTimePrecision(3)` in `AppServiceProvider::register()` so that `timestampTz()` and `timestampsTz()` default to 3, and add a SchemaTest guard. Leave `failed_jobs.failed_at` alone: it is Laravel's own `timestamp` without a zone, written as UTC, and Postgres ignores an offset on it.
4. **Remove the workarounds the bug caused.** In `CommandProcessor`, drop B8's `setTimezone(UTC)` and its comment. In `Consolidations`, the 24-hour General Public rule goes back to `orders.closed_at <= ?` instead of `(document->>'closed_at')::timestamptz`: that comment would be false after B16, and a plain column is the normal read. `TableLeases::moment()` (it formats `.vP` itself) stays, because it is correct and explicit in raw SQL.
5. **Migration 000020 corrects stored rows from their source of truth, not by shifting them 8 hours.** Each record's document (UTC, with milliseconds) is the source for its own columns. `commands.envelope->>'occurred_at'` (as sent, with its offset) is the source for commands, member captures and OrderCompleted events. Each update runs only where the key is present and the value differs, so it is idempotent and an old document without a key (`seated_at` before B9) never sets a column to null. Columns written from the server's `now()` were already UTC, so they are right to the second. Their lost milliseconds can't be recovered, and they are left as they are.
6. **Down widens nothing back except the precision.** It sets the 73 columns back to `timestamptz(0)`. It doesn't undo the corrections: the old values were wrong, and the code being rolled back reads these columns only to sort, filter and display.
7. The shared dev DB `genie_pos` is at migration 000009 with no rows (read-only check, 2026-12-15), so today 000020 corrects nothing there. It still has to be right for any stack with data. Tell the coordinator before anyone migrates the dev stack.

## Decisions for the user

None. Every choice here is technical and settled above. B16 asks nothing, and the build doesn't wait.

## Inventory: what writes and reads a timestamp column

**Wrong at HEAD: device times, offset dropped (8 h late) and milliseconds dropped.** Each is right after call 1, with no change at the site:

| Site | Columns | Note |
|---|---|---|
| `app/Sync/OrderStore.php` 81–82, 99–103 | orders: seated_at, bill_printed_at, opened_at, held_at, closed_at, changed_at | wrong when the saved command set it |
| `OrderStore` 228 (refund row), 257 (payment row), via `insert()` | refunds.refunded_at, payments.taken_at | written once, by the command that made them: always wrong |
| `app/Sync/BusinessDayStore.php` 43–47 | business_days: opened_at, closed_at, changed_at | Pest's `openBusinessDay()` writes UTC, which is why tests never caught it |
| `app/Sync/DrawerStore.php` 62–66; 83 via `insert()` | drawer_sessions: opened_at, counted_at, changed_at; drawer_movements.occurred_at | movements are rewritten whole: only the newest is wrong |
| `app/Sync/ClockStore.php` 32–36 | clock_entries: clocked_in_at, clocked_out_at, changed_at | |
| `app/Sync/TrainingStore.php` 35–39 | training_sessions: started_at, ended_at, changed_at | |
| `app/Cdp/CdpOutbox.php` 80 (`Carbon::instance` keeps the offset) | cdp_outbox.occurred_at | sent to the CDP 8 h late (`DeliverCdpEvents` 182) |
| `app/Cdp/MemberCaptures.php` 83 | member_captures.captured_at | |
| `app/Sync/CommandProcessor.php` 427–428 | commands.occurred_at | offset right since B8; milliseconds dropped |

**Server times (`now()`, UTC): right to the second, milliseconds dropped** from the `(3)` columns: `CommandProcessor` 439 `commands.received_at`; `ChangeFeed::append` `changes.created_at`; `Reports/ZReports.php` 117–142 `z_reports.issued_at` / `created_at`; `Einvoice/TaxInvoices.php` 535–543 `issued_at`, 176–178 `cancelled_at`, `consolidated_*.released_at`; `DeliverEinvoices.php` 290 `validated_at`, 430 `rejection_requested_at` (MyInvois's UTC). The outbox schedules, devices, pairings, staff, idempotency keys and `created_at`/`updated_at` are `(0)` today and right to the second.

**Already right:** every `*Document::toArray` (`Time::format`); the feed and snapshot (`ChangeFeed`, documents); the pipeline (`PipelineDocuments` from documents; its cursor is the change number `orders.last_change`, not a time); receipts (`ReceiptDocument`, the domain objects); the admin business day, drawer and training session bodies (documents); `TableLeases` (formats `.vP` itself); the 24-hour General Public rule (`Consolidations` 66–69 reads the document); the business day (`business_date` comes from the payload, a `date`). The Z-report and summary figures sum by business date from documents, so they are unaffected.

**Readers that showed the wrong value** (right after the fix and the migration, with no change at the site):
- `Orders/OrderHistory.php` (terminal and admin `GET …/orders`): the list's `closed_at` (191) is 8 h late for most closed orders. The `date` filter (58) and the cursor (75, 247) on `opened_at` are wrong only for an order saved once.
- The ledger's `occurred_at` (`OrderHistory` 129) is wrong for rows from before B8, and the milliseconds are lost.
- `Reports/EndOfDayChecks.php` 72–81: an open clock entry's `clocked_in_at` is shown 8 h late.
- `Training/TrainingSessions.php` 41–43: the from/to filter on `started_at` is wrong for a session not yet ended.
- `Cdp/DeliverCdpEvents.php` 182: event `occurred_at` (confirmed by the CDP test).
- Order only (`ORDER BY`), possibly off where right and wrong rows mix: `Reports/DayRecords.php` 72/106/125, `EndOfDayChecks` 29/43/60, `Sync/DatabaseContext.php` 168/199/244, `Sync/ChangeFeed.php` 104–122.

## Build

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `app/Database/PosPostgresGrammar.php` (new) | — | `final class PosPostgresGrammar extends PostgresGrammar`. `getDateFormat(): string` returns `'Y-m-d H:i:s.vP'`. The docblock says why (offset kept, milliseconds kept, `.v` matches `Time`/`Timestamp`). | `Illuminate\Database\Query\Grammars\PostgresGrammar` |
| `app/Database/PosPostgresConnection.php` (new) | — | `final class PosPostgresConnection extends PostgresConnection`. `protected function getDefaultQueryGrammar()` returns `new PosPostgresGrammar($this)`. | `Illuminate\Database\PostgresConnection` |
| `app/Providers/AppServiceProvider.php` | `register()` 35–46 | `Connection::resolverFor('pgsql', fn ($pdo, string $database, string $prefix, array $config) => new PosPostgresConnection($pdo, $database, $prefix, $config));` and `Builder::defaultTimePrecision(3);` (`Illuminate\Database\Schema\Builder`), each with a one-line why. | `Connection::resolverFor(string, Closure)` |
| `config/database.php` | 87–101 | add `'timezone' => 'UTC',` under `pgsql` (Laravel's `PostgresConnector::configureTimezone` sets it per session). | |
| `app/Sync/CommandProcessor.php` | 427–428, 44 | `'occurred_at' => $envelope?->occurredAt,`. Drop the comment, and the `DateTimeZone` import if nothing else uses it. | |
| `app/Einvoice/Consolidations.php` | 66–69 | the comment goes, and `->where('orders.closed_at', '<=', now()->subHours(self::GENERAL_PUBLIC_AFTER_HOURS))` replaces the `whereRaw` on the document. | |
| `database/migrations/2026_12_10_000020_store_timestamps_as_instants.php` (new) | — | see below | `DB::statement`, `DB::update` |
| `tests/Feature/SchemaTest.php` | add a test at the end (548 lines) | every `timestamp with time zone` column in schema `pos` has `datetime_precision = 3` (`information_schema.columns`). | |
| `tests/Feature/Database/StoreTimestampsMigrationTest.php` (new) | — | see Tests | |
| `docs/adr/050-…change-feed.md` | Decision 2, line 22 | after "`occurred_at` (RFC 3339 with its offset)", add one sentence: "the server stores every time as that instant, to the millisecond (`timestamptz(3)`; the pgsql connection writes each time with its offset, B16)". | |
| `docs/plans/pos/code-index.md` | §1 "Database and config", §1 "App, outside the domain", §3 | highest migration **000020**; `Database/` PrepareSchemas, PosPostgresConnection, PosPostgresGrammar; a §3 line: "Times: every column `timestamptz(3)`; hand a `DateTimeInterface` to Eloquent or the query builder as it is (the pgsql grammar writes `Y-m-d H:i:s.vP`, App\Database); documents `Time::format`, APIs `Timestamp::format` (UTC, ms); never format a time for SQL yourself (slice-B16.md)." | |
| `docs/plans/pos/notes-B8.md` 34–35, `notes-B14c.md` 82 | | append "(fixed in B16)". | |

### Migration 000020: `store_timestamps_as_instants`

`up()`, in this order, as raw SQL (all tenants, no scopes), in the migration's transaction:

1. **Widen.** For each column in `const COLUMNS` (table => columns, the 73 below): `ALTER TABLE {t} ALTER COLUMN {c} TYPE timestamptz(3)`. On a fresh test DB, call 3's default precision already made them `(3)`, so this does nothing there.
2. **Record columns from their documents.** Use a helper `fromDocument(string $table, string $column, string $key = $column)`:
   `UPDATE {t} SET {c} = (document->>'{k}')::timestamptz WHERE document ? '{k}' AND {c} IS DISTINCT FROM (document->>'{k}')::timestamptz`.
   - `orders`: opened_at, held_at, closed_at, seated_at, bill_printed_at, changed_at.
   - `business_days`: opened_at, closed_at, changed_at. `drawer_sessions`: opened_at, counted_at, changed_at.
   - `clock_entries`: clocked_in_at, clocked_out_at, changed_at. `training_sessions`: started_at, ended_at, changed_at.
3. **Rows in a parent's document:**
   - `payments.taken_at`: `UPDATE payments p SET taken_at = (e->>'taken_at')::timestamptz FROM orders o, jsonb_array_elements(o.document->'payments') e WHERE o.id = p.order_id AND e->>'id' = p.id::text AND p.taken_at IS DISTINCT FROM (e->>'taken_at')::timestamptz`.
   - `refunds.refunded_at`: the same, from `o.document->'refunds'`, matched on `refunds.id` and `refunds.order_id`.
   - `drawer_movements.occurred_at`: from `d.document->'movements'->m.position->>'occurred_at'` (`position` is the index the store wrote) joined on `d.id = m.drawer_session_id`, where that element exists and differs.
4. **From command envelopes:**
   - `commands.occurred_at = (envelope->>'occurred_at')::timestamptz WHERE occurred_at IS NOT NULL AND …differs` (a null `occurred_at` is a malformed envelope: leave it).
   - `member_captures.captured_at` from `commands c` on `c.id = member_captures.command_id`.
   - `cdp_outbox.occurred_at`, `event_type = 'OrderCompleted'`: from `commands c` on `c.order_id = cdp_outbox.order_id AND c.order_revision = cdp_outbox.order_version AND c.status = 'accepted'`. For `event_type = 'OrderRefunded'`: from `orders.document->'refunds'` on element `id = cdp_outbox.refund_id`. A row with no match is left (a merge can name the other order).
5. Nothing for server-time columns (call 5), `changes` (documents only) or `failed_jobs`.

`down()`: `ALTER TABLE {t} ALTER COLUMN {c} TYPE timestamptz(0)` for the same `COLUMNS`. The corrections stay (call 6). Say so in a docblock.

The 73 `timestamptz(0)` columns (from this worktree's test DB at 000019):
- `areas`, `business_days`, `categories`, `clock_entries`, `counters`, `discounts`, `drawer_sessions`, `einvoice_counters`, `items`, `modifier_groups`, `modifier_options`, `orders`, `outlet_settings`, `outlets`, `reasons`, `suppliers`, `tables`, `tax_invoices`, `tender_options`, `training_sessions`: created_at, updated_at
- `cdp_outbox`: created_at, delivered_at, give_up_at, next_attempt_at, occurred_at, updated_at
- `device_pairings`: created_at, expires_at, used_at
- `devices`: last_seen_at, paired_at, revoked_at
- `einvoice_outbox`: created_at, delivered_at, give_up_at, next_attempt_at, updated_at
- `idempotency_keys`: completed_at, created_at
- `item_availability`, `tender_option_outlets`: updated_at
- `member_captures`: captured_at, created_at, updated_at
- `order_flags`: created_at
- `receipt_emails`: created_at, failed_at, sent_at, updated_at
- `staff`: created_at, pin_changed_at, pin_locked_until, updated_at

The SchemaTest guard (Build) proves the list complete: it fails if any `(0)` column is left.

## Tests

Helpers from code-index §1 "Tests". `TimestampsTest`'s own: `storedUtc(table, column, key, id)` (the column in UTC to the ms) and `syncedCashSale(orderId)`.
- **Make pass, unchanged:** the three `TimestampsTest` tests and the CdpOutboxTest B16 test.
- **Extend `tests/Feature/TimestampsTest.php`:**
  - a drawer movement through sync (a `FloatAdded` or `CashPickedUp`, the shapes as `notes-B7.md` and the drawer cases give them) stores `drawer_movements.occurred_at` and `drawer_sessions.changed_at` as the instant, to the ms. This is the `insert()` path.
  - a `BusinessDayOpened` through sync (another date, so it isn't the helper's) stores `business_days.opened_at` as the instant.
  - read back through the model: `Order::closed_at->equalTo(…)` with ms is already in test 1. Add a query-builder *read* with a bound Carbon in another zone, e.g. `Order::query()->where('closed_at', '>=', CarbonImmutable::parse('2026-12-10 12:31:05.120', 'Asia/Kuala_Lumpur'))->exists()` is true and `…05.121` is false.
- **`tests/Feature/SchemaTest.php`:** every `timestamptz` in `pos` is precision 3.
- **`tests/Feature/Database/StoreTimestampsMigrationTest.php` (new):** sync a sale, a clock-in and a member-linked card sale (reuse the TimestampsTest setup and `fakeCdp()` with the `cdp` entitlement). Then break the rows the way HEAD did, with raw SQL (`UPDATE orders SET closed_at = closed_at + interval '8 hours', …`; `commands.occurred_at = date_trunc('second', occurred_at)`; the same for `payments`, `clock_entries`, `cdp_outbox`, `member_captures`, `drawer_movements`). Run `(require database_path('migrations/2026_12_10_000020_store_timestamps_as_instants.php'))->up()` and assert every column equals its document or envelope to the ms. Run `up()` a second time and assert nothing changed (idempotent). Also assert that a document without `seated_at` leaves `orders.seated_at` as it was.
- **`tests/Feature/Einvoice/ConsolidationTest.php`:** its General Public 24-hour tests must pass unchanged after call 4.
- Runs:
  - `php artisan test --filter='TimestampsTest|StoreTimestampsMigrationTest|SchemaTest|CdpOutboxTest|ConsolidationTest' | tail -n 40`
  - then the whole suite: `composer test | tail -n 40`. Expect fallout where a test compared a read-back time to a whole second. Fix the test only where its expectation encoded the bug, and record each one in the notes.
  - `vendor/bin/pint`.
- The OpenAPI exports don't change: no route or response shape changes. `ContractTest` should still pass. If it fails, regenerate as code-index §1 says.

## Expected differences from the references

None: backend only, no UI. The API bodies keep their shapes. Values change where they were wrong: the order list's `closed_at`, the end-of-day `clocked_in_at`, and CDP event `occurred_at`.

## Checks before handing back

- The map's test runs, the whole suite and pint: passing. The four confirming tests are untouched and green.
- Migration 000020 run only on the test databases (`RefreshPosDatabase` and the migration test). Never on `genie_pos`.
- Notes: "For later slices" written. It holds the convention line and the migration's stance on server-time milliseconds. The report to the coordinator is at most 15 lines and points to the notes. The coordinator tells the user before 000020 reaches the dev stack.

# Notes: B16, every stored time is the instant, to the millisecond

Map: [slice-B16.md](./slice-B16.md). Built on 3a59788b, in `apps/pos` only.

## State

Done, uncommitted, for the coordinator to review and commit. The four confirming tests (TimestampsTest's three, the
CdpOutboxTest B16 test) are untouched and pass. Filtered run (`TimestampsTest|StoreTimestampsMigrationTest|SchemaTest|
CdpOutboxTest|ConsolidationTest`): 66 pass. `composer test`: 1800 pass, 1 skipped (was 1790 + the 4 failing; 6 tests
added). `vendor/bin/pint --test` passes. ContractTest passes: no OpenAPI export changed. Migration 000020 ran only on
this worktree's test databases, never on `genie_pos`.

## Files

- `app/Database/PosPostgresGrammar.php` (new): `final class PosPostgresGrammar extends PostgresGrammar`,
  `getDateFormat(): string` returns `'Y-m-d H:i:s.vP'`.
- `app/Database/PosPostgresConnection.php` (new): `final class PosPostgresConnection extends PostgresConnection`,
  `getDefaultQueryGrammar(): PosPostgresGrammar`.
- `app/Providers/AppServiceProvider.php` `register()`: `Connection::resolverFor('pgsql', …)` and
  `Builder::defaultTimePrecision(3)` (`Illuminate\Database\Schema\Builder`), first two statements.
- `config/database.php` pgsql: `'timezone' => 'UTC'`.
- `app/Sync/CommandProcessor.php`: `'occurred_at' => $envelope?->occurredAt` (B8's UTC conversion, comment and the
  `DateTimeZone` import gone).
- `app/Einvoice/Consolidations.php` `generalPublic()`: `->where('orders.closed_at', '<=', now()->subHours(…))` in place
  of the `whereRaw` on the document and its comment.
- `database/migrations/2026_12_10_000020_store_timestamps_as_instants.php` (new): `COLUMNS` (the 73),
  `DOCUMENT_COLUMNS`, `up()` widen + corrections, `down()` narrows the 73 back to `(0)`.
- Tests: `tests/Feature/TimestampsTest.php` (+3: drawer movement via `insert()`, BusinessDayOpened for 2026-12-11, a
  bound Carbon in KL compared to the ms; `$this->drawerId` now kept from `openCashDrawer`),
  `tests/Feature/SchemaTest.php` (+2, at the end), `tests/Feature/Database/StoreTimestampsMigrationTest.php` (new, 1).
- Docs: ADR-050 Decision 2 (the `occurred_at` sentence), code-index (§1 migrations line, `Database/`,
  AppServiceProvider, §3 "Times" line), notes-B8 lines 32 and 36, notes-B14c line 87: "(fixed in B16)".

## Decisions and departures

- **SchemaTest has a second test the map didn't name**, because the guard alone can't prove `COLUMNS` complete: on a
  fresh test DB `defaultTimePrecision(3)` already makes every column `(3)`. The new test migrates a scratch database
  (the file's `scratchDatabase()`) up to 000019 with `Builder::defaultTimePrecision(0)` (as before B16), checks 73
  columns are `(0)`, runs 000020 (all `(3)`), and rolls it back (the same counts as before). This is what proves the
  list, and `down()`.
- **Migration SQL, beyond the map's text:**
  - `document ? 'k'` is written `document->'k' IS NOT NULL` (same meaning: a key with JSON null gives jsonb `null`,
    not SQL NULL). PDO reads a bare `?` as a placeholder.
  - Every join also matches `tenant_id`; ids in a document's array are compared as `lower(e->>'id') = p.id::text`;
    the array is checked with `jsonb_typeof(...) = 'array'` before `jsonb_array_elements`.
  - `commands.occurred_at` takes `date_trunc('milliseconds', (envelope->>'occurred_at')::timestamptz)`: an envelope
    may carry microseconds (PayloadReader keeps `.u`), the grammar's `.v` truncates, and a `(3)` column would round.
    The cast sits in a `CASE WHEN occurred_at IS NOT NULL`, so a malformed envelope's string is never cast (Postgres
    doesn't promise the order of `AND`). The test syncs one such command (`'half past noon'`, rejected).
  - `member_captures.captured_at` and the OrderCompleted `cdp_outbox.occurred_at` copy the (just corrected)
    `commands.occurred_at`, so they get the same truncation. OrderCompleted matches `c.status = 'accepted'`.
  - `setPrecision()` issues one `ALTER TABLE t ALTER COLUMN a TYPE …, ALTER COLUMN b TYPE …` per table.
- **`failed_jobs.failed_at`**: `defaultTimePrecision(3)` also applies to `timestamp()`, so on a fresh database
  `failed_jobs.failed_at` is `timestamp(3)` (without a zone); an existing one keeps `(0)`. Harmless (Laravel writes it
  in UTC), and 000020 doesn't touch it, as the map says.
- No test needed changing in the full suite: no test compared a read-back time to a whole second.

## For later slices

- **The convention** (code-index §3): every column `timestamptz(3)`; hand a `DateTimeInterface` to Eloquent or the
  query builder as it is, in any zone (the pgsql grammar writes `Y-m-d H:i:s.vP`, App\Database); documents
  `Time::format`, APIs `Timestamp::format` (UTC, ms); never format a time for SQL yourself, never `setTimezone(UTC)`
  before a write. A new `timestampTz()` is `(3)` by default; SchemaTest fails on any other precision.
- **Server-time milliseconds**: columns written from `now()` before B16 were right to the second; 000020 leaves them
  (their milliseconds are lost for good). Only device times are corrected, from documents and envelopes.
- **Rows 000020 can't correct**: an OrderCompleted outbox row with no accepted command of its order and version (a
  merge names the other order) keeps its old time; a command with a null `occurred_at` (malformed envelope) is left.
- **The CDP**: events already delivered went 8 hours late; they aren't re-sent (dev only; the CDP dedupes by
  `event_id`). New events carry the true instant with milliseconds.
- **The Dart side**: nothing changes; it already sends RFC 3339 with its offset, and the API bodies keep their shapes.
- **The pipeline**: reads documents (UTC, ms) and cursors by change number: unaffected.
- **The dev stack**: `genie_pos` is at 000009; the coordinator tells the user before 000020 reaches it.

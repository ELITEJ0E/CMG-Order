# Slice W15: the tour's feedback items 3, 4 and 5

Source: [feedback.md](./feedback.md) items 3–5 (the user's decisions, 2026-12-08). Read that file's sections first; this map adds what the coordinator checked against the code and v1.1, and the calls already made.

## Item 3: `cdp-exports` on staging

- `infra/docker/docker-compose.yml`: add `cdp-exports` after `cdp-customer-queue` (`:527-532`), before `cdp-scheduler` (`:534`).
  - `<<: *cdp`, `entrypoint: ["php", "artisan", "queue:work", "exports", "--sleep=1", "--tries=1"]`, `healthcheck: disable: true`, with the comments the Dashboard's `exports` service carries (`:241-251`: the connection in `config/queue.php`, the job's own timeout under `retry_after`).
  - Check `apps/cdp/config/queue.php:61-65` and `apps/cdp/app/Export/BuildWorkbook.php:17` agree with the comment you write.
- `infra/staging/README.md:9`: add `cdp-exports` to the CDP's row.
- **Call:** leave the *Once* sections alone (e.g. `:107`'s stop list). They record past one-off deploys, from before this service existed.
- Check: `docker compose -f infra/docker/docker-compose.yml config --quiet` needs `.env` files that may not exist here. If it fails only on missing env files, say so in the notes. Don't create them.

## Item 4: the CDP's scheduler in dev

- `apps/cdp/composer.json:69` (`dev`): add `\"php artisan schedule:work\"` and the name `scheduler`, with a sixth colour in `-c` (e.g. `#f9a8d4`).
- `bin/dev:2-4`: the header says the CDP starts with its queue workers and scheduler too (today it names only the Dashboard's workers).
- **Call (the coordinator's, recorded in the notes and the log): no `onOneServer()`.** The port is the lock. `artisan serve` with an explicit `--port` never moves to another port (`ServeCommand::canTryAnotherPort` needs `port` to be null). So a second checkout's CDP fails to bind :8002, and `concurrently --kill-others` stops its scheduler with it. `bin/dev` already skips the CDP when :8002 is taken (`bin/dev:47`). Staging runs one `cdp-scheduler`.
  - Fix `bin/dev:10-11`'s reason ("`artisan serve` would otherwise move to the next free port") if it reads as true for every app. The CDP's and the portal's dev scripts pass `--port`; check the Dashboard's.
  - Don't start any server to prove it: the other checkouts share the machine. The reasoning above is the check.

## Item 5: a new Segment's first run, and v1.1's save toast

What the code does today (checked by the coordinator):
- `SegmentsController::store` (`app/Segments/Http/SegmentsController.php:126-131`) calls `SaveSegment::create` (`app/Segments/SaveSegment.php:19-35`). That runs inside `$this->log->together(...)` (`App\Changes\CdpChangeLog`; check whether `together` is a DB transaction).
- `EvaluateSegment` (`app/Segments/EvaluateSegment.php`): `ShouldBeUnique` on the Segment id, `uniqueFor` 3600. It returns when there are no facts or a run exists for the as-of date, and releases on a dbt rebuild.
- **The Segment page reads Members live:** the header's count and the Members tab come from `SegmentFacts::count`, `tally` and `MatchingMembers::sample` on the latest rules (`SegmentsController::show`). Only **Segment Trend** reads stored runs (`SegmentTrend::read`, `app/Segments/SegmentTrend.php:35`, `SegmentRun`).

To build:
1. **Queue the first run.** In `SaveSegment::create`, after commit, call `EvaluateSegment::dispatch($segment->tenant_id, $segment->id)`. Use `->afterCommit()`, or `DB::afterCommit`, if `together` is a transaction. Every way in gets it: the builder, `duplicate`, the W8 hand-off.
   - Prebuilt syncs (`segments:sync-prebuilt`) don't go through `create`. Check, and leave them to the scheduler.
   - If no facts exist yet, the job already returns. A test still asserts what the feedback asks: none queued when there are no facts (gate on `FactsAsOf::latest() !== null` at dispatch). Or, if you find gating redundant, say why in the notes and test that the job is harmless.
2. **The trend while it runs.** When the Segment has no `SegmentRun` at all and facts exist, the Overview's Segment Trend card says its first run is in progress, in place of an empty chart. Pass a flag (e.g. `trend.firstRun: true`) from `show`. Use v1.1's vocabulary if it has any wording for this; otherwise keep it short, e.g. "First run in progress: the trend starts once it lands." Put the words in `resources/js/i18n`. The Members tab needs nothing, since it is live. Confirm with a Feature test.
3. **v1.1's save toast** (`builder.html:130-141`): after Save, both for a new Segment and an edit, the flash reads "Segment {name} saved; {n} members match today". n is the count under the saved rules (`SegmentFacts::count($rules, FactsAsOf::latest()->date)`), with thousands separators.
   - When the warehouse can't be read or has no facts, keep our current message ("Segment saved as version :version.").
   - Find the edit path's flash (`update`) and change both.
   - The W8 hand-off path (`BuilderHandoff::made`) is unchanged.
4. **The edited Segment (the feedback's open question): settled, no HITL.** v1.1 lands on the page with the new rules' count, and ours already shows the new rules' Members live. Segment Trend's newest point stays the run from before the edit until the next as-of date: runs are one per Segment per date and immutable (`MembershipHistory::hasRunSince`). Record this as a call in the notes, not as a deviation: v1.1's trend is generated, and says nothing about a same-day edit.

Tests:
- `tests/Feature/Segments/SegmentsTest.php`: the create queues one `EvaluateSegment` for the new Segment (`Queue::fake()`); none without facts; duplicate queues one too.
  - The flash names the Segment and its count; it falls back without facts.
  - The edit's flash says the same.
- `tests/Feature/Segments/SegmentPageTest.php`: `firstRun` is true with no run, and false once one exists.
- `tests/ui`: extend the Segment journey if one saves a Segment (`tests/ui/journeys/`, grep `segments/create`). Assert the toast's words and the trend note.

## Checks

- Pint, `pnpm types`, `pnpm lint`, Pest on `tests/Feature/Segments` and `tests/Feature/Export` (`OTP_TEST_PHONES= php -d memory_limit=1G artisan test <paths>`).
- `pnpm build`, then `pnpm test:ui` (full; it takes ~4 min).
- No migrations. No dbt.

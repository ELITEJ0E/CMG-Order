# W15 notes

## Item 3: cdp-exports (done)
- `infra/docker/docker-compose.yml`: `cdp-exports` between `cdp-customer-queue` and `cdp-scheduler`.
- `infra/staging/README.md:9`: CDP row names workers `cdp-queue`, `cdp-customer-queue`, `cdp-exports`; `cdp-scheduler`.
- `docker compose config --quiet` fails here only on missing values (no `infra/docker/.env`, no `.env.staging` files;
  first error `CDP_RAW_LOADER_PASSWORD`). `config --no-interpolate --services` lists `cdp-exports`: the YAML is sound.

## Item 4: scheduler in dev (done)
- `apps/cdp/composer.json` `dev`: `php artisan schedule:work`, name `scheduler`, colour `#f9a8d4`.
- `bin/dev` header rewritten: CDP starts its workers and scheduler; the port is the lock.
- Checked `ServeCommand::canTryAnotherPort` (vendor :292): `is_null(port)`; the default is `SERVER_PORT` (unset). The
  Dashboard's dev script has no `--port`, so the old reason holds for it only.

## Calls
- No `onOneServer()` (coordinator's call): the port is the lock (see bin/dev header).
- *Once* sections of the staging README untouched (the `:107` stop list records a past deploy).
- Edited Segment (feedback's open question): settled, no HITL. Members are live on the new rules; Segment Trend's
  newest point stays the run from before the edit until the next as-of date (runs immutable, one per Segment per date,
  `MembershipHistory::hasRunSince`). v1.1's trend is generated and says nothing about a same-day edit.

## Item 5 (built)
- `app/Segments/SaveSegment.php`: `create` returns after `together` (which is `ChangeLog::transaction` around
  `DB::transaction`), then `queueFirstRun`: `EvaluateSegment::dispatch(tenant_id, id)->afterCommit()` when
  `FactsAsOf::latest() !== null`; a `QueryException` reading it still queues (the job's 5 tries and backoff wait it
  out). `duplicate` and the W8 hand-off go through `create`. Prebuilt syncs (`SyncPrebuiltSegments`) don't: left to
  the scheduler. Gate kept (the feedback asks for "none when no facts"), though the job would return harmlessly.
- `SegmentTrend::read` returns `firstRun`: not archived and no `SegmentRun` at all. Type `SegmentTrendData.firstRun`
  (`resources/js/types/cdp.ts`). `Segments/Show.vue`: the trend card's `empty` text is
  "First run in progress: the trend starts once it lands." when `trend.firstRun` (v1.1 has no wording for it).
  Members tab unchanged: it is live.
- `SegmentsController::saved(SaveSegmentRequest, SegmentFacts): ?string`: v1.1's toast,
  `trans_choice('{1} Segment :name saved; 1 member matches today|[0,*] Segment :name saved; :count members match today')`,
  count by `SegmentFacts::count(request rules, asOf)`, `number_format`. Null (before the first build, or warehouse
  unreadable, reported) falls back to the old version messages. Used by `store` (not the hand-off, `BuilderHandoff::made`
  first) and `update` (both rules changed and unchanged). No full stop: v1.1's words; singular for 1 is ours.
- `lang/ms.json`, `lang/zh_CN.json`: both new strings (translations are paused, AppTest skipped; added anyway).
- Tests: `SegmentsTest` +4 (queued from builder, duplicate, hand-off, none on edit; none without facts plus fallback
  toast; toast counts new/edit/singular/zero; warehouse unreadable). `SegmentPageTest` +2 (`firstRun` true then false;
  archived false), and `Queue::fake([EvaluateSegment::class])` in its `beforeEach` (tests write their own runs).
  `CompareTest`'s "Fresh" Segment now created under `Queue::fake([EvaluateSegment::class])` (sync queue would run it).
- UI: `segment-page.spec.ts` asserts the first-run note on `seeded().segment` (the UI data has no runs);
  journey `segments.spec.ts` asserts the toast, and that the trend draws after save (harness queues are sync).

## Checks
- Pint passed; `pnpm types:check` and `pnpm lint` clean; `pnpm build` built.
- Pest (Segments, Export, plus LoyaltyTest, ChangeLogWritersTest, AllMembersTest, which also create Segments):
  208 passed, 2284 assertions. One run beside the UI suite failed CompareTest once ("Not a valid Inertia response");
  passed alone and in the rerun.
- Full `pnpm test:ui` (run while Pest ran beside it): 531 passed, 12 failed (columns.spec, shell.spec, all timeouts,
  tests taking 6.7 to 17.7 min: the server stalled), 82 journeys did not run. Rerun: columns + shell 47 passed
  (21 skipped by project); journeys `--no-deps` 82 passed, including the Segment journey's toast and trend.

## Where it stopped
Done. Nothing staged or committed.

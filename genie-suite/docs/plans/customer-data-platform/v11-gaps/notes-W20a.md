# W20a notes: the spans mart

Map: slice-W20.md section 2 ("The gap") and section 4 ("W20a"). Outputs: /Users/bx.chiew/.claude/jobs/b1e5275c/tmp/outputs/w20a-*.txt.

## Running dbt (worktree's own venv exists)
From data-pipeline/dbt: `source ../.venv/bin/activate && set -a && source .env && set +a && export DBT_PROFILES_DIR="$PWD" && cd cdp`. dbt 1.11.11, postgres 1.10.2.
Allowed: parse, compile, `dbt test --select test_type:unit`. Not allowed: build / run / runner (writes tables).

## Baseline (before any change)
- `dbt parse` OK. `dbt test --select test_type:unit`: PASS=37.
- Old compiled `cdp_member_stages`: outputs/w20a-old-cdp_member_stages.compiled.sql.

## Files
- new data-pipeline/dbt/cdp/models/marts/cdp_member_stage_spans.sql (CTEs moved from cdp_member_stages.sql :11-63, + visited_on; ended_on nulled when >= as-of)
- data-pipeline/dbt/shared/macros/lifecycle_stage.sql (comment only: the spans use the rule now)
- data-pipeline/dbt/cdp/models/marts/cdp_member_stages.sql (reads spans; merge unchanged)
- marts/_cdp__models.yml (spans contract + tests, beside cdp_member_stages :747)
- models/_cdp__unit_tests.yml (spans unit test, beside :203)
- tests/assert_cdp_member_stage_spans_count_the_lifecycle_daily.sql
- data-pipeline/README.md :211, docs/adr/003-dbt-refresh-orchestration.md :141

## Unit tests: the stages test could not stay unchanged
dbt mocks only a model's direct parents. With cdp_member_stages reading the spans, its old givens (stg_cdp__members,
int_cdp_visit_days) are not its parents: dbt fails it ("depends on a node named 'cdp_member_stage_spans' which was not
found", the table not existing yet). So:
- new `cdp_member_stage_spans_replay_the_days_between_visits`: the old stages test's inputs (+ member twice-lapsed:
  two Visits while Active, then Lapsing, At risk, Dormant from the second) -> the unmerged spans with visited_on.
- `cdp_member_stages_replay_the_days_between_visits`: its expect rows are untouched; its given is now
  ref('cdp_member_stage_spans'), exactly the spans test's expected rows minus twice-lapsed's. The two tests chain:
  old inputs -> spans -> the same merged rows as before.

## Why the merge sees the same rows
- Compiled diff (outputs/w20a-compiled-diff.txt): spans SQL = old CTEs visit_days, first_visits, after_visits,
  before_first_visits, periods(->spans) verbatim, plus `visited_on` and a final select. The new stages SQL = old
  `numbered` + final select verbatim, reading `periods` = (tenant_id, member_id, stage, started_on, ended_on) of spans.
- Columns: the final casts (bigint, text, text, date) are no-ops (int_cdp_visit_days and stg_cdp__members already have
  those types, read from information_schema), so partition/order keys and lag(stage) see the same values.
- ended_on: spans null it when raw ended_on is null or >= as-of. The merge's
  `bool_or(ended_on is null) or max(ended_on) >= as-of` is then true for a stay exactly when some raw ended_on was null
  or >= as-of (max ignores nulls), i.e. the old condition; otherwise every ended_on is the raw value, so max is equal.
  The `max >= as-of` branch is now never true; kept as the map asked.
- Read-only check on the dev warehouse (outputs/w20a-equivalence.txt), as-of 2026-12-08: old SQL 156,401 rows, new
  (stages over inlined spans) 156,401, except-all both ways 0. Spans 358,539 rows, 0 duplicate keys, 0 visited_on/
  never_visited mismatches, 0 started_on < visited_on.
- New data test's logic, read-only with spans pinned to cdp_refresh's 2026-12-07: 0 failing rows over 3 Tenants,
  40,476 Members (outputs/w20a-datatest-1207.txt).

## Runs
- parse OK; unit tests PASS=38 (37 + 1); nodes 56->57 models, 122->128 data tests.
- pytest test_fingerprint + test_speed_layer_tables: 44 passed (after `dbt deps` in dbt/dashboard, missing in worktree).
- Build: user approved via coordinator, but the permission system denied `dbt build --select cdp_member_stage_spans+`.
  Not run. Before counts (read-only): cdp_member_stages 155,597 (as-of 2026-12-07, cdp_refresh 2026-12-07).
  A build today runs as-of 2026-12-08 (not pinned), so expect 156,401, not 155,597.

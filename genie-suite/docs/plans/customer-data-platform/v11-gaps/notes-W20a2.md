# W20a2 notes: the tier spans mart

Map: slice-W20.md section "W20a2". Outputs: /Users/bx.chiew/.claude/jobs/b1e5275c/tmp/outputs/w20a2-*.txt.

## Running dbt
From data-pipeline/dbt: `source ../.venv/bin/activate && set -a && source .env && set +a && export DBT_PROFILES_DIR="$PWD" && cd cdp`.
Allowed: parse, compile, `dbt test --select test_type:unit`. Not allowed: build / run / runner.
Read-only SQL: `docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres psql -U postgres -d genie_cdp_warehouse`.

## Baseline
- parse OK; unit tests PASS=38.
- cdp_refresh as-of 2026-12-07 (built 2026-12-08).

## Source (found)
- raw_cdp.member_tier_changes (CDP customer DB `member_tier_changes`, append-only, `TierChange`), loaded by dlt merge on
  recorded_at (data-pipeline/cdp/source.py:200-206); staging `stg_cdp__member_tier_changes` (change_id, tenant_id,
  member_id, from_tier, to_tier, reason, recorded_at, business_date in business tz).
- Every tier write goes through `MemberTiers::change()` (apps/cdp/app/Customer/Loyalty/MemberTiers.php:240-256): it
  writes the TierChange and then `member_points.tier`. So the log is the whole history. to_tier not null.
- Profile tier today: int_cdp_member_loyalty: the latest change (recorded_at desc, change_id desc) with
  business_date <= as-of. Profile left-joins it to stg_cdp__members.
- Dev data: 58 changes, all tenant 3, all `reached` null -> BRONZE, 2026-10-29..2026-12-04; none same-day, no ties,
  from_tier always = previous to_tier, every change's Member exists. Demo tenants 9001/9002 have no tier changes.

## Decisions
- Name `cdp_member_tier_spans`, as `cdp_member_stage_spans`.
- A day's last change gives its tier; a day ending on the tier the day before ended on starts no span (so same-day
  up-and-back gives no span). Spans follow on without gaps from the first tier (to_tier never null).
- Members the CDP has only (exists in stg_cdp__members), as cdp_tier_moves.
- ended_on = next span's started_on - 1, never >= as-of (changes after as-of are out), so no as-of case needed.
- Tests: unique (tenant_id, member_id, started_on); dbt_utils.mutually_exclusive_ranges (started_on,
  coalesce(ended_on + 1, 'infinity'), partition tenant_id, member_id, gaps not_allowed); unit test; data test vs profile.

## Files
- new data-pipeline/dbt/cdp/models/marts/cdp_member_tier_spans.sql
- marts/_cdp__models.yml: contract + unique + mutually_exclusive_ranges (appended after cdp_tier_moves, end of file)
- models/_cdp__unit_tests.yml: `cdp_member_tier_spans_follow_the_days_last_change` after the tier moves test
- new tests/assert_cdp_member_tier_spans_cover_the_profiles_tier.sql
- data-pipeline/README.md:211 (after cdp_tier_moves), docs/adr/003-dbt-refresh-orchestration.md:141 (after W20a's note)
- slice-W20.md: section "W20a2" appended (map + CDP side for later)

## Runs
- parse OK: 58 models (57 + 1), 131 data tests (128 + 3), 39 unit tests. Unit tests PASS=39 (outputs/w20a2-unit.txt).
- pytest test_fingerprint, test_speed_layer_tables, test_warehouse_readers: 46 passed.
- Read-only proofs, mart compiled with cdp_as_of_date 2026-12-07 (= cdp_refresh), in a read-only transaction
  (outputs/w20a2-proofs.txt): 58 spans, 58 Members, all open, Tenant 3 BRONZE 58; unique 0, mutually_exclusive 0,
  covers-profile 0 failing.
- Mutations (outputs/w20a2-mutations.txt): a second open span -> 1 failing; a gap -> 1; a span ending the day before
  the next -> 0; a span for a Member with no profile tier -> 1.
- Not run: dbt build (needs the user's go-ahead). Command, from data-pipeline/dbt with the env above:
  `dbt build --select cdp_member_tier_spans --vars '{cdp_as_of_date: "2026-12-07"}'` (pinned to cdp_refresh so the
  data test compares like with like).
